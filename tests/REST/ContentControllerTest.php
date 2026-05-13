<?php
namespace StatuteSeo\Tests\REST;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Functions;
use StatuteSeo\REST\ContentController;

/**
 * @covers \StatuteSeo\REST\ContentController
 */
class ContentControllerTest extends TestCase {

    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
    }

    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_register_routes_registers_posts_endpoint(): void {
        $controller = new ContentController();

        $registered = array();
        Functions\expect( 'register_rest_route' )->andReturnUsing(
            function ( $namespace, $route, $args ) use ( &$registered ) {
                $registered[] = array(
                    'namespace' => $namespace,
                    'route'     => $route,
                );
            }
        );

        $controller->register_routes();

        $routes = array_column( $registered, 'route' );
        $this->assertContains( '/posts', $routes );
    }

    public function test_check_permission_returns_true_for_admin(): void {
        Functions\when( 'current_user_can' )->justReturn( true );

        $controller = new ContentController();
        $request    = \Mockery::mock( 'WP_REST_Request' );

        $this->assertTrue( $controller->check_permission( $request ) );
    }

    public function test_check_permission_returns_false_for_non_admin(): void {
        Functions\when( 'current_user_can' )->justReturn( false );

        $controller = new ContentController();
        $request    = \Mockery::mock( 'WP_REST_Request' );

        $this->assertFalse( $controller->check_permission( $request ) );
    }

    public function test_get_posts_route_args_include_pagination(): void {
        $controller = new ContentController();

        $registered_args = array();
        Functions\expect( 'register_rest_route' )->andReturnUsing(
            function ( $namespace, $route, $args ) use ( &$registered_args ) {
                if ( $route === '/posts' && isset( $args['args'] ) ) {
                    $registered_args = $args['args'];
                }
            }
        );

        $controller->register_routes();

        $this->assertArrayHasKey( 'page', $registered_args );
        $this->assertArrayHasKey( 'search', $registered_args );
        $this->assertArrayHasKey( 'post_type', $registered_args );
        $this->assertArrayHasKey( 'score_min', $registered_args );
        $this->assertArrayHasKey( 'score_max', $registered_args );
    }

    public function test_get_posts_route_has_orderby_and_order_args(): void {
        $controller = new ContentController();

        $registered_args = array();
        Functions\expect( 'register_rest_route' )->andReturnUsing(
            function ( $namespace, $route, $args ) use ( &$registered_args ) {
                if ( $route === '/posts' && isset( $args['args'] ) ) {
                    $registered_args = $args['args'];
                }
            }
        );

        $controller->register_routes();

        $this->assertArrayHasKey( 'orderby', $registered_args );
        $this->assertSame( 'date', $registered_args['orderby']['default'] );
        $this->assertArrayHasKey( 'order', $registered_args );
        $this->assertSame( 'desc', $registered_args['order']['default'] );
    }
}
