<?php
/**
 * SEO filter of the Licensio Knowledge Base Articles app.
 *
 * @package StatuteSeo\Integrations\LicensioKb
 * @since   1.0.0
 */

namespace StatuteSeo\Integrations\LicensioKb;

use StatuteSeo\Services\SeoFilterQuery;

defined( 'ABSPATH' ) || exit;

/**
 * Declares the SEO filter dropdown of the KB Articles app and narrows its list.
 *
 * The options are the `seo_filter` keys of the core posts list, and each one
 * narrows the list with the same {@see SeoFilterQuery} clause, so both lists
 * show the same articles. The filter's query arg is `seo_filter`, so KB maps
 * a Dashboard fix link to the core list into the app with the filter set.
 *
 * @since 1.0.0
 */
final class ArticleSeoFilter {

    /**
     * Filter key on the KB registry.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const KEY = 'statute-seo/seo';

    /**
     * Query arg of the core posts list that KB maps into the app's filter.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const QUERY_ARG = 'seo_filter';

    /**
     * Register hooks.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_filter( 'licensio_kb_articles_query_args', array( $this, 'narrow' ), 10, 2 );
    }

    /**
     * Declare the SEO filter on the Articles screen.
     *
     * @since 1.0.0
     *
     * @param object $registry The Licensio_KB_Extensions registry.
     *
     * @return void
     */
    public function register( $registry ): void {
        $registry->add_filter(
            'articles',
            self::KEY,
            array(
                'label'     => __( 'SEO', 'statute-seo' ),
                'query_arg' => self::QUERY_ARG,
                'options'   => $this->options(),
            )
        );
    }

    /**
     * Narrow the list query to the articles with the chosen SEO problem.
     *
     * Runs for the page and for "select all matching", so both hold the
     * same articles. Another meta query, such as the sort by SEO score, is
     * kept beside the clause under AND, whatever its own relation.
     *
     * @since 1.0.0
     *
     * @param mixed $args        The WP_Query arguments.
     * @param mixed $ext_filters The chosen extension filter options, keyed by filter key.
     *
     * @return mixed The arguments, narrowed when the SEO filter is set.
     */
    public function narrow( $args, $ext_filters ) {
        $key = is_array( $ext_filters ) && isset( $ext_filters[ self::KEY ] ) ? (string) $ext_filters[ self::KEY ] : '';

        if ( ! is_array( $args ) || ! SeoFilterQuery::is_valid( $key ) ) {
            return $args;
        }

        $clause = SeoFilterQuery::clause( $key );

        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- The SEO filter is a meta filter by definition.
        $args['meta_query'] = empty( $args['meta_query'] ) ? array( $clause ) : array(
            'relation' => 'AND',
            $args['meta_query'],
            $clause,
        );

        return $args;
    }

    /**
     * The dropdown options, one per SEO filter key, in display order.
     *
     * @since 1.0.0
     *
     * @return array<string, string> Option label by filter key.
     */
    private function options(): array {
        return array(
            'missing_focus_keyword' => __( 'Missing focus keyword', 'statute-seo' ),
            'missing_meta'          => __( 'Missing meta description', 'statute-seo' ),
            /* translators: %d: score under which a post counts as low scoring. */
            'low_score'             => sprintf( __( 'Low SEO score (under %d)', 'statute-seo' ), SeoFilterQuery::LOW_SCORE ),
            'not_optimised'         => __( 'No SEO title', 'statute-seo' ),
        );
    }
}
