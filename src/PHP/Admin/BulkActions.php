<?php
namespace StatuteSeo\Admin;

use StatuteSeo\Settings;

/**
 * Registers "Optimize SEO" and "Run SEO Audit" bulk actions on post list tables
 * for all post types configured in Settings optimization.post_types.
 */
class BulkActions {

    const ACTION_OPTIMIZE = 'statute_seo_bulk_optimize';
    const ACTION_AUDIT    = 'statute_seo_bulk_audit';

    /**
     * Get post types that have SEO optimization enabled.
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
     * Add bulk action options to the dropdown.
     *
     * @param array<string, string> $actions Existing bulk actions.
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
     * @param string $redirect_to Redirect URL after processing.
     * @param string $action      The bulk action being processed.
     * @param int[]  $post_ids    Selected post IDs.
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
     * Queue selected posts for SEO optimization via Action Scheduler.
     *
     * @param string $redirect_to Redirect URL.
     * @param int[]  $post_ids    Selected post IDs.
     * @return string Modified redirect URL with count param.
     */
    private function handle_optimize( string $redirect_to, array $post_ids ): string {
        $count = 0;
        foreach ( $post_ids as $post_id ) {
            $post_id = absint( $post_id );
            if ( ! $post_id ) {
                continue;
            }
            if ( function_exists( 'as_enqueue_async_action' ) ) {
                as_enqueue_async_action( 'statute_seo_optimize_post', array( $post_id ) );
            } else {
                wp_schedule_single_event( time() + $count, 'statute_seo_optimize_post', array( $post_id ) );
            }
            ++$count;
        }
        return add_query_arg( 'statute_seo_optimized', $count, $redirect_to );
    }

    /**
     * Queue selected posts for SEO audit via Action Scheduler.
     *
     * @param string $redirect_to Redirect URL.
     * @param int[]  $post_ids    Selected post IDs.
     * @return string Modified redirect URL with count param.
     */
    private function handle_audit( string $redirect_to, array $post_ids ): string {
        $count = 0;
        foreach ( $post_ids as $post_id ) {
            $post_id = absint( $post_id );
            if ( ! $post_id ) {
                continue;
            }
            if ( function_exists( 'as_enqueue_async_action' ) ) {
                as_enqueue_async_action( 'statute_seo_run_audit_post', array( $post_id ) );
            } else {
                wp_schedule_single_event( time() + $count, 'statute_seo_run_audit_post', array( $post_id ) );
            }
            ++$count;
        }
        return add_query_arg( 'statute_seo_audited', $count, $redirect_to );
    }

    /**
     * Display admin notice after bulk action processing.
     */
    public function show_admin_notice(): void {
        if ( isset( $_GET['statute_seo_optimized'] ) ) {
            $count = absint( $_GET['statute_seo_optimized'] );
            if ( $count > 0 ) {
                printf(
                    '<div class="notice notice-success is-dismissible"><p>%s</p></div>',
                    esc_html(
                        sprintf(
                            /* translators: %d: number of posts queued */
                            _n(
                                '%d post queued for SEO optimization.',
                                '%d posts queued for SEO optimization.',
                                $count,
                                'statute-seo'
                            ),
                            $count
                        )
                    )
                );
            }
        }

        if ( isset( $_GET['statute_seo_audited'] ) ) {
            $count = absint( $_GET['statute_seo_audited'] );
            if ( $count > 0 ) {
                printf(
                    '<div class="notice notice-success is-dismissible"><p>%s</p></div>',
                    esc_html(
                        sprintf(
                            /* translators: %d: number of posts queued */
                            _n(
                                '%d post queued for SEO audit.',
                                '%d posts queued for SEO audit.',
                                $count,
                                'statute-seo'
                            ),
                            $count
                        )
                    )
                );
            }
        }
    }
}
