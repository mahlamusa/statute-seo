<?php
/**
 * Statute Cloud — service-agnostic cloud audit job handler.
 *
 * @package StatuteSeo\Cloud\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\Jobs;

defined( 'ABSPATH' ) || exit;

/**
 * Receives a normalised cloud-audit webhook payload from Statute Connect.
 *
 * Connect performs all third-party provider routing and shape normalisation
 * (statute-connect spec C13-cloud-audit-routing). The plugin persists the
 * already-normalised payload verbatim plus a server-side received_at marker.
 * No vendor identifier, no provider-specific key, and no per-provider
 * variant exists in this code path; the boundary is a single endpoint, a
 * single job type, a single handler, and a single storage key.
 *
 * Persistence target:
 *   - post meta `_statute_seo_cloud_audit` when $post_id > 0 and the post
 *     exists;
 *   - site option `statute_seo_cloud_audit` when $post_id === 0 (site-level
 *     audit).
 *
 * On every successful persist the handler fires
 * `do_action( 'statute_seo_cloud_audit_received', $post_id, $payload )` so
 * Pro / extensions can react.
 *
 * Defence-in-depth: the handler scans the payload for any of the native
 * provider-specific keys Connect's normaliser is contractually required to
 * strip (spec 053 §7). On detection, the payload is logged and skipped —
 * never silently stored. Connect's golden-vector test is the primary
 * enforcement; this is the belt-and-suspenders backstop.
 *
 * @since 1.0.0 Added as part of spec 053 (Cloud Audit Reception).
 */
final class CloudAuditHandler {

    /**
     * Post-meta key under which the normalised cloud-audit payload is stored
     * for per-post audits.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const POST_META_KEY = '_statute_seo_cloud_audit';

    /**
     * Site-option key under which the normalised cloud-audit payload is
     * stored when no specific post is targeted (post_id === 0).
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const SITE_OPTION_KEY = 'statute_seo_cloud_audit';

    /**
     * Provider-specific payload keys Connect's normaliser must strip before
     * delivery. Any of these in the inbound payload indicates a Connect-side
     * regression; the handler refuses to persist such payloads.
     *
     * Kept private and scoped to forbidden-key detection only — these
     * identifiers are normalised-shape negative-space markers, not vendor
     * references the plugin reasons about.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const FORBIDDEN_KEYS = array(
        'domain_rating',
        'url_rating',
        'authority_score',
        'paid_traffic_estimate',
        'domain_authority',
        'page_authority',
        'spam_score',
    );

    /**
     * Handle a completed cloud-audit webhook payload.
     *
     * Persists the normalised payload (plus received_at) to per-post meta
     * when $post_id > 0 and the post exists, or to the site option when
     * $post_id === 0. Logs and drops payloads that fail the forbidden-key
     * scan, and logs and drops when the target post no longer exists. The
     * dispatcher removes the pending-job row regardless of outcome.
     *
     * @since 1.0.0
     *
     * @param int                  $post_id Target post ID, or 0 for a site-level audit.
     * @param array<string, mixed> $payload Normalised webhook payload from Connect.
     *
     * @return void
     */
    public static function handle( int $post_id, array $payload ): void {
        if ( self::contains_forbidden_keys( $payload ) ) {
            self::log( 'cloud_audit payload rejected: contains forbidden provider-specific key (Connect normaliser regression suspected); not persisted.' );
            return;
        }

        if ( $post_id > 0 && ! get_post( $post_id ) ) {
            self::log( sprintf( 'cloud_audit payload dropped: post %d no longer exists.', $post_id ) );
            return;
        }

        $stored = array_merge(
            $payload,
            array( 'received_at' => current_time( 'mysql', true ) )
        );

        if ( $post_id > 0 ) {
            update_post_meta( $post_id, self::POST_META_KEY, $stored );
        } else {
            update_option( self::SITE_OPTION_KEY, $stored, false );
        }

        /**
         * Fires after a normalised cloud-audit payload has been persisted.
         *
         * @since 1.0.0
         *
         * @param int                  $post_id Target post ID, or 0 for a site-level audit.
         * @param array<string, mixed> $payload The normalised payload as received from Connect (without received_at).
         */
        do_action( 'statute_seo_cloud_audit_received', $post_id, $payload );
    }

    /**
     * Recursively scan an array for any forbidden provider-specific key.
     *
     * Used as a defence-in-depth check against a Connect-side normaliser
     * regression leaking native provider field names into the plugin.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $payload Payload (or sub-payload) to scan.
     *
     * @return bool True when at least one forbidden key is present.
     */
    private static function contains_forbidden_keys( array $payload ): bool {
        foreach ( $payload as $key => $value ) {
            if ( is_string( $key ) && in_array( $key, self::FORBIDDEN_KEYS, true ) ) {
                return true;
            }
            if ( is_array( $value ) && self::contains_forbidden_keys( $value ) ) {
                return true;
            }
        }
        return false;
    }

    /**
     * Write a non-fatal info / warning message to the PHP error log.
     *
     * Wrapped so tests can stub the write and so future routing (e.g. a
     * structured logger) only changes here.
     *
     * @since 1.0.0
     *
     * @param string $message Human-readable log message.
     *
     * @return void
     */
    private static function log( string $message ): void {
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        error_log( '[statute-seo][cloud_audit] ' . $message );
    }
}
