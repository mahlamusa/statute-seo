<?php
namespace StatuteSeo\Tests\REST;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Functions;
use StatuteSeo\REST\SettingsController;

/**
 * @covers \StatuteSeo\REST\SettingsController
 */
class SettingsControllerTest extends TestCase {

    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( '__' )->returnArg();
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'sanitize_textarea_field' )->returnArg();
    }

    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_register_routes_registers_get_and_post(): void {
        $controller = new SettingsController();

        $registered = array();
        Functions\expect( 'register_rest_route' )->andReturnUsing(
            function ( $namespace, $route, $args ) use ( &$registered ) {
                $registered[] = array(
                    'namespace' => $namespace,
                    'route'     => $route,
                    'methods'   => $args['methods'] ?? '',
                );
            }
        );

        $controller->register_routes();

        $this->assertGreaterThanOrEqual( 2, count( $registered ) );
        $routes = array_column( $registered, 'route' );
        $this->assertContains( '/settings', $routes );
        $this->assertContains( '/settings/onboarding-complete', $routes );
        $this->assertContains( '/settings/test-api-key', $routes );
    }

    public function test_check_permission_requires_manage_options(): void {
        Functions\expect( 'current_user_can' )->once()->with( 'manage_options' )->andReturn( true );

        $controller = new SettingsController();
        $request    = \Mockery::mock( 'WP_REST_Request' );

        $this->assertTrue( $controller->check_permission( $request ) );
    }

    public function test_check_permission_denies_non_admin(): void {
        Functions\expect( 'current_user_can' )->once()->with( 'manage_options' )->andReturn( false );

        $controller = new SettingsController();
        $request    = \Mockery::mock( 'WP_REST_Request' );

        $this->assertFalse( $controller->check_permission( $request ) );
    }

    public function test_get_settings_returns_wp_rest_response(): void {
        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( 'get_post_types' )->justReturn( array() );
        Functions\when( 'post_type_exists' )->justReturn( false );
        Functions\when( 'get_posts' )->justReturn( array() );

        $controller = new SettingsController();
        $request    = \Mockery::mock( 'WP_REST_Request' );

        // We need WP_REST_Response to exist.
        if ( ! class_exists( 'WP_REST_Response' ) ) {
            $this->markTestSkipped( 'WP_REST_Response not available without WP loaded.' );
        }

        $response = $controller->get_settings( $request );
        $this->assertInstanceOf( 'WP_REST_Response', $response );
    }

    public function test_update_settings_calls_update_from_nested(): void {
        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( 'update_option' )->justReturn( true );
        Functions\when( 'get_post_types' )->justReturn( array() );
        Functions\when( 'post_type_exists' )->justReturn( false );
        Functions\when( 'get_posts' )->justReturn( array() );

        if ( ! class_exists( 'WP_REST_Response' ) ) {
            $this->markTestSkipped( 'WP_REST_Response not available without WP loaded.' );
        }

        $request = \Mockery::mock( 'WP_REST_Request' );
        $request->shouldReceive( 'get_json_params' )->andReturn( array(
            'settings' => array(
                'api' => array( 'rate_limit' => 20 ),
            ),
        ) );

        $controller = new SettingsController();
        $response   = $controller->update_settings( $request );
        $this->assertInstanceOf( 'WP_REST_Response', $response );
    }
}
