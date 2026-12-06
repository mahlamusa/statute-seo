<?php
namespace StatuteSeo\Audit;

defined( 'ABSPATH' ) || exit;

/**
 * Stores a post's quick-audit result in post meta.
 *
 * The audit is kept as JSON in `_statute_seo_audit_data` (the meta is
 * registered as a string), with the audit time and score beside it. The drawer
 * save, the queued audit job, the site audit and lazy evaluation all store the
 * result through here so they write the same shape. The stored JSON also holds
 * `stored_at`, the Unix time it was saved with microseconds, so a bulk audit
 * can tell an audit stored after it was queued from one stored earlier in the
 * same second.
 *
 * @since 1.0.0
 */
final class AuditMetaStore {

    /**
     * Save an audit result for a post.
     *
     * The JSON is slashed because update_post_meta() unslashes what it is
     * given, which would otherwise strip the backslashes JSON uses to escape
     * quotes and non-ASCII characters and leave a value that no longer decodes.
     *
     * @since 1.0.0
     *
     * @param int                  $post_id Post ID.
     * @param array<string, mixed> $audit   Audit result from AuditEngine::run_quick_audit().
     *
     * @return void
     */
    public static function save( int $post_id, array $audit ): void {
        $audit['stored_at'] = microtime( true );
        update_post_meta( $post_id, '_statute_seo_audit_data', wp_slash( wp_json_encode( $audit ) ) );
        update_post_meta( $post_id, '_statute_seo_last_audit', current_time( 'mysql' ) );
        if ( isset( $audit['score'] ) ) {
            update_post_meta( $post_id, '_statute_seo_score', (int) $audit['score'] );
        }
    }

    /**
     * Read the stored audit of a post.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return array<string, mixed>|null The decoded audit, or null when none is stored.
     */
    public static function read( int $post_id ): ?array {
        $raw = get_post_meta( $post_id, '_statute_seo_audit_data', true );
        if ( ! is_string( $raw ) || '' === $raw ) {
            return null;
        }

        $audit = json_decode( $raw, true );

        return is_array( $audit ) ? $audit : null;
    }
}
