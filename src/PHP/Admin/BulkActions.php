<?php
/**
 * BulkActions — adds the "Optimize SEO" and "Run SEO Audit" bulk actions to
 * post list tables.
 *
 * @package StatuteSeo\Admin
 * @since   1.0.0
 */

namespace StatuteSeo\Admin;

use StatuteSeo\Jobs\JobDispatcher;
use StatuteSeo\Jobs\RunAuditJob;
use StatuteSeo\Services\BulkOptimizeService;
use StatuteSeo\Settings;

/**
 * Registers the "Optimize SEO" and "Run SEO Audit" bulk actions on post list
 * tables for every post type configured in Settings optimization.post_types.
 *
 * "Optimize SEO" queues a Statute Cloud bulk-optimize job via
 * {@see BulkOptimizeService}; "Run SEO Audit" queues local audit jobs.
 *
 * @since 1.0.0
 */
class BulkActions {

    const ACTION_AUDIT = 'statute_seo_bulk_audit';

    const ACTION_OPTIMIZE = 'statute_seo_bulk_optimize';

    /**
     * Transient key prefix for the post-redirect optimize notice, keyed per user.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const OPTIMIZE_NOTICE_PREFIX = 'statute_seo_optimize_notice_';

    /**
     * Get post types that have SEO optimization enabled.
     *
     * @since 1.0.0
     *
     * @return array<int, string>
     */
    private function get_post_types(): array {
        $post_types = Settings::get_raw( 'optimization', 'post_types', array( 'post', 'page' ) );
        if ( ! is_array( $post_types ) ) {
            $post_types = array( 'post', 'page' );
        }
        return array_values( array_filter( array_map( 'sanitize_key', $post_types ) ) );
    }

    /**
     * Register bulk action filters and handlers for each configured post type.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        $post_types = $this->get_post_types();
        foreach ( $post_types as $post_type ) {
            add_filter( "bulk_actions-edit-{$post_type}", array( $this, 'add_bulk_actions' ) );
            add_filter( "handle_bulk_actions-edit-{$post_type}", array( $this, 'handle_bulk_action' ), 10, 3 );
        }
        add_action( 'admin_notices', array( $this, 'show_admin_notice' ) );
    }

    /**
     * Add the "Run SEO Audit" option to the bulk action dropdown.
     *
     * @since 1.0.0
     *
     * @param array<string, string> $actions Existing bulk actions.
     *
     * @return array<string, string>
     */
    public function add_bulk_actions( array $actions ): array {
        $actions[ self::ACTION_OPTIMIZE ] = __( 'Optimize SEO', 'statute-seo' );
        $actions[ self::ACTION_AUDIT ]    = __( 'Run SEO Audit', 'statute-seo' );
        return $actions;
    }

    /**
     * Handle bulk action execution.
     *
     * @since 1.0.0
     *
     * @param string $redirect_to Redirect URL after processing.
     * @param string $action      The bulk action being processed.
     * @param int[]  $post_ids    Selected post IDs.
     *
     * @return string Modified redirect URL.
     */
    public function handle_bulk_action( string $redirect_to, string $action, array $post_ids ): string {
        if ( self::ACTION_OPTIMIZE === $action ) {
            return $this->handle_optimize( $redirect_to, $post_ids );
        }
        if ( self::ACTION_AUDIT === $action ) {
            return $this->handle_audit( $redirect_to, $post_ids );
        }
        return $redirect_to;
    }

    /**
     * Queue selected posts for a Statute Cloud bulk-optimize job.
     *
     * Delegates to {@see BulkOptimizeService} so the cloud contract (per-post
     * content payload, 50-post cap, progress transient) stays in one place.
     * The outcome is stored in a per-user transient and surfaced by
     * {@see self::show_admin_notice()} after the post-action redirect.
     *
     * @since 1.0.0
     *
     * @param string $redirect_to Redirect URL.
     * @param int[]  $post_ids    Selected post IDs.
     *
     * @return string Unmodified redirect URL.
     */
    private function handle_optimize( string $redirect_to, array $post_ids ): string {
        $ids     = array_values( array_filter( array_map( 'absint', $post_ids ) ) );
        $user_id = get_current_user_id();

        $result = ( new BulkOptimizeService() )->queue( $ids, $user_id );

        $notice = is_wp_error( $result )
            ? array(
                'type'    => 'error',
                'message' => $result->get_error_message(),
            )
            : array(
                'type'  => 'success',
                'count' => (int) $result['queued'],
            );

        set_transient( self::OPTIMIZE_NOTICE_PREFIX . $user_id, $notice, 5 * MINUTE_IN_SECONDS );

        return $redirect_to;
    }

    /**
     * Queue selected posts for SEO audit via the JobDispatcher.
     *
     * @since 1.0.0
     *
     * @param string $redirect_to Redirect URL.
     * @param int[]  $post_ids    Selected post IDs.
     *
     * @return string Modified redirect URL with count param.
     */
    private function handle_audit( string $redirect_to, array $post_ids ): string {
        $count = 0;
        foreach ( $post_ids as $post_id ) {
            $post_id = absint( $post_id );
            if ( ! $post_id ) {
                continue;
            }
            // Each iteration has a distinct $post_id, so the dedup query
            // would never match — skip it to avoid N SELECTs per bulk submit.
            JobDispatcher::async_unchecked( new RunAuditJob( $post_id ) );
            ++$count;
        }
        return add_query_arg( 'statute_seo_audited', $count, $redirect_to );
    }

    /**
     * Display admin notice after bulk action processing.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function show_admin_notice(): void {
        $this->show_optimize_notice();

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display flag set by handle_audit_action() on the redirect URL we control; absint() below caps untrusted input. No state change.
        if ( ! isset( $_GET['statute_seo_audited'] ) ) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- See above; value is sanitized via absint() and escaped via esc_html() at render.
        $count = absint( $_GET['statute_seo_audited'] );
        if ( $count <= 0 ) {
            return;
        }
        $this->render_notice(
            'success',
            sprintf(
                /* translators: %d: number of posts queued */
                _n( '%d post queued for SEO audit.', '%d posts queued for SEO audit.', $count, 'statute-seo' ),
                $count
            )
        );
    }

    /**
     * Render a dismissible admin notice.
     *
     * @since 1.0.0
     *
     * @param string $type    Notice type slug (e.g. success, error, warning).
     * @param string $message Already-translated message; escaped here.
     *
     * @return void
     */
    private function render_notice( string $type, string $message ): void {
        printf(
            '<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
            esc_attr( $type ),
            esc_html( $message )
        );
    }

    /**
     * Render the post-redirect "Optimize SEO" notice, if one is pending.
     *
     * Reads and clears the per-user transient set by {@see self::handle_optimize()}.
     * Shows a success count or the error returned by the cloud / service.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function show_optimize_notice(): void {
        $user_id = get_current_user_id();
        $notice  = get_transient( self::OPTIMIZE_NOTICE_PREFIX . $user_id );
        if ( ! is_array( $notice ) ) {
            return;
        }
        delete_transient( self::OPTIMIZE_NOTICE_PREFIX . $user_id );

        if ( 'error' === ( $notice['type'] ?? '' ) ) {
            $this->render_notice( 'error', (string) ( $notice['message'] ?? '' ) );
            return;
        }

        $count = (int) ( $notice['count'] ?? 0 );
        if ( $count <= 0 ) {
            return;
        }
        $this->render_notice(
            'success',
            sprintf(
                /* translators: %d: number of posts queued */
                _n( '%d post queued for SEO optimization.', '%d posts queued for SEO optimization.', $count, 'statute-seo' ),
                $count
            )
        );
    }
}
