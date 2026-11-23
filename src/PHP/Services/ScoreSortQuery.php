<?php
/**
 * Sorting a post list query by the stored SEO score.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

defined( 'ABSPATH' ) || exit;

/**
 * Builds the query arguments that sort a post list by the stored SEO score.
 *
 * The sort is by the stored score, as a number, and keeps the posts without
 * a score, so the list total does not change when the user sorts: they come
 * last when sorting high to low and first when sorting low to high, as MySQL
 * sorts empty values. The core posts list and the Licensio Knowledge Base
 * Articles app both sort with it, so both lists keep the same posts.
 *
 * The sort reads the score through a NOT EXISTS meta clause, whose join
 * holds only the score row (or none), paired by OR with an EXISTS clause so
 * no post is filtered out. Sorting by the EXISTS clause instead would read
 * an unrelated meta value for posts without a score. The pair is always
 * nested in the meta query, so a filter clause appended to the meta query
 * later is still required rather than joined to the pair by OR.
 *
 * @since 1.0.0
 */
final class ScoreSortQuery {

    /**
     * Post meta key of the stored SEO score.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const META_KEY = '_statute_seo_score';

    /**
     * Name of the meta clause the list is sorted by.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const CLAUSE = 'statute_seo_score';

    /**
     * Sort query arguments by the stored score, keeping any meta query already set.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $args  WP_Query arguments.
     * @param string               $order Sort direction: 'ASC' or 'DESC'.
     *
     * @return array<string, mixed> The arguments sorted by score, then by ID.
     */
    public static function apply( array $args, string $order ): array {
        $order = 'ASC' === strtoupper( $order ) ? 'ASC' : 'DESC';
        $score = array(
            'relation'   => 'OR',
            self::CLAUSE => array(
                'key'     => self::META_KEY,
                'compare' => 'NOT EXISTS',
                'type'    => 'NUMERIC',
            ),
            array(
                'key'     => self::META_KEY,
                'compare' => 'EXISTS',
            ),
        );

        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Sorting by the stored score; a meta filter already set is kept.
        $args['meta_query'] = empty( $args['meta_query'] ) ? array( $score ) : array(
            'relation' => 'AND',
            $args['meta_query'],
            $score,
        );
        $args['orderby']    = array(
            self::CLAUSE => $order,
            'ID'         => $order,
        );

        return $args;
    }
}
