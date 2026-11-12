<?php
/**
 * Statute Cloud keyword research job handler.
 *
 * @package StatuteSeo\Cloud\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\Jobs;

use StatuteSeo\Services\KeywordResearch\KeywordResearchStore;

defined( 'ABSPATH' ) || exit;

/**
 * Stores keyword research webhook results for the user who started the run.
 *
 * Handles both the AI keyword research job (`keyword_research`, rows keyed
 * by `term`) and the DataForSEO keyword ideas job
 * (`dataforseo_keyword_ideas`, rows keyed by `keyword`), normalising both to
 * `{ term, search_volume, difficulty, intent, cpc }`. The user comes from the
 * pending job record, never from the payload.
 *
 * @since 1.0.0
 */
final class KeywordResearchHandler {

    /**
     * Pending job types this handler owns.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public const TYPES = array( 'keyword_research', 'dataforseo_keyword_ideas' );

    /**
     * Most rows kept per run.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const MAX_ROWS = 200;

    /**
     * Search intents the results table shows.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const INTENTS = array( 'informational', 'navigational', 'commercial', 'transactional' );

    /**
     * Store a completed run.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $job     Pending job record (carries `job_id` and `user_id`).
     * @param array<string, mixed> $payload Unwrapped webhook result.
     *
     * @return bool False when the job has no user to store the result for; true when stored or superseded by a newer run.
     */
    public static function handle( array $job, array $payload ): bool {
        $user_id = (int) ( $job['user_id'] ?? 0 );
        if ( $user_id < 1 ) {
            return false;
        }
        if ( ! UserJobGuard::is_current( KeywordResearchStore::get( $user_id ), (string) ( $job['job_id'] ?? '' ), $job ) ) {
            return true;
        }

        $current = KeywordResearchStore::get( $user_id );
        $rows    = isset( $payload['keywords'] ) && is_array( $payload['keywords'] ) ? $payload['keywords'] : array();

        KeywordResearchStore::save(
            $user_id,
            array_merge(
                $current,
                array(
                    'status'   => 'completed',
                    'job_id'   => (string) ( $job['job_id'] ?? '' ),
                    'keywords' => self::normalise_rows( $rows ),
                    'message'  => '',
                )
            )
        );

        return true;
    }

    /**
     * Record a failed run, hooked to `statute_seo_cloud_job_failed`.
     *
     * The cloud's own error text is not shown: the user gets what happened
     * to their credits and what to do next instead. Statute Cloud releases
     * the credits of every run it fails, so its failures say no credits were
     * charged. A result that came back but could not be stored here
     * (`handler_exception`) was charged, so its message makes no such claim.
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
        $type    = (string) ( $job['type'] ?? '' );
        $user_id = (int) ( $job['user_id'] ?? 0 );
        if ( ! in_array( $type, self::TYPES, true ) || $user_id < 1 || ! UserJobGuard::is_current( KeywordResearchStore::get( $user_id ), $job_id, $job ) ) {
            return;
        }

        $code = isset( $payload['error']['code'] ) ? (string) $payload['error']['code'] : '';
        if ( 'handler_exception' === $code ) {
            $message = __( 'Statute Cloud returned the keyword ideas, but this site could not save them. Try again.', 'statute-seo' );
        } elseif ( 'dataforseo_keyword_ideas' === $type ) {
            $message = __( 'Live keyword data is not available right now. No credits were charged for this search. Try the AI estimates instead.', 'statute-seo' );
        } else {
            $message = __( 'Keyword research failed on Statute Cloud. No credits were charged for this search. Try again in a few minutes.', 'statute-seo' );
        }

        $current = KeywordResearchStore::get( $user_id );
        KeywordResearchStore::save(
            $user_id,
            array_merge(
                $current,
                array(
                    'status'  => 'failed',
                    'job_id'  => $job_id,
                    'message' => $message,
                )
            )
        );
    }

    /**
     * Normalise result rows from either source.
     *
     * @since 1.0.0
     *
     * @param array<int, mixed> $rows Raw rows.
     *
     * @return array<int, array{term: string, search_volume: int, difficulty: int, intent: string, cpc: float}> Rows with a term, de-duplicated.
     */
    private static function normalise_rows( array $rows ): array {
        $out  = array();
        $seen = array();
        foreach ( $rows as $row ) {
            if ( count( $out ) >= self::MAX_ROWS ) {
                break;
            }
            if ( ! is_array( $row ) ) {
                continue;
            }
            $term = sanitize_text_field( (string) ( $row['term'] ?? ( $row['keyword'] ?? '' ) ) );
            $key  = strtolower( $term );
            if ( '' === $term || isset( $seen[ $key ] ) ) {
                continue;
            }
            $seen[ $key ] = true;

            $intent = strtolower( (string) ( $row['intent'] ?? '' ) );
            $out[]  = array(
                'term'          => $term,
                'search_volume' => max( 0, (int) ( $row['search_volume'] ?? 0 ) ),
                'difficulty'    => min( 100, max( 0, (int) ( $row['difficulty'] ?? 0 ) ) ),
                'intent'        => in_array( $intent, self::INTENTS, true ) ? $intent : '',
                'cpc'           => max( 0.0, (float) ( $row['cpc'] ?? 0 ) ),
            );
        }

        return $out;
    }
}
