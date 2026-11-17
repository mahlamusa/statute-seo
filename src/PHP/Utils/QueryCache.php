<?php
/**
 * Object cache helper for direct database reads.
 *
 * @package StatuteSeo\Utils
 * @since   1.0.0
 */

namespace StatuteSeo\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * Cache group, keys and invalidation for the plugin's direct database reads.
 *
 * A cached read salts its key with the "last changed" time of every table it
 * reads, the same way WordPress core caches its own queries. A write to a
 * table only has to bump that table's time and every cached read of the
 * table misses on its next call, whatever its arguments were.
 *
 * WordPress itself bumps the posts time whenever a post or its meta is
 * saved or deleted through the WordPress API, so code that writes posts or
 * post meta with direct queries has to invalidate the posts table here.
 *
 * Callers call wp_cache_get() and wp_cache_set() themselves, next to their
 * query, so the database sniffs see the query is cached.
 *
 * @since 1.0.0
 */
final class QueryCache {

    /**
     * Object cache group the cached query results are stored in.
     *
     * @since 1.0.0
     *
     * @var string
     */
    const GROUP = 'statute_seo_queries';

    /**
     * How long a cached result is kept, in seconds.
     *
     * Invalidation keeps results fresh; the expiry only bounds what the
     * key cannot see, such as a changed permalink structure.
     *
     * @since 1.0.0
     *
     * @var int
     */
    const TTL = HOUR_IN_SECONDS;

    /**
     * Last-changed group of the posts and post meta tables, kept by WordPress core.
     *
     * @since 1.0.0
     *
     * @var string
     */
    const POSTS = 'posts';

    /**
     * Last-changed group of the 404 logs table.
     *
     * @since 1.0.0
     *
     * @var string
     */
    const LOGS_404 = 'statute_seo_404_logs';

    /**
     * Build the cache key for a read.
     *
     * @since 1.0.0
     *
     * @param string   $name   Name of the read, unique within the plugin.
     * @param string[] $tables Last-changed groups of the tables the read uses, such as self::POSTS.
     * @param array    $args   Arguments that change the result, such as post types or filters.
     *
     * @return string Cache key that changes when any of the tables changes.
     */
    public static function key( string $name, array $tables, array $args ): string {
        $stamps = array_map( 'wp_cache_get_last_changed', $tables );

        return $name . ':' . md5( (string) wp_json_encode( $args ) ) . ':' . implode( ':', $stamps );
    }

    /**
     * Invalidate every cached read of a table.
     *
     * @since 1.0.0
     *
     * @param string $table Last-changed group of the table that was written, such as self::LOGS_404.
     *
     * @return void
     */
    public static function invalidate( string $table ): void {
        wp_cache_set_last_changed( $table );
    }
}
