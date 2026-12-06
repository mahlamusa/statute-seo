<?php
namespace StatuteSeo\Frontend;

use StatuteSeo\Database;
use StatuteSeo\Settings;
use StatuteSeo\Utils\QueryCache;

defined( 'ABSPATH' ) || exit;

/**
 * 404 Monitor module: captures, logs, and redirects 404 errors.
 *
 * @since 1.0.0
 */
class Monitor404 {

    /**
     * Cache key of the redirect map, in the transients and the object cache.
     *
     * @since 1.0.0
     *
     * @var string
     */
    const REDIRECTS_CACHE_KEY = 'statute_seo_404_redirects';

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
     * redirected entry is counted here, and its last-seen time is stamped
     * with the site time, like every other write to the table.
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
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The URI passes through a %s placeholder. Custom table write; the cached reads of the table are invalidated below.
        $wpdb->query(
            $wpdb->prepare( "UPDATE %i SET hits = hits + 1, updated_at = %s WHERE uri = %s AND status = 'redirected'", $table, current_time( 'mysql' ), $uri )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        QueryCache::invalidate( QueryCache::LOGS_404 );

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
     * ignored or redirected entry stays that way. Both times are written with
     * the site time, so last seen never falls before first seen when the
     * database clock is in another time zone. The lookups here feed the
     * write, so they read the database directly; every write invalidates the
     * cached reads of the table.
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
        $now       = current_time( 'mysql' );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- User values pass through %s/%d placeholders. Custom table; the lookup feeds the write, which invalidates the cached reads of the table.
        $existing = $wpdb->get_row(
            $wpdb->prepare( 'SELECT id, hits FROM %i WHERE uri = %s', $table, $uri ),
            ARRAY_A
        );

        if ( $existing ) {
            $wpdb->query(
                $wpdb->prepare(
                    'UPDATE %i SET hits = hits + 1, updated_at = %s WHERE id = %d',
                    $table,
                    $now,
                    (int) $existing['id']
                )
            );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            QueryCache::invalidate( QueryCache::LOGS_404 );
            return;
        }
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

        $data = array(
            'uri'        => $uri,
            'hits'       => 1,
            'created_at' => $now,
            'updated_at' => $now,
        );

        if ( 'advanced' === $mode ) {
            $data['referer']    = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : null;
            $data['user_agent'] = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : null;
        }

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- insert() uses WP's prepared-statement helper; the SELECT/DELETE below have no user input. Custom table write; the cached reads of the table are invalidated below.
        $wpdb->insert( $table, $data );

        // Enforce log limit: delete oldest entries when exceeded.
        if ( $log_limit > 0 ) {
            $count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
            if ( $count > $log_limit ) {
                $excess = $count - $log_limit;
                $wpdb->query(
                    $wpdb->prepare(
                        "DELETE FROM %i WHERE status = 'active' ORDER BY created_at ASC LIMIT %d",
                        $table,
                        $excess
                    )
                );
            }
        }
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

        QueryCache::invalidate( QueryCache::LOGS_404 );
    }

    /**
     * Get redirect configuration for a URI.
     *
     * The redirect map is kept in the object cache and, for sites without a
     * persistent object cache, in a transient. It only changes when an entry
     * is redirected, ignored or deleted, so hit counts do not clear it; see
     * clear_redirect_cache().
     *
     * @since 1.0.0
     *
     * @param string $uri Request URI.
     *
     * @return array|null Redirect data or null.
     */
    private function get_redirect_for_uri( string $uri ): ?array {
        $redirects = wp_cache_get( self::REDIRECTS_CACHE_KEY, QueryCache::GROUP );

        if ( false === $redirects ) {
            $redirects = get_transient( self::REDIRECTS_CACHE_KEY );

            if ( false === $redirects ) {
                global $wpdb;
                $table = Database::get_404_logs_table();

                // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- Results cached in the object cache and a transient (see below).
                $rows = $wpdb->get_results(
                    $wpdb->prepare( "SELECT uri, redirect_to, redirect_type FROM %i WHERE status = 'redirected' AND redirect_to IS NOT NULL AND redirect_to != ''", $table ),
                    ARRAY_A
                );
                // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery

                $redirects = array();
                foreach ( $rows as $row ) {
                    $redirects[ $row['uri'] ] = $row;
                }

                set_transient( self::REDIRECTS_CACHE_KEY, $redirects, HOUR_IN_SECONDS );
            }

            wp_cache_set( self::REDIRECTS_CACHE_KEY, $redirects, QueryCache::GROUP, QueryCache::TTL );
        }

        return $redirects[ $uri ] ?? null;
    }

    /**
     * Clear the cached redirect map.
     *
     * Called whenever an entry is redirected, ignored or deleted.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public static function clear_redirect_cache(): void {
        wp_cache_delete( self::REDIRECTS_CACHE_KEY, QueryCache::GROUP );
        delete_transient( self::REDIRECTS_CACHE_KEY );
    }
}
