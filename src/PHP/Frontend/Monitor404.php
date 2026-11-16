<?php
namespace StatuteSeo\Frontend;

use StatuteSeo\Database;
use StatuteSeo\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * 404 Monitor module: captures, logs, and redirects 404 errors.
 *
 * @since 1.0.0
 */
class Monitor404 {

    /**
     * Cached settings for the current request.
     *
     * @var array|null
     */
    private static $settings = null;

    /**
     * Register hooks for 404 monitoring and redirect execution.
     *
     * The 404 is logged on template_redirect after redirects have run: the
     * Redirections rules and this module redirects run at priority 1 and the
     * WordPress canonical redirect at priority 10, and each of them exits.
     * Only a request that none of them handled reaches the logger, so a
     * redirected URL is never logged as a 404.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_action( 'template_redirect', array( $this, 'execute_redirects' ), 1 );
        add_action( 'template_redirect', array( $this, 'capture_404' ), 20 );
    }

    /**
     * Get cached 404 monitor settings for this request.
     *
     * @return array
     */
    private static function get_settings(): array {
        if ( null === self::$settings ) {
            self::$settings = Settings::get_group( '404_monitor' );
        }
        return self::$settings;
    }

    /**
     * Capture 404 errors and log them.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function capture_404(): void {
        if ( ! is_404() ) {
            return;
        }

        $uri = $this->get_request_uri();
        if ( '' === $uri || '/' === $uri ) {
            return;
        }

        if ( $this->is_excluded( $uri ) ) {
            return;
        }

        $this->log_hit( $uri );
    }

    /**
     * Execute redirects for URIs that have been configured to redirect.
     *
     * The redirect exits before the 404 logger runs, so the hit on the
     * redirected entry is counted here.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function execute_redirects(): void {
        if ( is_admin() ) {
            return;
        }

        $uri = $this->get_request_uri();
        if ( '' === $uri ) {
            return;
        }

        $redirect = $this->get_redirect_for_uri( $uri );
        if ( ! $redirect ) {
            return;
        }

        $status = ! empty( $redirect['redirect_type'] ) ? (int) $redirect['redirect_type'] : 301;
        if ( ! in_array( $status, array( 301, 302, 303, 307, 308 ), true ) ) {
            $status = 301;
        }

        global $wpdb;
        $table = Database::get_404_logs_table();
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is from Database::get_404_logs_table() (internal). The URI passes through a %s placeholder. Custom table.
        $wpdb->query(
            $wpdb->prepare( "UPDATE {$table} SET hits = hits + 1 WHERE uri = %s AND status = 'redirected'", $uri )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        wp_safe_redirect( $redirect['redirect_to'], $status, 'Statute SEO 404 Redirect' );
        exit;
    }

    /**
     * Get the current request URI (normalized).
     *
     * @since 1.0.0
     *
     * @return string The request path, with its query string unless query parameters are ignored.
     */
    private function get_request_uri(): string {
        if ( empty( $_SERVER['REQUEST_URI'] ) ) {
            return '';
        }

        $request_uri = esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) );
        $uri         = wp_parse_url( $request_uri, PHP_URL_PATH );
        $uri         = untrailingslashit( (string) $uri );

        $settings = self::get_settings();
        if ( ! empty( $settings['ignore_query_params'] ) ) {
            return $uri;
        }

        $query = wp_parse_url( $request_uri, PHP_URL_QUERY );
        if ( $query ) {
            $uri .= '?' . $query;
        }

        return $uri;
    }

    /**
     * Check if a URI matches any exclude patterns.
     *
     * @param string $uri Request URI.
     * @return bool
     */
    private function is_excluded( string $uri ): bool {
        $settings     = self::get_settings();
        $patterns_raw = $settings['exclude_patterns'] ?? "/wp-admin/\n/wp-includes/\n/favicon.ico";
        $patterns     = array_filter( array_map( 'trim', explode( "\n", $patterns_raw ) ) );

        $built_in = array( '/wp-admin/', '/wp-includes/', '/wp-content/', '/favicon.ico', '/robots.txt' );
        $patterns = array_merge( $built_in, $patterns );

        $uri_lower = strtolower( $uri );

        foreach ( $patterns as $pattern ) {
            $pattern = trim( $pattern );
            if ( '' === $pattern ) {
                continue;
            }
            if ( strpos( $uri_lower, strtolower( $pattern ) ) !== false ) {
                return true;
            }
        }

        $ext = strtolower( pathinfo( $uri, PATHINFO_EXTENSION ) );
        if ( in_array( $ext, array( 'php', 'css', 'js', 'png', 'jpg', 'jpeg', 'gif', 'svg', 'ico', 'woff', 'woff2', 'ttf', 'eot' ), true ) ) {
            return true;
        }

        return false;
    }

    /**
     * Log a 404 hit. Upserts the URI row (increments hit count if exists).
     *
     * A repeat hit only adds to the count: an entry keeps its status, so an
     * ignored or redirected entry stays that way.
     *
     * @since 1.0.0
     *
     * @param string $uri Request URI.
     *
     * @return void
     */
    private function log_hit( string $uri ): void {
        global $wpdb;

        $settings  = self::get_settings();
        $table     = Database::get_404_logs_table();
        $mode      = $settings['mode'] ?? 'simple';
        $log_limit = (int) ( $settings['log_limit'] ?? 1000 );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is from Database::get_404_logs_table() (internal). User values pass through %s/%d placeholders. Custom table.
        $existing = $wpdb->get_row(
            $wpdb->prepare( "SELECT id, hits FROM {$table} WHERE uri = %s", $uri ),
            ARRAY_A
        );

        if ( $existing ) {
            $wpdb->query(
                $wpdb->prepare(
                    "UPDATE {$table} SET hits = hits + 1 WHERE id = %d",
                    (int) $existing['id']
                )
            );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            return;
        }
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        $data = array(
            'uri'        => $uri,
            'hits'       => 1,
            'created_at' => current_time( 'mysql' ),
        );

        if ( 'advanced' === $mode ) {
            $data['referer']    = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : null;
            $data['user_agent'] = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : null;
        }

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is internal; insert() uses WP's prepared-statement helper; the SELECT/DELETE below have no user input. Custom table.
        $wpdb->insert( $table, $data );

        // Enforce log limit: delete oldest entries when exceeded.
        if ( $log_limit > 0 ) {
            $count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" );
            if ( $count > $log_limit ) {
                $excess = $count - $log_limit;
                $wpdb->query(
                    $wpdb->prepare(
                        "DELETE FROM {$table} WHERE status = 'active' ORDER BY created_at ASC LIMIT %d",
                        $excess
                    )
                );
            }
        }
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }

    /**
     * Get redirect configuration for a URI.
     *
     * @param string $uri Request URI.
     * @return array|null Redirect data or null.
     */
    private function get_redirect_for_uri( string $uri ): ?array {
        $redirects = get_transient( 'statute_seo_404_redirects' );

        if ( false === $redirects ) {
            global $wpdb;
            $table = Database::get_404_logs_table();

            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $table is internal; query has no user input. Results cached in a transient (see below).
            $rows = $wpdb->get_results(
                "SELECT uri, redirect_to, redirect_type FROM {$table} WHERE status = 'redirected' AND redirect_to IS NOT NULL AND redirect_to != ''",
                ARRAY_A
            );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

            $redirects = array();
            foreach ( $rows as $row ) {
                $redirects[ $row['uri'] ] = $row;
            }

            set_transient( 'statute_seo_404_redirects', $redirects, HOUR_IN_SECONDS );
        }

        return $redirects[ $uri ] ?? null;
    }

    /**
     * Clear the redirect cache. Called when redirect is added/modified/deleted.
     */
    public static function clear_redirect_cache(): void {
        delete_transient( 'statute_seo_404_redirects' );
    }
}
