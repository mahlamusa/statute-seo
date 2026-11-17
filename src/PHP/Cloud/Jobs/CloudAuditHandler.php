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
 * Connect performs all third-party provider routing and shape normalisation.
 * The plugin persists the
 * already-normalised payload verbatim plus a server-side received_at marker.
 * No vendor identifier, no provider-specific key, and no per-provider
 * variant exists in this code path; the boundary is a single endpoint, a
 * single job type, a single handler, and a single storage key.
 *
 * The cloud audit is site-level: the payload is stored in the site option
 * `statute_seo_cloud_audit`, which the Site Auditor reads.
 *
 * On every successful persist the handler fires
 * `do_action( 'statute_seo_cloud_audit_received', $payload )` so
 * Pro / extensions can react.
 *
 * Defence-in-depth: the handler scans the payload for any of the native
 * provider-specific keys Connect's normaliser is contractually required to
 * strip. On detection, the payload is logged and skipped —
 * never silently stored. Connect's golden-vector test is the primary
 * enforcement; this is the belt-and-suspenders backstop.
 *
 * @since 1.0.0
 */
final class CloudAuditHandler {

    /**
     * Site-option key under which the normalised cloud-audit payload is
     * stored.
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
     * Persists the normalised payload (plus received_at) to the site option.
     * Logs and drops payloads that fail the forbidden-key scan. The
     * dispatcher removes the pending-job row regardless of outcome.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $payload Normalised webhook payload from Connect.
     *
     * @return void
     */
    public static function handle( array $payload ): void {
        if ( self::contains_forbidden_keys( $payload ) ) {
            self::log( 'cloud_audit payload rejected: contains forbidden provider-specific key (Connect normaliser regression suspected); not persisted.' );
            return;
        }

        $stored = array_merge(
            $payload,
            array( 'received_at' => current_time( 'mysql', true ) )
        );

        update_option( self::SITE_OPTION_KEY, $stored, false );

        /**
         * Fires after a normalised cloud-audit payload has been persisted.
         *
         * @since 1.0.0
         *
         * @param array<string, mixed> $payload The normalised payload as received from Connect (without received_at).
         */
        do_action( 'statute_seo_cloud_audit_received', $payload );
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
     * Only writes when WP_DEBUG is on, so a live site's log is not filled on
     * every audit run. Wrapped so tests can stub the write and so future
     * routing (e.g. a structured logger) only changes here.
     *
     * @since 1.0.0
     *
     * @param string $message Human-readable log message.
     *
     * @return void
     */
    private static function log( string $message ): void {
        if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
            return;
        }
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
        error_log( '[statute-seo][cloud_audit] ' . $message );
    }
}
