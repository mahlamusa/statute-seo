<?php
/**
 * Counts of posts per SEO filter.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

use WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Counts the published posts that match each SEO filter, per post type.
 *
 * Each count runs the {@see SeoFilterQuery} clause on the
 * {@see SeoFilterQuery::STATUS} status, the same query the filtered post
 * lists run, so a Dashboard count equals the length of the list its fix
 * link opens.
 *
 * @since 1.0.0
 */
final class SeoIssueCounts {

    /**
     * Matches for every filter key, by post type.
     *
     * @since 1.0.0
     *
     * @param array<int, string> $post_types Post type slugs.
     *
     * @return array<string, array<string, int>> Count by filter key, then by post type.
     */
    public static function by_type( array $post_types ): array {
        $counts = array();
        foreach ( SeoFilterQuery::KEYS as $key ) {
            $counts[ $key ] = array();
            foreach ( $post_types as $post_type ) {
                $counts[ $key ][ $post_type ] = self::count( $post_type, $key );
            }
        }

        return $counts;
    }

    /**
     * Number of published posts of the given types that match one filter key.
     *
     * @since 1.0.0
     *
     * @param array<int, string> $post_types Post type slugs.
     * @param string             $key        Filter key.
     *
     * @return int Matching posts over all the given types.
     */
    public static function total( array $post_types, string $key ): int {
        $total = 0;
        foreach ( $post_types as $post_type ) {
            $total += self::count( $post_type, $key );
        }

        return $total;
    }

    /**
     * Number of published posts of the given types.
     *
     * @since 1.0.0
     *
     * @param array<int, string> $post_types Post type slugs.
     *
     * @return int Published posts, or 0 without a post type.
     */
    public static function published( array $post_types ): int {
        return array() === $post_types ? 0 : self::found( array( 'post_type' => $post_types ) );
    }

    /**
     * Number of published posts of one type that match one filter key.
     *
     * @since 1.0.0
     *
     * @param string $post_type Post type slug.
     * @param string $key       Filter key.
     *
     * @return int Matching posts.
     */
    public static function count( string $post_type, string $key ): int {
        return self::found(
            array(
                'post_type'  => $post_type,
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- The SEO filters are meta filters by definition; the Dashboard caches the counts.
                'meta_query' => array( SeoFilterQuery::clause( $key ) ),
            )
        );
    }

    /**
     * Number of published posts a query matches.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $args Query arguments: the post type and any meta query.
     *
     * @return int Matching posts.
     */
    private static function found( array $args ): int {
        $query = new WP_Query(
            $args + array(
                'post_status'            => SeoFilterQuery::STATUS,
                'fields'                 => 'ids',
                'posts_per_page'         => 1,
                'update_post_meta_cache' => false,
                'update_post_term_cache' => false,
            )
        );

        return (int) $query->found_posts;
    }
}
