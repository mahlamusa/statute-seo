<?php
/**
 * Tests for the query the posts list of ContentController runs.
 *
 * @package StatuteSeo\Tests\REST
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\REST;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\REST\ContentController;
use StatuteSeo\Tests\Support\PostAccessFixture;
use WP_Query;
use WP_REST_Request;

require_once dirname( __DIR__ ) . '/Sitemap/stubs/WP_Query.php';

/**
 * The posts list sorts by score without dropping unscored posts and pages
 * by the requested page size.
 *
 * Each test runs in its own process because the tracked post types class
 * is replaced with an alias mock.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\REST\ContentController
 */
class ContentControllerListQueryTest extends TestCase {

    use PostAccessFixture;

    /**
     * Set up Brain\Monkey and an editor, who may read every post.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->act_as( 'editor' );
        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'sanitize_text_field' )->returnArg();
        Mockery::mock( 'alias:\StatuteSeo\TrackedPostTypes' )->shouldReceive( 'get' )->andReturn( array( 'post' ) );
        WP_Query::$last_args = array();
    }

    /**
     * Tear down Brain\Monkey, Mockery and the query stub.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        WP_Query::$handler = null;
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * The score sort keeps the posts without a score instead of filtering them out by meta_key.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_score_sort_keeps_unscored_posts(): void {
        ( new ContentController() )->get_posts( $this->list_request( array( 'orderby' => 'score' ) ) );

        $args = WP_Query::$last_args;
        $this->assertArrayNotHasKey( 'meta_key', $args );
        $this->assertSame(
            array(
                'statute_seo_score' => 'DESC',
                'ID'                => 'DESC',
            ),
            $args['orderby']
        );
        // The pair of NOT EXISTS (sorted by) and EXISTS clauses, joined by OR, filters no post out.
        $pair = $args['meta_query'][0];
        $this->assertSame( 'OR', $pair['relation'] );
        $this->assertSame( 'NOT EXISTS', $pair['statute_seo_score']['compare'] );
        $this->assertSame( 'EXISTS', $pair[0]['compare'] );
    }

    /**
     * Sorting low to high sorts by score ascending.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_score_sort_follows_the_order(): void {
        ( new ContentController() )->get_posts(
            $this->list_request(
                array(
                    'orderby' => 'score',
                    'order'   => 'asc',
                )
            )
        );

        $this->assertSame(
            array(
                'statute_seo_score' => 'ASC',
                'ID'                => 'ASC',
            ),
            WP_Query::$last_args['orderby']
        );
    }

    /**
     * A score filter is still required when the list is sorted by score.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_score_sort_keeps_the_score_filter(): void {
        ( new ContentController() )->get_posts(
            $this->list_request(
                array(
                    'orderby'   => 'score',
                    'score_max' => 39,
                )
            )
        );

        $meta_query = WP_Query::$last_args['meta_query'];
        $this->assertSame( 'AND', $meta_query['relation'] );
        $this->assertSame( '<=', $meta_query[0][0]['compare'] );
        $this->assertSame( 39, $meta_query[0][0]['value'] );
        $this->assertSame( 'OR', $meta_query[1]['relation'] );
    }

    /**
     * The date sort does not touch the meta query.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_date_sort_has_no_meta_query(): void {
        ( new ContentController() )->get_posts( $this->list_request() );

        $this->assertArrayNotHasKey( 'meta_query', WP_Query::$last_args );
        $this->assertSame( 'date', WP_Query::$last_args['orderby'] );
    }

    /**
     * A page has the requested number of posts, between 1 and 100.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_page_size_follows_per_page_within_limits(): void {
        $controller = new ContentController();

        $controller->get_posts( $this->list_request( array( 'per_page' => 10 ) ) );
        $this->assertSame( 10, WP_Query::$last_args['posts_per_page'] );

        $controller->get_posts( $this->list_request( array( 'per_page' => 999 ) ) );
        $this->assertSame( 100, WP_Query::$last_args['posts_per_page'] );

        $controller->get_posts( $this->list_request( array( 'per_page' => 0 ) ) );
        $this->assertSame( 1, WP_Query::$last_args['posts_per_page'] );
    }

    /**
     * Without per_page the route asks for 50 posts, the page size callers without one rely on.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_per_page_defaults_to_fifty(): void {
        $args = array();
        Functions\when( 'register_rest_route' )->alias(
            static function ( $route_namespace, $route, $route_args ) use ( &$args ) {
                if ( '/posts' === $route ) {
                    $args = $route_args['args'];
                }
            }
        );

        ( new ContentController() )->register_routes();

        $this->assertSame( 'integer', $args['per_page']['type'] );
        $this->assertSame( 50, $args['per_page']['default'] );
    }

    /**
     * A list request with the registered defaults, then the given parameters.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $params Parameters that differ from the defaults.
     *
     * @return WP_REST_Request Request.
     */
    private function list_request( array $params = array() ): WP_REST_Request {
        $request  = new WP_REST_Request();
        $defaults = array(
            'page'                => 1,
            'per_page'            => 50,
            'search'              => '',
            'post_type'           => '',
            'score_min'           => -1,
            'score_max'           => -1,
            'optimization_status' => '',
            'orderby'             => 'date',
            'order'               => 'desc',
        );
        foreach ( array_merge( $defaults, $params ) as $key => $value ) {
            $request->set_param( $key, $value );
        }

        return $request;
    }
}
