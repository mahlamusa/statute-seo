<?php
/**
 * BulkActions — adds the "Optimize SEO" and "Run SEO Audit" bulk actions to
 * post list tables.
 *
 * @package StatuteSeo\Admin
 * @since   1.0.0
 */

namespace StatuteSeo\Admin;

use StatuteSeo\Cloud\Hub\HubClient;
use StatuteSeo\Jobs\JobDispatcher;
use StatuteSeo\Jobs\RunAuditJob;
use StatuteSeo\Optimize\OptimizeMetrics;
use StatuteSeo\Optimize\OptimizeService;
use StatuteSeo\Services\BulkOptimizeService;
use StatuteSeo\Settings;
use WP_Error;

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
     * Request field carrying the scope groups chosen in the optimize modal.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const GROUPS_FIELD = 'statute_seo_optimize_groups';

    /**
     * Request field set when the optimize modal's featured image option is checked.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const FEATURED_IMAGE_FIELD = 'statute_seo_optimize_featured_image';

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
     * Requires the optimizer capability; posts the user may not edit are
     * skipped by the service. Delegates to {@see BulkOptimizeService} so the cloud contract (per-post
     * metric payload, 50-post cap, progress transient) stays in one place.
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

        if ( ! current_user_can( 'statute_seo_optimizer' ) && ! current_user_can( 'manage_options' ) ) {
            set_transient(
                self::OPTIMIZE_NOTICE_PREFIX . $user_id,
                array(
                    'type'    => 'error',
                    'message' => __( 'You are not allowed to optimize posts with AI.', 'statute-seo' ),
                    'status'  => 403,
                    'code'    => 'forbidden',
                ),
                5 * MINUTE_IN_SECONDS
            );
            return $redirect_to;
        }

        $result = ( new BulkOptimizeService() )->queue( $ids, $user_id, $this->requested_groups(), $this->requested_featured_image() );

        $notice = is_wp_error( $result )
            ? $this->build_optimize_error_notice( $result )
            : array(
                'type'     => 'success',
                'count'    => (int) $result['queued'],
                'skipped'  => (int) $result['skipped'],
                'too_long' => (int) $result['too_long'],
            );

        set_transient( self::OPTIMIZE_NOTICE_PREFIX . $user_id, $notice, 5 * MINUTE_IN_SECONDS );

        return $redirect_to;
    }

    /**
     * Scope groups the user picked in the optimize scope modal.
     *
     * The modal adds them to the list-table form before it submits; core has
     * already verified the bulk-posts nonce for this request.
     *
     * @since 1.0.0
     *
     * @return string[] Known group keys.
     */
    private function requested_groups(): array {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Bulk action request; core checks the bulk-posts nonce before handle_bulk_actions runs. Values are whitelisted below.
        $raw = isset( $_REQUEST[ self::GROUPS_FIELD ] ) ? wp_unslash( (array) $_REQUEST[ self::GROUPS_FIELD ] ) : array();
        return OptimizeMetrics::sanitize_groups( array_map( 'sanitize_key', $raw ) );
    }

    /**
     * Whether the user asked the optimize scope modal to set missing featured images.
     *
     * @since 1.0.0
     *
     * @return bool True when the option was checked.
     */
    private function requested_featured_image(): bool {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Bulk action request; core checks the bulk-posts nonce before handle_bulk_actions runs.
        return isset( $_REQUEST[ self::FEATURED_IMAGE_FIELD ] ) && '1' === sanitize_text_field( wp_unslash( (string) $_REQUEST[ self::FEATURED_IMAGE_FIELD ] ) );
    }

    /**
     * Build the optimize notice payload for a failed bulk-optimize request.
     *
     * Keeps the HTTP status and API error code that ApiClient stores in the
     * error data so the notice can tell a credit shortfall (402) from a plan
     * gate (426 plan_upgrade_required). Errors raised before reaching the
     * cloud carry no data and get a zero status and empty code.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Error returned by BulkOptimizeService::queue().
     *
     * @return array{type: string, message: string, status: int, code: string} Notice payload.
     */
    private function build_optimize_error_notice( WP_Error $error ): array {
        $data = $error->get_error_data();

        return array(
            'type'    => 'error',
            'message' => OptimizeService::error_message( $error ),
            'status'  => is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0,
            'code'    => is_array( $data ) && isset( $data['code'] ) ? (string) $data['code'] : '',
        );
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
     * Shows the queued and skipped counts or the error returned by the cloud / service.
     * Credit and plan errors explain the cause and link to the hub Billing page.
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
            $billing_message = $this->get_billing_error_message( (int) $notice['status'], (string) $notice['code'] );
            if ( null !== $billing_message ) {
                $this->render_billing_notice( $billing_message );
                return;
            }
            $this->render_notice( 'error', (string) ( $notice['message'] ?? '' ) );
            return;
        }

        $count = (int) ( $notice['count'] ?? 0 );
        if ( $count <= 0 ) {
            return;
        }
        $message = sprintf(
            /* translators: %d: number of posts queued */
            _n( '%d post queued for SEO optimization.', '%d posts queued for SEO optimization.', $count, 'statute-seo' ),
            $count
        );
        $skipped = (int) ( $notice['skipped'] ?? 0 );
        if ( $skipped > 0 ) {
            $message .= ' ' . sprintf(
                /* translators: %d: number of posts skipped */
                _n( '%d post skipped: nothing to optimize.', '%d posts skipped: nothing to optimize.', $skipped, 'statute-seo' ),
                $skipped
            );
        }
        $too_long = (int) ( $notice['too_long'] ?? 0 );
        if ( $too_long > 0 ) {
            $message .= ' ' . sprintf(
                /* translators: %d: number of posts skipped for length */
                _n( '%d post skipped: too long to optimize with AI.', '%d posts skipped: too long to optimize with AI.', $too_long, 'statute-seo' ),
                $too_long
            );
        }
        $this->render_notice( 'success', $message );
    }

    /**
     * Explain a bulk-optimize error that the user can resolve on the Billing page.
     *
     * Statute Cloud answers 402 when the account has no credits left, 429
     * `credits_exhausted` when it cannot afford the whole batch, and 426
     * with `plan_upgrade_required` when the plan does not include the feature.
     * Any other 426 means the plugin itself is outdated, which Billing cannot fix.
     *
     * @since 1.0.0
     *
     * @param int    $status HTTP status returned by Statute Cloud.
     * @param string $code   API error code returned by Statute Cloud.
     *
     * @return string|null Translated message, or null when Billing does not apply.
     */
    private function get_billing_error_message( int $status, string $code ): ?string {
        if ( 402 === $status || ( 429 === $status && 'credits_exhausted' === $code ) ) {
            return __( 'You do not have enough Statute Cloud credits to optimize these posts. Buy more credits or upgrade your plan to continue.', 'statute-seo' );
        }
        if ( 426 === $status && 'plan_upgrade_required' === $code ) {
            return __( 'Bulk SEO optimization is not included in your current Statute Cloud plan. Upgrade your plan to use it.', 'statute-seo' );
        }
        return null;
    }

    /**
     * Render a dismissible error notice with a link to the hub Billing page.
     *
     * @since 1.0.0
     *
     * @param string $message Already-translated message; escaped here.
     *
     * @return void
     */
    private function render_billing_notice( string $message ): void {
        printf(
            '<div class="notice notice-error is-dismissible"><p>%s <a href="%s" target="_blank" rel="noopener noreferrer">%s</a></p></div>',
            esc_html( $message ),
            esc_url( HubClient::get_hub_web_url() . '/billing' ),
            esc_html__( 'Go to Billing', 'statute-seo' )
        );
    }
}
