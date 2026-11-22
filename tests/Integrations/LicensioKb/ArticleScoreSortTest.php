<?php
/**
 * Tests for ArticleScoreSort.
 *
 * @package StatuteSeo\Tests\Integrations\LicensioKb
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Integrations\LicensioKb;

use Brain\Monkey\Filters;
use StatuteSeo\Integrations\LicensioKb\ArticleColumns;
use StatuteSeo\Integrations\LicensioKb\ArticleScoreSort;
use WP_REST_Request;

/**
 * Sorting the KB Articles list by SEO Score sorts by the score meta without
 * dropping articles that have none, and leaves other sorts and the IDs query
 * alone.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Integrations\LicensioKb\ArticleScoreSort
 */
class ArticleScoreSortTest extends LicensioKbTestCase {

    /**
     * KB's list query arguments for a page sorted by an extension column.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>
     */
    private const ARGS = array(
        'post_type'      => 'licensio_article',
        'posts_per_page' => 20,
        'paged'          => 2,
        'orderby'        => array( 'ID' => 'DESC' ),
    );

    /**
     * Build a list request.
     *
     * @since 1.0.0
     *
     * @param string $orderby Sort key.
     * @param string $order   Sort direction.
     *
     * @return WP_REST_Request The request.
     */
    private function request( string $orderby, string $order = 'desc' ): WP_REST_Request {
        $request = new WP_REST_Request();
        $request->set_param( 'orderby', $orderby );
        $request->set_param( 'order', $order );

        return $request;
    }

    /**
     * The query args filter is hooked with its three arguments.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_registers_the_query_args_filter(): void {
        $sort = new ArticleScoreSort();
        Filters\expectAdded( 'licensio_kb_articles_query_args' )->once()->with( array( $sort, 'sort' ), 10, 3 );

        $sort->register_hooks();
    }

    /**
     * The score meta clauses: the named NOT EXISTS clause the list sorts by, OR an EXISTS clause.
     *
     * @since 1.0.0
     *
     * @return array<int|string, mixed> The meta query group.
     */
    private function score_group(): array {
        return array(
            'relation'          => 'OR',
            'statute_seo_score' => array(
                'key'     => '_statute_seo_score',
                'compare' => 'NOT EXISTS',
                'type'    => 'NUMERIC',
            ),
            array(
                'key'     => '_statute_seo_score',
                'compare' => 'EXISTS',
            ),
        );
    }

    /**
     * A sort by SEO score sorts by the score clause, in the asked direction, and keeps articles without a score.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_sorts_by_the_score_clause_keeping_unscored_articles(): void {
        $sort = new ArticleScoreSort();

        $desc = $sort->sort( self::ARGS, array(), $this->request( ArticleColumns::SCORE ) );
        $asc  = $sort->sort( self::ARGS, array(), $this->request( ArticleColumns::SCORE, 'asc' ) );

        $this->assertArrayNotHasKey( 'meta_key', $desc, 'A top-level meta_key would drop articles without a score.' );
        $this->assertSame( array( $this->score_group() ), $desc['meta_query'], 'The score clauses are nested so a filter appended later is still required.' );
        $this->assertSame(
            array(
                'statute_seo_score' => 'DESC',
                'ID'                => 'DESC',
            ),
            $desc['orderby']
        );
        $this->assertSame(
            array(
                'statute_seo_score' => 'ASC',
                'ID'                => 'ASC',
            ),
            $asc['orderby']
        );
        $this->assertSame( 2, $desc['paged'] );
        $this->assertSame( 20, $desc['posts_per_page'] );
    }

    /**
     * A meta filter another extension set stays, joined to the score clauses by AND.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_keeps_an_existing_meta_query(): void {
        $filter = array(
            array(
                'key'     => '_statute_seo_focus_keywords',
                'compare' => 'NOT EXISTS',
            ),
        );

        $args = ( new ArticleScoreSort() )->sort( array_merge( self::ARGS, array( 'meta_query' => $filter ) ), array(), $this->request( ArticleColumns::SCORE ) );

        $this->assertSame(
            array(
                'relation' => 'AND',
                $filter,
                $this->score_group(),
            ),
            $args['meta_query']
        );
    }

    /**
     * Other sorts are left alone.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_leaves_other_sorts_alone(): void {
        $sort = new ArticleScoreSort();

        $this->assertSame( self::ARGS, $sort->sort( self::ARGS, array(), $this->request( 'date' ) ) );
        $this->assertSame( self::ARGS, $sort->sort( self::ARGS, array(), $this->request( 'acme/other' ) ) );
    }

    /**
     * The unsorted IDs query of "select all matching" is left alone.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_leaves_the_ids_query_alone(): void {
        $args = array(
            'fields'  => 'ids',
            'orderby' => array( 'ID' => 'DESC' ),
        );

        $this->assertSame( $args, ( new ArticleScoreSort() )->sort( $args, array(), $this->request( ArticleColumns::SCORE ) ) );
    }
}
