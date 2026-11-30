<?php
/**
 * Runs and reads the stored SEO audit of a post.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

use StatuteSeo\Jobs\RunAuditJob;

defined( 'ABSPATH' ) || exit;

/**
 * The stored audit of a post: running it again, reading it back, its score
 * and the checks it fails.
 *
 * Used by the Statute SEO posts list, its export and its audit route, and
 * by the post SEO abilities for AI agents, so each reports the same score
 * and checks.
 *
 * @since 1.0.0
 */
class PostAudit {

    /**
     * Run the audit of a post now and store it.
     *
     * Runs like the queued audit job, under its per-post lock: when an audit
     * of the post is already running, nothing new runs and the stored audit
     * is returned.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return array<string, mixed> The stored audit, or an empty array when the post has none.
     */
    public function run( int $post_id ): array {
        ( new RunAuditJob() )->handle( $post_id );

        return $this->stored( $post_id ) ?? array();
    }

    /**
     * The stored audit of a post.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return array<string, mixed>|null The audit, or null when none is stored.
     */
    public function stored( int $post_id ): ?array {
        $raw = get_post_meta( $post_id, '_statute_seo_audit_data', true );
        if ( is_array( $raw ) ) {
            return $raw;
        }
        if ( ! is_string( $raw ) || '' === $raw ) {
            return null;
        }

        $audit = json_decode( $raw, true );

        return is_array( $audit ) ? $audit : null;
    }

    /**
     * The score and audit time of a post, as the posts list shows them.
     *
     * The score of the stored audit wins over the cached score when it is
     * above zero.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return array{score: int, audited_at: int} Score from 0 to 100, and the audit time as a Unix timestamp (0 when never audited).
     */
    public function summary( int $post_id ): array {
        $audit      = $this->stored( $post_id );
        $score      = (int) get_post_meta( $post_id, '_statute_seo_score', true );
        $audited_at = 0;

        if ( is_array( $audit ) ) {
            if ( isset( $audit['score'] ) && (int) $audit['score'] > 0 ) {
                $score = (int) $audit['score'];
            }
            $audited_at = isset( $audit['audited_at'] ) ? (int) $audit['audited_at'] : 0;
        }

        return array(
            'score'      => $score,
            'audited_at' => $audited_at,
        );
    }

    /**
     * The checks of an audit.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $audit Audit from {@see self::stored()} or {@see self::run()}.
     *
     * @return array<int, array{id: string, section: string, status: string, message: string}> Checks, in audit order. Status is pass, warning, fail, info or na.
     */
    public function checks( array $audit ): array {
        $checks = array();
        foreach ( (array) ( $audit['criteria'] ?? array() ) as $section => $items ) {
            foreach ( (array) $items as $item ) {
                if ( ! is_array( $item ) ) {
                    continue;
                }
                $checks[] = array(
                    'id'      => (string) ( $item['id'] ?? '' ),
                    'section' => (string) $section,
                    'status'  => (string) ( $item['status'] ?? '' ),
                    'message' => (string) ( $item['message'] ?? '' ),
                );
            }
        }

        return $checks;
    }

    /**
     * The checks an audit fails or warns on.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $audit Audit from {@see self::stored()} or {@see self::run()}.
     *
     * @return array<int, array{id: string, section: string, status: string, message: string}> Checks, in audit order.
     */
    public function failing_checks( array $audit ): array {
        return array_values(
            array_filter(
                $this->checks( $audit ),
                static function ( array $check ): bool {
                    return in_array( $check['status'], PostSeoQuery::FAILING_STATUSES, true );
                }
            )
        );
    }
}
