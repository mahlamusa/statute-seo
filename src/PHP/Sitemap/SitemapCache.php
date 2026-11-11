<?php
namespace StatuteSeo\Sitemap;

use StatuteSeo\Settings;

/**
 * Transient-based cache for generated sitemap XML.
 *
 * @since 1.0.0
 */
class SitemapCache {

    /**
     * Transient key prefix.
     *
     * @var string
     */
    const PREFIX = 'statute_seo_sitemap_';

    /**
     * Default TTL in seconds (12 hours).
     *
     * @var int
     */
    const DEFAULT_TTL = 43200;

    /**
     * Post and term meta key that excludes a single object from the sitemap.
     *
     * @var string
     */
    const EXCLUDE_META_KEY = '_statute_seo_exclude_sitemap';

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

    /**
     * Meta query clause that leaves out posts flagged as excluded from the sitemap.
     *
     * The flag is stored as a boolean, so a set flag is the string 1 and a
     * cleared flag is an empty string or no row at all.
     *
     * @since 1.0.0
     *
     * @return array<int|string, mixed> Meta query group for WP_Query.
     */
    public static function get_exclude_flag_meta_query(): array {
        return array(
            'relation' => 'OR',
            array(
                'key'     => self::EXCLUDE_META_KEY,
                'compare' => 'NOT EXISTS',
            ),
            array(
                'key'     => self::EXCLUDE_META_KEY,
                'value'   => '1',
                'compare' => '!=',
            ),
        );
    }

    /**
     * Whether a term is flagged as excluded from the sitemap.
     *
     * @since 1.0.0
     *
     * @param int $term_id Term ID.
     *
     * @return bool True when the term carries the exclude flag.
     */
    public static function is_term_flagged_excluded( int $term_id ): bool {
        return '1' === (string) get_term_meta( $term_id, self::EXCLUDE_META_KEY, true );
    }
}
