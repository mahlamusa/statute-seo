<?php
namespace SeoMaestro\Sitemap;

use SeoMaestro\Settings;

/**
 * Transient-based cache for generated sitemap XML.
 */
class SitemapCache {

    /**
     * Transient key prefix.
     *
     * @var string
     */
    const PREFIX = 'seo_maestro_sitemap_';

    /**
     * Default TTL in seconds (12 hours).
     *
     * @var int
     */
    const DEFAULT_TTL = 43200;

    /**
     * Register cache invalidation hooks.
     */
    public function register_hooks(): void {
        add_action( 'save_post', array( $this, 'invalidate_all' ) );
        add_action( 'delete_post', array( $this, 'invalidate_all' ) );
        add_action( 'transition_post_status', array( $this, 'invalidate_all' ) );
    }

    /**
     * Get cached sitemap XML.
     *
     * @param string $key Cache key identifier (e.g. 'index', 'post-1').
     * @return string|false Cached XML or false if not found.
     */
    public function get( string $key ) {
        return get_transient( self::PREFIX . $key );
    }

    /**
     * Store sitemap XML in cache.
     *
     * @param string $key Cache key identifier.
     * @param string $xml XML content to cache.
     * @param int    $ttl Time to live in seconds.
     */
    public function set( string $key, string $xml, int $ttl = self::DEFAULT_TTL ): void {
        set_transient( self::PREFIX . $key, $xml, $ttl );
    }

    /**
     * Whether invalidation has already run in this request.
     *
     * @var bool
     */
    private static $invalidated = false;

    /**
     * Invalidate all sitemap transients. Runs once per request.
     */
    public function invalidate_all(): void {
        if ( self::$invalidated ) {
            return;
        }
        self::$invalidated = true;

        global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $transients = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s",
                $wpdb->esc_like( '_transient_' . self::PREFIX ) . '%'
            )
        );

        foreach ( $transients as $transient ) {
            $key = str_replace( '_transient_', '', $transient );
            delete_transient( $key );
        }
    }

    /**
     * Parse comma-separated post IDs from sitemap exclude_posts setting.
     *
     * @return array<int>
     */
    public static function get_excluded_post_ids(): array {
        $exclude = Settings::get( 'sitemap', 'exclude_posts', '' );
        if ( ! is_string( $exclude ) || '' === $exclude ) {
            return array();
        }
        return array_filter( array_map( 'absint', explode( ',', $exclude ) ) );
    }

    /**
     * Parse comma-separated term IDs from sitemap exclude_terms setting.
     *
     * @return array<int>
     */
    public static function get_excluded_term_ids(): array {
        $exclude = Settings::get( 'sitemap', 'exclude_terms', '' );
        if ( ! is_string( $exclude ) || '' === $exclude ) {
            return array();
        }
        return array_filter( array_map( 'absint', explode( ',', $exclude ) ) );
    }
}
