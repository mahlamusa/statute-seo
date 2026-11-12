<?php
/**
 * Statute Cloud content brief job handler.
 *
 * @package StatuteSeo\Cloud\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\Jobs;

use StatuteSeo\Services\ContentBrief\ContentBriefStore;

defined( 'ABSPATH' ) || exit;

/**
 * Stores content brief webhook results for the user who asked for them.
 *
 * Every field of the cloud result is cleaned before it is stored, so the
 * panel and the draft creator can trust the stored brief. The user comes
 * from the pending job record, never from the payload.
 *
 * @since 1.0.0
 */
final class ContentBriefHandler {

    /**
     * Pending job type this handler owns.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const TYPE = 'content_brief';

    /**
     * Most outline headings kept.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const MAX_OUTLINE = 40;

    /**
     * Most questions, related terms or competing pages kept.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const MAX_ITEMS = 30;

    /**
     * Store a completed brief.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $job     Pending job record (carries `job_id` and `user_id`).
     * @param array<string, mixed> $payload Unwrapped webhook result.
     *
     * @return bool False when the job has no user to store the brief for; true when stored or superseded by a newer brief.
     */
    public static function handle( array $job, array $payload ): bool {
        $user_id = (int) ( $job['user_id'] ?? 0 );
        if ( $user_id < 1 ) {
            return false;
        }
        $job_id = (string) ( $job['job_id'] ?? '' );
        if ( ! UserJobGuard::is_current( ContentBriefStore::get( $user_id ), $job_id, $job ) ) {
            return true;
        }

        $current = ContentBriefStore::get( $user_id );
        ContentBriefStore::save(
            $user_id,
            array_merge(
                $current,
                array(
                    'status'        => 'completed',
                    'job_id'        => $job_id,
                    'brief'         => self::normalise( $payload ),
                    'message'       => '',
                    'draft_post_id' => 0,
                )
            )
        );

        return true;
    }

    /**
     * Record a failed brief, hooked to `statute_seo_cloud_job_failed`.
     *
     * The cloud's own error text is not shown: the user gets what happened,
     * what it means for their credits, and what to do next.
     *
     * @since 1.0.0
     *
     * @param string               $job_id  Job that failed.
     * @param array<string, mixed> $job     Pending job record.
     * @param array<string, mixed> $payload Failure payload with `error.code`.
     *
     * @return void
     */
    public static function failed( string $job_id, array $job, array $payload ): void {
        $user_id = (int) ( $job['user_id'] ?? 0 );
        if ( self::TYPE !== ( $job['type'] ?? '' ) || $user_id < 1 || ! UserJobGuard::is_current( ContentBriefStore::get( $user_id ), $job_id, $job ) ) {
            return;
        }

        $code    = isset( $payload['error']['code'] ) ? (string) $payload['error']['code'] : '';
        $current = ContentBriefStore::get( $user_id );
        ContentBriefStore::save(
            $user_id,
            array_merge(
                $current,
                array(
                    'status'  => 'failed',
                    'job_id'  => $job_id,
                    'message' => self::failure_message( $code ),
                )
            )
        );
    }

    /**
     * What to tell the user about a failed brief.
     *
     * Statute Cloud releases the credits of every brief it fails, so its
     * failures say no credits were charged. A brief that came back but could
     * not be stored here (`handler_exception`) was charged, so its message
     * makes no such claim.
     *
     * @since 1.0.0
     *
     * @param string $code Cloud failure code.
     *
     * @return string Translated message.
     */
    private static function failure_message( string $code ): string {
        switch ( $code ) {
            case 'handler_exception':
                return __( 'Statute Cloud returned the content brief, but this site could not save it. Try again.', 'statute-seo' );
            case 'serp_not_configured':
                return __( 'Live search data is not configured on Statute Cloud yet, so content briefs cannot run. No credits were charged for this brief.', 'statute-seo' );
            case 'serp_unavailable':
                return __( 'Live search results are not available right now. No credits were charged for this brief. Try again in a few minutes.', 'statute-seo' );
            case 'serp_no_results':
                return __( 'No search results came back for this keyword in this country. No credits were charged for this brief. Try a broader keyword or another country.', 'statute-seo' );
            default:
                return __( 'The content brief failed on Statute Cloud. No credits were charged for this brief. Try again in a few minutes.', 'statute-seo' );
        }
    }

    /**
     * Clean the cloud result into the stored brief.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $payload Unwrapped webhook result.
     *
     * @return array{language: string, outline: array<int, array{level: int, text: string}>, questions: string[], target_word_count: int, related_terms: string[], competing_urls: array<int, array{rank: int, url: string, title: string, domain: string}>} Brief.
     */
    private static function normalise( array $payload ): array {
        $outline = array();
        foreach ( self::rows( $payload, 'outline' ) as $row ) {
            if ( count( $outline ) >= self::MAX_OUTLINE ) {
                break;
            }
            $text = is_array( $row ) ? sanitize_text_field( (string) ( $row['text'] ?? '' ) ) : '';
            if ( '' === $text ) {
                continue;
            }
            $outline[] = array(
                'level' => 3 === (int) ( $row['level'] ?? 2 ) ? 3 : 2,
                'text'  => $text,
            );
        }

        $pages = array();
        foreach ( self::rows( $payload, 'competing_urls' ) as $row ) {
            if ( count( $pages ) >= self::MAX_ITEMS ) {
                break;
            }
            $url = is_array( $row ) ? esc_url_raw( (string) ( $row['url'] ?? '' ), array( 'http', 'https' ) ) : '';
            if ( '' === $url ) {
                continue;
            }
            $pages[] = array(
                'rank'   => max( 0, (int) ( $row['rank'] ?? 0 ) ),
                'url'    => $url,
                'title'  => sanitize_text_field( (string) ( $row['title'] ?? '' ) ),
                'domain' => sanitize_text_field( (string) ( $row['domain'] ?? '' ) ),
            );
        }

        return array(
            'language'          => sanitize_key( (string) ( $payload['language'] ?? '' ) ),
            'outline'           => $outline,
            'questions'         => self::texts( self::rows( $payload, 'questions' ) ),
            'target_word_count' => max( 0, (int) ( $payload['target_word_count'] ?? 0 ) ),
            'related_terms'     => self::texts( self::rows( $payload, 'related_terms' ) ),
            'competing_urls'    => $pages,
        );
    }

    /**
     * A list field of the result.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $payload Unwrapped webhook result.
     * @param string               $key     Field name.
     *
     * @return array<int, mixed> The list, or an empty array when missing.
     */
    private static function rows( array $payload, string $key ): array {
        return isset( $payload[ $key ] ) && is_array( $payload[ $key ] ) ? array_values( $payload[ $key ] ) : array();
    }

    /**
     * Clean a list of plain strings, dropping empty and repeated ones.
     *
     * @since 1.0.0
     *
     * @param array<int, mixed> $items Raw items.
     *
     * @return string[] Cleaned strings.
     */
    private static function texts( array $items ): array {
        $out  = array();
        $seen = array();
        foreach ( $items as $item ) {
            if ( count( $out ) >= self::MAX_ITEMS ) {
                break;
            }
            $text = is_scalar( $item ) ? sanitize_text_field( (string) $item ) : '';
            $key  = strtolower( $text );
            if ( '' === $text || isset( $seen[ $key ] ) ) {
                continue;
            }
            $seen[ $key ] = true;
            $out[]        = $text;
        }

        return $out;
    }
}
