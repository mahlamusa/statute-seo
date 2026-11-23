<?php
/**
 * Tests for ArticleSeoFilter.
 *
 * @package StatuteSeo\Tests\Integrations\LicensioKb
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Integrations\LicensioKb;

use Brain\Monkey\Filters;
use Mockery;
use StatuteSeo\Integrations\LicensioKb\ArticleColumns;
use StatuteSeo\Integrations\LicensioKb\ArticleScoreSort;
use StatuteSeo\Integrations\LicensioKb\ArticleSeoFilter;
use StatuteSeo\Services\SeoFilterQuery;
use WP_REST_Request;

/**
 * The SEO filter offers the core posts list's filter keys in the KB Articles
 * app and narrows the list with the same meta query clauses.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Integrations\LicensioKb\ArticleSeoFilter
 */
class ArticleSeoFilterTest extends LicensioKbTestCase {

    /**
     * The list query filter is hooked.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_registers_hook(): void {
        $filter = new ArticleSeoFilter();
        Filters\expectAdded( 'licensio_kb_articles_query_args' )->once()->with( array( $filter, 'narrow' ), 10, 2 );

        $filter->register_hooks();
    }

    /**
     * The filter is declared on the Articles screen with the seo_filter query arg and one option per key, in order.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_declares_the_filter(): void {
        $declared = null;
        $registry = Mockery::mock( 'Licensio_KB_Extensions' );
        $registry->shouldReceive( 'add_filter' )->once()->with(
            'articles',
            ArticleSeoFilter::KEY,
            Mockery::on(
                static function ( $args ) use ( &$declared ): bool {
                    $declared = $args;
                    return true;
                }
            )
        );

        ( new ArticleSeoFilter() )->register( $registry );

        $this->assertSame( 'SEO', $declared['label'] );
        $this->assertSame( SeoFilterQuery::QUERY_ARG, $declared['query_arg'] );
        $this->assertSame( SeoFilterQuery::KEYS, array_keys( $declared['options'] ) );
        $this->assertSame( 'Low SEO score (under 40)', $declared['options']['low_score'] );
    }

    /**
     * Each option narrows the list with its SeoFilterQuery clause.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_narrows_by_each_key(): void {
        $filter = new ArticleSeoFilter();

        foreach ( SeoFilterQuery::KEYS as $key ) {
            $args = $filter->narrow( array( 'post_type' => 'licensio_article' ), array( ArticleSeoFilter::KEY => $key ) );

            $this->assertSame( array( SeoFilterQuery::clause( $key ) ), $args['meta_query'], $key );
            $this->assertSame( 'licensio_article', $args['post_type'], $key );
        }
    }

    /**
     * Without the SEO filter, or with an unknown value or other filters only, the arguments are unchanged.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_leaves_args_alone_without_a_valid_value(): void {
        $filter = new ArticleSeoFilter();
        $args   = array( 'post_type' => 'licensio_article' );

        $this->assertSame( $args, $filter->narrow( $args, array() ) );
        $this->assertSame( $args, $filter->narrow( $args, array( 'example/flag' => 'flagged' ) ) );
        $this->assertSame( $args, $filter->narrow( $args, array( ArticleSeoFilter::KEY => 'unknown' ) ) );
        $this->assertSame( $args, $filter->narrow( $args, 'not-an-array' ) );
        $this->assertSame( 'not-an-array', $filter->narrow( 'not-an-array', array( ArticleSeoFilter::KEY => 'low_score' ) ) );
    }

    /**
     * An existing meta query, such as the OR group of the score sort, is kept beside the clause under AND.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_keeps_an_existing_meta_query_under_and(): void {
        $existing = array(
            'relation'          => 'OR',
            'statute_seo_score' => array(
                'key'     => '_statute_seo_score',
                'compare' => 'NOT EXISTS',
            ),
            array(
                'key'     => '_statute_seo_score',
                'compare' => 'EXISTS',
            ),
        );

        $args = ( new ArticleSeoFilter() )->narrow( array( 'meta_query' => $existing ), array( ArticleSeoFilter::KEY => 'missing_meta' ) );

        $this->assertSame(
            array(
                'relation' => 'AND',
                $existing,
                SeoFilterQuery::clause( 'missing_meta' ),
            ),
            $args['meta_query']
        );
    }

    /**
     * The IDs query of "select all matching" is narrowed the same way.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_narrows_the_ids_query(): void {
        $args = ( new ArticleSeoFilter() )->narrow( array( 'fields' => 'ids' ), array( ArticleSeoFilter::KEY => 'not_optimised' ) );

        $this->assertSame( array( SeoFilterQuery::clause( 'not_optimised' ) ), $args['meta_query'] );
        $this->assertSame( 'ids', $args['fields'] );
    }

    /**
     * With the score sort on, the filter clause and the sort clause are both required, whichever filter runs first.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_combines_with_the_score_sort_in_either_order(): void {
        $request = new WP_REST_Request();
        $request->set_param( 'orderby', ArticleColumns::SCORE );
        $request->set_param( 'order', 'asc' );

        $filters = array( ArticleSeoFilter::KEY => 'missing_meta' );
        $filter  = new ArticleSeoFilter();
        $sort    = new ArticleScoreSort();
        $clause  = SeoFilterQuery::clause( 'missing_meta' );

        $filter_first = $sort->sort( $filter->narrow( array(), $filters ), $filters, $request );
        // Alone, the sort nests its score group as the only meta query entry.
        $score = $sort->sort( array(), $filters, $request )['meta_query'][0];

        $this->assertSame(
            array(
                'relation' => 'AND',
                array( $clause ),
                $score,
            ),
            $filter_first['meta_query']
        );

        $sort_first = $filter->narrow( $sort->sort( array(), $filters, $request ), $filters );

        $this->assertSame(
            array(
                'relation' => 'AND',
                array( $score ),
                $clause,
            ),
            $sort_first['meta_query']
        );
        $this->assertSame( $filter_first['orderby'], $sort_first['orderby'] );
    }
}
