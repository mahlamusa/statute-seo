<?php
/**
 * Sorting the Licensio Knowledge Base Articles app by SEO score.
 *
 * @package StatuteSeo\Integrations\LicensioKb
 * @since   1.0.0
 */

namespace StatuteSeo\Integrations\LicensioKb;

use StatuteSeo\Services\ScoreSortQuery;
use WP_REST_Request;

defined( 'ABSPATH' ) || exit;

/**
 * Sorts the KB Articles list by the SEO Score column.
 *
 * KB leaves the sort by an extension column to the plugin that declared it,
 * on its list query filter. The sort is the one the core posts list uses
 * ({@see ScoreSortQuery}), so it keeps the articles without a score. The
 * query for every matching ID ("select all matching") is not sorted, so it
 * is left alone.
 *
 * @since 1.0.0
 */
final class ArticleScoreSort {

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

        return ScoreSortQuery::apply( $args, 'asc' === $request->get_param( 'order' ) ? 'ASC' : 'DESC' );
    }
}
