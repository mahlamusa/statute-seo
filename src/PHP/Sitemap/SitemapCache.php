<?php
namespace StatuteSeo\Sitemap;

use StatuteSeo\Meta\RobotsDirectives;
use StatuteSeo\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Transient cache for generated sitemap XML.
 *
 * Every key is salted with a generation number kept in an option, and
 * invalidation bumps that number. Old entries are never read again and expire
 * on their own, so invalidation works with any cache backend, including a
 * persistent object cache where transients never reach wp_options.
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
     * Option holding the current cache generation.
     *
     * @var string
     */
    const GENERATION_OPTION = 'statute_seo_sitemap_gen';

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
     * Whether invalidation has already run in this request.
     *
     * @var bool
     */
    private static $invalidated = false;

    /**
     * Register cache invalidation hooks.
     *
     * Covers post, term and user changes, plus robots and exclude meta written
     * from anywhere (drawer, REST, bulk edits and importers). Plugin
     * activation and deactivation also invalidate, because an add-on can add
     * or remove provider sitemaps listed in the cached index. Changing the
     * permalink structure, category base or tag base invalidates too, because
     * every cached sitemap and post or term address depends on them.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        $actions = array(
            'save_post',
            'delete_post',
            'transition_post_status',
            'created_term',
            'edited_term',
            'delete_term',
            'profile_update',
            'deleted_user',
            'activated_plugin',
            'deactivated_plugin',
            'update_option_permalink_structure',
            'update_option_category_base',
            'update_option_tag_base',
        );
        foreach ( $actions as $action ) {
            add_action( $action, array( $this, 'invalidate_all' ) );
        }

        foreach ( array( 'post', 'term', 'user' ) as $type ) {
            foreach ( array( 'added', 'updated', 'deleted' ) as $verb ) {
                add_action( "{$verb}_{$type}_meta", array( $this, 'on_meta_change' ), 10, 3 );
            }
        }
    }

    /**
     * Get cached sitemap XML.
     *
     * @since 1.0.0
     *
     * @param string $key Cache key identifier (e.g. 'index', 'post-1').
     *
     * @return string|false Cached XML or false if not found.
     */
    public function get( string $key ) {
        return get_transient( $this->transient_name( $key ) );
    }

    /**
     * Store sitemap XML in cache.
     *
     * @since 1.0.0
     *
     * @param string $key Cache key identifier.
     * @param string $xml XML content to cache.
     * @param int    $ttl Time to live in seconds.
     *
     * @return void
     */
    public function set( string $key, string $xml, int $ttl = self::DEFAULT_TTL ): void {
        set_transient( $this->transient_name( $key ), $xml, $ttl );
    }

    /**
     * Invalidate all cached sitemaps by bumping the generation. Runs once per request.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function invalidate_all(): void {
        if ( self::$invalidated ) {
            return;
        }
        self::$invalidated = true;

        update_option( self::GENERATION_OPTION, self::generation() + 1, false );
    }

    /**
     * Invalidate when robots or exclude meta is added, updated or deleted.
     *
     * Hooked to the added, updated and deleted meta actions for posts, terms
     * and users. The deleted actions pass a list of meta IDs as the first
     * argument, which is not used.
     *
     * @since 1.0.0
     *
     * @param int|array<int, int> $meta_id   Meta ID, or list of meta IDs on delete.
     * @param int                 $object_id Post, term or user ID.
     * @param string              $meta_key  Meta key that changed.
     *
     * @return void
     */
    public function on_meta_change( $meta_id, $object_id, $meta_key ): void {
        unset( $meta_id, $object_id );
        if ( RobotsDirectives::META_KEY === $meta_key || self::EXCLUDE_META_KEY === $meta_key ) {
            $this->invalidate_all();
        }
    }

    /**
     * Current cache generation.
     *
     * @since 1.0.0
     *
     * @return int Generation number, 0 before the first invalidation.
     */
    private static function generation(): int {
        return (int) get_option( self::GENERATION_OPTION, 0 );
    }

    /**
     * Transient name for a cache key under the current generation.
     *
     * @since 1.0.0
     *
     * @param string $key Cache key identifier.
     *
     * @return string Transient name.
     */
    private function transient_name( string $key ): string {
        return self::PREFIX . self::generation() . '_' . $key;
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
