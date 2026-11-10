<?php
/**
 * Tests for ContentAiController.
 *
 * @package StatuteSeo\Tests\REST
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\REST;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\REST\ContentAiController;

/**
 * ContentAiController test suite.
 *
 * @covers \StatuteSeo\REST\ContentAiController
 */
class ContentAiControllerTest extends TestCase {

    /**
     * Initialize Brain\Monkey and stub WP helpers used by the controller.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( '__' )->returnArg();
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'get_option' )->justReturn(
            array(
                'modules' => array(
                    'enabled' => array( 'content-ai' ),
                ),
            )
        );
    }

    /**
     * Tear down Brain\Monkey and Mockery between tests.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * Three POST routes and a GET status route should be exposed under statute-seo/v1.
     *
     * @return void
     */
    public function test_register_routes_registers_ai_endpoints(): void {
        $controller = new ContentAiController();

        $registered = array();
        Functions\expect( 'register_rest_route' )->andReturnUsing(
            function ( $rest_namespace, $route, $args ) use ( &$registered ) {
                $registered[ $route ] = array(
                    'namespace' => $rest_namespace,
                    'methods'   => $args['methods'] ?? '',
                );
            }
        );

        $controller->register_routes();

        $this->assertSame( 'POST', $registered['/ai/generate-meta']['methods'] );
        $this->assertSame( 'POST', $registered['/ai/keywords']['methods'] );
        $this->assertSame( 'POST', $registered['/ai/readability']['methods'] );
        $this->assertSame( 'GET', $registered['/ai/(?P<tool>generate-meta|keywords|readability)/status']['methods'] );

        foreach ( $registered as $entry ) {
            $this->assertSame( 'statute-seo/v1', $entry['namespace'] );
        }
    }

    /**
     * Permission is granted when the user can edit the target post.
     *
     * @return void
     */
    public function test_check_permission_requires_edit_post_capability(): void {
        Functions\expect( 'current_user_can' )
            ->once()
            ->with( 'edit_post', 42 )
            ->andReturn( true );

        $request = Mockery::mock( 'WP_REST_Request' );
        $request->shouldReceive( 'get_param' )->with( 'post_id' )->andReturn( 42 );

        $controller = new ContentAiController();
        $this->assertTrue( $controller->check_permission( $request ) );
    }

    /**
     * Permission is denied when the user cannot edit the target post.
     *
     * @return void
     */
    public function test_check_permission_denies_without_capability(): void {
        Functions\expect( 'current_user_can' )
            ->once()
            ->with( 'edit_post', 42 )
            ->andReturn( false );

        $request = Mockery::mock( 'WP_REST_Request' );
        $request->shouldReceive( 'get_param' )->with( 'post_id' )->andReturn( 42 );

        $controller = new ContentAiController();
        $this->assertFalse( $controller->check_permission( $request ) );
    }

    /**
     * Permission is denied when post_id is missing or invalid.
     *
     * @return void
     */
    public function test_check_permission_denies_for_missing_post_id(): void {
        $request = Mockery::mock( 'WP_REST_Request' );
        $request->shouldReceive( 'get_param' )->with( 'post_id' )->andReturn( 0 );

        $controller = new ContentAiController();
        $this->assertFalse( $controller->check_permission( $request ) );
    }

    /**
     * The post_slug sanitize callback should successfully sanitize a title string,
     * and should be wrapped in a closure to avoid passing the request object to sanitize_title.
     *
     * @return void
     */
    public function test_post_slug_sanitize_callback(): void {
        $controller = new ContentAiController();
        $registered = array();
        Functions\expect( 'register_rest_route' )->andReturnUsing(
            function ( $rest_namespace, $route, $args ) use ( &$registered ) {
                $registered[ $route ] = $args;
            }
        );

        Functions\expect( 'sanitize_title' )
            ->once()
            ->with( 'Hello World' )
            ->andReturn( 'hello-world' );

        $controller->register_routes();

        $args = $registered['/ai/generate-meta']['args'] ?? array();
        $this->assertArrayHasKey( 'post_slug', $args );
        $this->assertIsCallable( $args['post_slug']['sanitize_callback'] );

        $sanitize = $args['post_slug']['sanitize_callback'];
        // Even if called with multiple arguments (simulating WP_REST_Server),
        // it should only forward the first string argument to sanitize_title.
        $dummy_request = Mockery::mock( 'WP_REST_Request' );
        $result        = $sanitize( 'Hello World', $dummy_request, 'post_slug' );
        $this->assertSame( 'hello-world', $result );
    }
}
