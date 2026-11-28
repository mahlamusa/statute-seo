<?php
/**
 * BulkActions — adds the "Optimize SEO", "Generate SEO titles and
 * descriptions" and "Run SEO Audit" bulk actions to post list tables.
 *
 * @package StatuteSeo\Admin
 * @since   1.0.0
 */

namespace StatuteSeo\Admin;

use StatuteSeo\Cloud\CloudErrorMapper;
use StatuteSeo\Optimize\OptimizeMetrics;
use StatuteSeo\Optimize\OptimizeService;
use StatuteSeo\Services\BulkAuditService;
use StatuteSeo\Services\BulkOptimizeService;
use StatuteSeo\Services\DrawerAccess;
use StatuteSeo\TrackedPostTypes;
use StatuteSeo\Utils\PostTypeLabels;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Registers the "Optimize SEO", "Generate SEO titles and descriptions" and
 * "Run SEO Audit" bulk actions on post list tables for every post type
 * configured in Settings optimization.post_types.
 *
 * "Optimize SEO" queues a Statute Cloud bulk-optimize job via
 * {@see BulkOptimizeService}; "Run SEO Audit" queues local audit jobs.
 * "Generate SEO titles and descriptions" is handled in the browser: the
 * drawer app opens its dialog and queues the run through the bulk meta REST
 * route, so the form only submits that action when JavaScript is off, and
 * then gets a notice saying the action needs JavaScript.
 *
 * @since 1.0.0
 */
class BulkActions {

    const ACTION_AUDIT = 'statute_seo_bulk_audit';

    const ACTION_OPTIMIZE = 'statute_seo_bulk_optimize';

    /**
     * Bulk action that generates SEO titles and meta descriptions with AI.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ACTION_META = 'statute_seo_bulk_meta';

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
     * Request field carrying how many selected posts the optimize modal left out for lack of an SEO audit.
     *
     * The modal submits only the posts it priced, so these posts never reach
     * the service; the count keeps them in the notice.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const NOT_AUDITED_FIELD = 'statute_seo_optimize_not_audited';

    /**
     * Transient key prefix for the post-redirect optimize notice, keyed per user.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const OPTIMIZE_NOTICE_PREFIX = 'statute_seo_optimize_notice_';

    /**
     * Script handle of the SEO drawer app, which hosts the Connect and credits dialogs.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const DRAWER_HANDLE = 'statute-seo-drawer';

    /**
     * Mapped cloud error codes the drawer answers with the Connect or credits dialog.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const DIALOG_ERROR_CODES = array(
        CloudErrorMapper::NOT_CONNECTED,
        CloudErrorMapper::INSUFFICIENT_CREDITS,
        CloudErrorMapper::PLAN_REQUIRED,
        CloudErrorMapper::SITE_LOCKED,
        CloudErrorMapper::SITE_MOVED,
        CloudErrorMapper::ORGANIZATION_LOCKED,
    );

    /**
     * Get post types that have SEO optimization enabled.
     *
     * Read before post types are registered, to name the list table hooks,
     * so the list can include a post type this site does not have.
     *
     * @since 1.0.0
     *
     * @return array<int, string>
     */
    public static function get_post_types(): array {
        return TrackedPostTypes::get_raw();
    }

    /**
     * Register bulk action filters and handlers for each configured post type.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        $post_types = self::get_post_types();
        foreach ( $post_types as $post_type ) {
            add_filter( "bulk_actions-edit-{$post_type}", array( $this, 'add_bulk_actions' ) );
            add_filter( "handle_bulk_actions-edit-{$post_type}", array( $this, 'handle_bulk_action' ), 10, 3 );
        }
        add_action( 'admin_notices', array( $this, 'show_admin_notice' ) );
    }

    /**
     * Add the "Optimize SEO", "Generate SEO titles and descriptions" and "Run SEO Audit" options to the bulk action dropdown.
     *
     * The two AI actions are only offered to users who may run them, so a
     * contributor never picks one and gets a not-allowed error back.
     *
     * @since 1.0.0
     *
     * @param array<string, string> $actions Existing bulk actions.
     *
     * @return array<string, string> Bulk actions with the Statute SEO ones added.
     */
    public function add_bulk_actions( array $actions ): array {
        if ( self::can_run_ai_actions() ) {
            $actions[ self::ACTION_OPTIMIZE ] = __( 'Optimize SEO', 'statute-seo' );
            $actions[ self::ACTION_META ]     = __( 'Generate SEO titles and descriptions', 'statute-seo' );
        }
        $actions[ self::ACTION_AUDIT ] = __( 'Run SEO Audit', 'statute-seo' );
        return $actions;
    }

    /**
     * Whether the current user may run the AI bulk actions.
     *
     * The same check as the optimize and bulk titles REST routes: the
     * Content Optimizer capability or manage_options.
     *
     * @since 1.0.0
     *
     * @return bool True when the user may optimize posts and generate titles and descriptions with AI.
     */
    private static function can_run_ai_actions(): bool {
        return DrawerAccess::can_optimize();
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
        if ( self::ACTION_META === $action ) {
            return $this->handle_meta_without_script( $redirect_to );
        }
        return $redirect_to;
    }

    /**
     * Explain that the titles and descriptions bulk action needs JavaScript.
     *
     * The drawer app intercepts this action in the browser, so the form only
     * submits it when scripts are off. Nothing is queued; the notice tells
     * the user why.
     *
     * @since 1.0.0
     *
     * @param string $redirect_to Redirect URL.
     *
     * @return string Unmodified redirect URL.
     */
    private function handle_meta_without_script( string $redirect_to ): string {
        set_transient(
            self::OPTIMIZE_NOTICE_PREFIX . get_current_user_id(),
            array(
                'type'    => 'error',
                'message' => __( 'Generating SEO titles and descriptions needs JavaScript. Turn it on in your browser and try again.', 'statute-seo' ),
            ),
            5 * MINUTE_IN_SECONDS
        );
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

        if ( ! self::can_run_ai_actions() ) {
            set_transient(
                self::OPTIMIZE_NOTICE_PREFIX . $user_id,
                array(
                    'type'    => 'error',
                    'message' => sprintf(
                        /* translators: %s: plural label of the listed post type, such as Posts or Articles. */
                        __( 'You are not allowed to optimize %s with AI.', 'statute-seo' ),
                        PostTypeLabels::plural( $this->listed_post_type() )
                    ),
                ),
                5 * MINUTE_IN_SECONDS
            );
            return $redirect_to;
        }

        $result = ( new BulkOptimizeService() )->queue( $ids, $user_id, $this->requested_groups(), $this->requested_featured_image() );

        $notice = is_wp_error( $result )
            ? $this->build_optimize_error_notice( $result )
            : array(
                'type'        => 'success',
                'count'       => (int) $result['queued'],
                'skipped'     => (int) $result['skipped'],
                'too_long'    => (int) $result['too_long'],
                'in_progress' => (int) $result['in_progress'],
                'not_audited' => (int) $result['not_audited'] + $this->requested_not_audited(),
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
        $raw = isset( $_REQUEST[ self::GROUPS_FIELD ] ) ? array_map( 'sanitize_key', wp_unslash( (array) $_REQUEST[ self::GROUPS_FIELD ] ) ) : array();
        return OptimizeMetrics::sanitize_groups( $raw );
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
     * How many selected posts the optimize scope modal left out for lack of an SEO audit.
     *
     * The modal unchecks them before it submits, so the service never sees
     * them; the count only feeds the notice and is capped at one batch.
     *
     * @since 1.0.0
     *
     * @return int Number of posts, 0 to {@see BulkOptimizeService::MAX_POSTS}.
     */
    private function requested_not_audited(): int {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Bulk action request; core checks the bulk-posts nonce before handle_bulk_actions runs. Display-only count, capped below.
        $raw = isset( $_REQUEST[ self::NOT_AUDITED_FIELD ] ) ? absint( wp_unslash( $_REQUEST[ self::NOT_AUDITED_FIELD ] ) ) : 0;
        return min( $raw, BulkOptimizeService::MAX_POSTS );
    }

    /**
     * Build the optimize notice payload for a failed bulk-optimize request.
     *
     * A missing connection, a credit shortfall or a plan gate is kept as the
     * mapped cloud error, which the drawer turns into the Connect or credits
     * dialog after the redirect. Anything else is a plain error message.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Error returned by BulkOptimizeService::queue().
     *
     * @return array{type: string, message?: string, error?: array<string, mixed>} Notice payload: type `cloud` with the mapped error, or `error` with a message.
     */
    private function build_optimize_error_notice( WP_Error $error ): array {
        $mapped = CloudErrorMapper::map( $error );
        if ( in_array( $mapped['code'], self::DIALOG_ERROR_CODES, true ) ) {
            unset( $mapped['status'] );

            return array(
                'type'  => 'cloud',
                'error' => $mapped,
            );
        }

        return array(
            'type'    => 'error',
            'message' => OptimizeService::error_message( $error ),
        );
    }

    /**
     * Queue selected posts for SEO audit via the BulkAuditService.
     *
     * Posts the user may not edit are skipped by the service.
     *
     * @since 1.0.0
     *
     * @param string $redirect_to Redirect URL.
     * @param int[]  $post_ids    Selected post IDs.
     *
     * @return string Modified redirect URL with the queued and skipped counts.
     */
    private function handle_audit( string $redirect_to, array $post_ids ): string {
        $result = ( new BulkAuditService() )->queue( $post_ids );

        return add_query_arg(
            array(
                'statute_seo_audited'       => $result['queued'],
                'statute_seo_audit_skipped' => $result['skipped'],
            ),
            $redirect_to
        );
    }

    /**
     * Display admin notice after bulk action processing.
     *
     * The audit and optimize notices name the listed items by their post
     * type's labels, so the Pages list says Pages and the Articles list says
     * Articles.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function show_admin_notice(): void {
        $post_type = $this->listed_post_type();
        $this->show_optimize_notice( $post_type );

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display flag set by handle_audit_action() on the redirect URL we control; absint() below caps untrusted input. No state change.
        if ( ! isset( $_GET['statute_seo_audited'] ) ) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- See above; value is sanitized via absint() and escaped via esc_html() at render.
        $count = absint( $_GET['statute_seo_audited'] );
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- See above; value is sanitized via absint() and escaped via esc_html() at render.
        $skipped = isset( $_GET['statute_seo_audit_skipped'] ) ? absint( $_GET['statute_seo_audit_skipped'] ) : 0;

        $parts = array();
        if ( $count > 0 ) {
            $parts[] = sprintf(
                /* translators: 1: number of items queued, 2: post type label for that number, such as Posts or Article. */
                _n( '%1$d %2$s queued for SEO audit.', '%1$d %2$s queued for SEO audit.', $count, 'statute-seo' ),
                $count,
                PostTypeLabels::for_count( $post_type, $count )
            );
        }
        if ( $skipped > 0 ) {
            $parts[] = sprintf(
                /* translators: 1: number of items skipped, 2: post type label for that number, such as Posts or Article. */
                _n( '%1$d %2$s skipped: you are not allowed to edit it.', '%1$d %2$s skipped: you are not allowed to edit them.', $skipped, 'statute-seo' ),
                $skipped,
                PostTypeLabels::for_count( $post_type, $skipped )
            );
        }
        if ( ! $parts ) {
            return;
        }
        $this->render_notice( $count > 0 ? 'success' : 'warning', implode( ' ', $parts ) );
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
     * The post type of the list the bulk action runs on.
     *
     * @since 1.0.0
     *
     * @return string The post type name; empty when no list is shown.
     */
    private function listed_post_type(): string {
        global $typenow;

        return (string) $typenow;
    }

    /**
     * Render the post-redirect "Optimize SEO" notice, if one is pending.
     *
     * Reads and clears the per-user transient set by {@see self::handle_optimize()}.
     * Shows the queued and skipped counts or the error returned by the cloud / service.
     * Connection, credit and plan errors open the matching dialog instead.
     * The counts name the items by the listed post type's labels.
     *
     * @since 1.0.0
     *
     * @param string $post_type Listed post type.
     *
     * @return void
     */
    private function show_optimize_notice( string $post_type ): void {
        $user_id = get_current_user_id();
        $notice  = get_transient( self::OPTIMIZE_NOTICE_PREFIX . $user_id );
        if ( ! is_array( $notice ) ) {
            return;
        }
        delete_transient( self::OPTIMIZE_NOTICE_PREFIX . $user_id );

        if ( 'cloud' === ( $notice['type'] ?? '' ) && is_array( $notice['error'] ?? null ) ) {
            $this->show_cloud_error( $notice['error'] );
            return;
        }
        if ( 'error' === ( $notice['type'] ?? '' ) ) {
            $this->render_notice( 'error', (string) ( $notice['message'] ?? '' ) );
            return;
        }

        $count = (int) ( $notice['count'] ?? 0 );
        if ( $count <= 0 ) {
            return;
        }
        $message = sprintf(
            /* translators: 1: number of items queued, 2: post type label for that number, such as Posts or Article. */
            _n( '%1$d %2$s queued for SEO optimization.', '%1$d %2$s queued for SEO optimization.', $count, 'statute-seo' ),
            $count,
            PostTypeLabels::for_count( $post_type, $count )
        );
        $skipped = (int) ( $notice['skipped'] ?? 0 );
        if ( $skipped > 0 ) {
            $message .= ' ' . sprintf(
                /* translators: 1: number of items skipped, 2: post type label for that number, such as Posts or Article. */
                _n( '%1$d %2$s skipped: nothing to optimize.', '%1$d %2$s skipped: nothing to optimize.', $skipped, 'statute-seo' ),
                $skipped,
                PostTypeLabels::for_count( $post_type, $skipped )
            );
        }
        $too_long = (int) ( $notice['too_long'] ?? 0 );
        if ( $too_long > 0 ) {
            $message .= ' ' . sprintf(
                /* translators: 1: number of items skipped for length, 2: post type label for that number, such as Posts or Article. */
                _n( '%1$d %2$s skipped: too long to optimize with AI.', '%1$d %2$s skipped: too long to optimize with AI.', $too_long, 'statute-seo' ),
                $too_long,
                PostTypeLabels::for_count( $post_type, $too_long )
            );
        }
        $in_progress = (int) ( $notice['in_progress'] ?? 0 );
        if ( $in_progress > 0 ) {
            $message .= ' ' . sprintf(
                /* translators: 1: number of items skipped because an AI optimization is still running for them, 2: post type label for that number, such as Posts or Article. */
                _n( '%1$d %2$s skipped: an AI optimization is already running for it.', '%1$d %2$s skipped: an AI optimization is already running for them.', $in_progress, 'statute-seo' ),
                $in_progress,
                PostTypeLabels::for_count( $post_type, $in_progress )
            );
        }
        $not_audited = (int) ( $notice['not_audited'] ?? 0 );
        if ( $not_audited > 0 ) {
            $message .= ' ' . sprintf(
                /* translators: 1: number of items skipped because they have no SEO audit yet, 2: post type label for that number, such as Posts or Article. */
                _n( '%1$d %2$s skipped: it has no SEO audit yet. An audit is now running in the background; optimize it again in a few minutes.', '%1$d %2$s skipped: they have no SEO audit yet. An audit is now running for them in the background; optimize them again in a few minutes.', $not_audited, 'statute-seo' ),
                $not_audited,
                PostTypeLabels::for_count( $post_type, $not_audited )
            );
        }
        $this->render_notice( 'success', $message );
    }

    /**
     * Hand a connection, credit or plan error to the drawer, which opens the matching dialog.
     *
     * The drawer script prints in the footer, after the admin notices, so the
     * error is added in front of it. Its plan names come from the cloud, so
     * angle brackets and ampersands are hex-escaped to keep the JSON inert
     * inside the script tag. Without the drawer the error's message is shown
     * as a plain notice.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $error Mapped cloud error from CloudErrorMapper::map(), without the status.
     *
     * @return void
     */
    private function show_cloud_error( array $error ): void {
        if ( wp_script_is( self::DRAWER_HANDLE, 'enqueued' ) && ! wp_script_is( self::DRAWER_HANDLE, 'done' ) ) {
            wp_add_inline_script(
                self::DRAWER_HANDLE,
                'window.statuteSeoDrawer.bulkOptimizeError = ' . wp_json_encode( $error, JSON_HEX_TAG | JSON_HEX_AMP ) . ';',
                'before'
            );
            return;
        }
        $this->render_notice( 'error', (string) ( $error['message'] ?? '' ) );
    }
}
