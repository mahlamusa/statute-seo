<?php
/**
 * Sorting the Licensio Knowledge Base Articles app by SEO score.
 *
 * @package StatuteSeo\Integrations\LicensioKb
 * @since   1.0.0
 */

namespace StatuteSeo\Integrations\LicensioKb;

use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * Sorts the KB Articles list by the SEO Score column.
 *
 * KB leaves the sort by an extension column to the plugin that declared it,
 * on its list query filter. The sort is by the stored score, as a number,
 * and keeps the articles without a score, so the list total does not change
 * when the user sorts: they come last when sorting high to low and first
 * when sorting low to high, as MySQL sorts empty values. The query for
 * every matching ID ("select all matching") is not sorted, so it is left
 * alone.
 *
 * The sort reads the score through a NOT EXISTS meta clause, whose join
 * holds only the score row (or none), paired by OR with an EXISTS clause so
 * no article is filtered out. Sorting by the EXISTS clause instead would
 * read an unrelated meta value for articles without a score.
 *
 * @since 1.0.0
 */
final class ArticleScoreSort {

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
     * Register hooks.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_filter( 'licensio_kb_articles_query_args', array( $this, 'sort' ), 10, 3 );
    }

    /**
     * Sort the list query by SEO score when the app asks for it.
     *
     * @since 1.0.0
     *
     * @param mixed           $args        The WP_Query arguments.
     * @param mixed           $ext_filters The extension filter values; not used for sorting.
     * @param WP_REST_Request $request     The list request.
     *
     * @return mixed The arguments, sorted by score when asked.
     */
    public function sort( $args, $ext_filters, WP_REST_Request $request ) {
        unset( $ext_filters );

        if ( ! is_array( $args ) || ArticleColumns::SCORE !== $request->get_param( 'orderby' ) || ( isset( $args['fields'] ) && 'ids' === $args['fields'] ) ) {
            return $args;
        }

        $order = 'asc' === $request->get_param( 'order' ) ? 'ASC' : 'DESC';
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

        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Sorting by the stored score; another extension's meta filter is kept.
        $args['meta_query'] = empty( $args['meta_query'] ) ? $score : array(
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
