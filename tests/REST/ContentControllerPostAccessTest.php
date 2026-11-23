<?php
/**
 * Tests for the per-post access checks of ContentController.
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
 * Every route for one post checks access to that post, and the lists leave
 * out the posts whose SEO data the user may not read.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\REST\ContentController
 * @covers \StatuteSeo\Services\PostAccess
 */
class ContentControllerPostAccessTest extends TestCase {

    use PostAccessFixture;

    /**
     * Routes for one post and the access each needs.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    private const POST_ROUTES = array(
        '/posts/(?P<id>\d+)'               => 'read',
        '/posts/(?P<id>\d+)/seo-score'     => 'read',
        '/posts/(?P<id>\d+)/audit-details' => 'read',
        '/posts/(?P<id>\d+)/links'         => 'read',
        '/posts/(?P<id>\d+)/audit'         => 'edit',
        '/posts/(?P<id>\d+)/audit-preview' => 'edit',
    );

    /**
     * Set up Brain\Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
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
     * Permission callbacks of the registered routes, by route.
     *
     * @since 1.0.0
     *
     * @return array<string, callable> Callbacks.
     */
    private function permission_callbacks(): array {
        $callbacks = array();
        Functions\when( 'register_rest_route' )->alias(
            static function ( $route_namespace, $route, $args ) use ( &$callbacks ) {
                $callbacks[ $route ] = $args['permission_callback'];
            }
        );
        ( new ContentController() )->register_routes();

        return $callbacks;
    }

    /**
     * Every route that takes a post ID uses the read or the edit check, as listed.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_every_post_route_checks_the_post(): void {
        $callbacks = $this->permission_callbacks();

        $post_routes = array_filter(
            array_keys( $callbacks ),
            static function ( string $route ): bool {
                return false !== strpos( $route, '(?P<id>' );
            }
        );
        $this->assertEqualsCanonicalizing( array_keys( self::POST_ROUTES ), array_values( $post_routes ) );

        foreach ( self::POST_ROUTES as $route => $access ) {
            $this->assertSame( 'check_' . $access . '_permission', $callbacks[ $route ][1], $route );
        }
    }

    /**
     * Each route allows or refuses each user and post as the access rules say.
     *
     * @since 1.0.0
     *
     * @dataProvider route_cases
     *
     * @param string $route   Route.
     * @param string $role    Current user's role.
     * @param string $post    Post name from the fixture.
     * @param bool   $allowed Expected result.
     *
     * @return void
     */
    public function test_route_access( string $route, string $role, string $post, bool $allowed ): void {
        $callbacks = $this->permission_callbacks();
        $this->act_as( $role );
        $request = new WP_REST_Request();
        $request->set_param( 'id', (string) self::$post_ids[ $post ] );

        $this->assertSame( $allowed, call_user_func( $callbacks[ $route ], $request ) );
    }

    /**
     * Cases for every route: author against other authors' posts, an editor,
     * a subscriber, nobody, and an ID that does not exist.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: string, 1: string, 2: string, 3: bool}>
     */
    public static function route_cases(): array {
        $read = array(
            'author, other draft'              => array( 'author', 'other draft', false ),
            'author, other private'            => array( 'author', 'other private', false ),
            'author, other password protected' => array( 'author', 'other password', false ),
            'author, other published'          => array( 'author', 'other published', true ),
            'author, other reusable block'     => array( 'author', 'other block', false ),
            'author, own draft'                => array( 'author', 'own draft', true ),
            'author, nonexistent'              => array( 'author', 'nonexistent', false ),
            'editor, other draft'              => array( 'editor', 'other draft', true ),
            'editor, other private'            => array( 'editor', 'other private', true ),
            'editor, nonexistent'              => array( 'editor', 'nonexistent', false ),
            'administrator, nonexistent'       => array( 'administrator', 'nonexistent', false ),
            'subscriber, other published'      => array( 'subscriber', 'other published', false ),
            'anonymous, other published'       => array( 'anonymous', 'other published', false ),
        );
        $edit = array(
            'author, other draft'         => array( 'author', 'other draft', false ),
            'author, other private'       => array( 'author', 'other private', false ),
            'author, other published'     => array( 'author', 'other published', false ),
            'author, own draft'           => array( 'author', 'own draft', true ),
            'author, own published'       => array( 'author', 'own published', true ),
            'author, nonexistent'         => array( 'author', 'nonexistent', false ),
            'editor, other published'     => array( 'editor', 'other published', true ),
            'editor, other private'       => array( 'editor', 'other private', true ),
            'editor, nonexistent'         => array( 'editor', 'nonexistent', false ),
            'subscriber, other published' => array( 'subscriber', 'other published', false ),
            'anonymous, other published'  => array( 'anonymous', 'other published', false ),
        );

        $cases = array();
        foreach ( self::POST_ROUTES as $route => $access ) {
            foreach ( 'read' === $access ? $read : $edit as $name => $case ) {
                $cases[ $route . ': ' . $name ] = array_merge( array( $route ), $case );
            }
        }

        return $cases;
    }

    /**
     * The posts list leaves out password protected posts of other users and flags the posts the user may edit.
     *
     * Runs in its own process because the tracked post types class is
     * replaced with an alias mock.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_posts_list_leaves_out_unreadable_posts(): void {
        $this->act_as( 'author' );
        $this->stub_list();
        $posts             = self::fixture_posts();
        WP_Query::$handler = static function () use ( $posts ): array {
            return array( $posts[13], $posts[16], $posts[17] );
        };

        $data = ( new ContentController() )->get_posts( $this->list_request() )->get_data();

        $this->assertSame( array( 13, 17 ), array_column( $data['posts'], 'id' ) );
        $this->assertSame( array( false, true ), array_column( $data['posts'], 'canEdit' ) );
        // No total or page count, which would count the post left out.
        $this->assertSame( array( 'posts' ), array_keys( $data ) );
        $this->assertTrue( WP_Query::$last_args['no_found_rows'] );
    }

    /**
     * Other users' password protected posts are left out in the query, so a
     * page stays full when such a post sits in its window; an editor's query
     * leaves nothing out.
     *
     * Runs in its own process because the tracked post types class is
     * replaced with an alias mock.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_posts_page_stays_full_with_a_hidden_post_in_the_window(): void {
        $posts = self::fixture_posts();
        // The hidden post is newest, then 60 published posts of the author.
        $site  = array( $posts[16] );
        $extra = array();
        for ( $id = 100; $id < 160; $id++ ) {
            $post         = clone $posts[17];
            $post->ID     = $id;
            $extra[ $id ] = $post;
            $site[]       = $post;
        }
        $this->act_as( 'author', $extra );
        $this->stub_list();
        WP_Query::$handler = static function ( array $args ) use ( $site ): array {
            $matching = array_values(
                array_filter(
                    $site,
                    static function ( $post ) use ( $args ): bool {
                        return ! in_array( $post->ID, $args['post__not_in'] ?? array(), true );
                    }
                )
            );

            return array_slice( $matching, ( $args['paged'] - 1 ) * $args['posts_per_page'], $args['posts_per_page'] );
        };

        $data = ( new ContentController() )->get_posts( $this->list_request() )->get_data();

        $this->assertSame( array( 16 ), WP_Query::$last_args['post__not_in'] );
        $this->assertCount( 50, $data['posts'] );
        $this->assertNotContains( 16, array_column( $data['posts'], 'id' ) );

        $this->act_as( 'editor', $extra );
        ( new ContentController() )->get_posts( $this->list_request() );
        $this->assertArrayNotHasKey( 'post__not_in', WP_Query::$last_args );
    }

    /**
     * The export leaves out password protected posts of other users.
     *
     * Runs in its own process because the tracked post types class is
     * replaced with an alias mock.
     *
     * @since 1.0.0
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @return void
     */
    public function test_export_leaves_out_unreadable_posts(): void {
        $this->act_as( 'author' );
        $this->stub_list();
        $posts             = self::fixture_posts();
        WP_Query::$handler = static function () use ( $posts ): array {
            return array( $posts[13], $posts[16] );
        };

        $data = ( new ContentController() )->export_posts( $this->list_request() )->get_data();

        $this->assertSame( array( 13 ), array_column( $data['rows'], 'id' ) );
    }

    /**
     * Stub what the lists read besides the posts.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function stub_list(): void {
        Functions\when( 'get_post_meta' )->justReturn( '' );
        Functions\when( 'sanitize_text_field' )->returnArg();
        Mockery::mock( 'alias:\StatuteSeo\TrackedPostTypes' )->shouldReceive( 'get' )->andReturn( array( 'post' ) );
    }

    /**
     * A list request with the default filters.
     *
     * @since 1.0.0
     *
     * @return WP_REST_Request Request.
     */
    private function list_request(): WP_REST_Request {
        $request = new WP_REST_Request();
        foreach ( array(
            'page'                => 1,
            'per_page'            => 50,
            'search'              => '',
            'post_type'           => '',
            'score_min'           => -1,
            'score_max'           => -1,
            'optimization_status' => '',
            'orderby'             => 'date',
            'order'               => 'desc',
        ) as $key => $value ) {
            $request->set_param( $key, $value );
        }

        return $request;
    }
}
