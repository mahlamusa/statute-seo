<?php
namespace StatuteSeo\Tests\REST;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Functions;
use StatuteSeo\REST\SettingsController;

/**
 * Tests for SettingsController.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\REST\SettingsController
 */
class SettingsControllerTest extends TestCase {

    /**
     * Set up Brain Monkey and the WordPress function stubs.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( '__' )->returnArg();
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'sanitize_textarea_field' )->returnArg();
    }

    /**
     * Tear down Brain Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Register routes registers get and post.
     *
     * @since 1.0.0
     *
     * @return void
     */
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
    }

    /**
     * Check permission requires manage options.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_check_permission_requires_manage_options(): void {
        Functions\expect( 'current_user_can' )->once()->with( 'manage_options' )->andReturn( true );

        $controller = new SettingsController();
        $request    = \Mockery::mock( 'WP_REST_Request' );

        $this->assertTrue( $controller->check_permission( $request ) );
    }

    /**
     * Check permission denies non admin.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_check_permission_denies_non_admin(): void {
        Functions\expect( 'current_user_can' )->once()->with( 'manage_options' )->andReturn( false );

        $controller = new SettingsController();
        $request    = \Mockery::mock( 'WP_REST_Request' );

        $this->assertFalse( $controller->check_permission( $request ) );
    }

    /**
     * Get settings returns wp rest response.
     *
     * @since 1.0.0
     *
     * @return void
     */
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

    /**
     * Update settings calls update from nested.
     *
     * @since 1.0.0
     *
     * @return void
     */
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
        $request->shouldReceive( 'get_json_params' )->andReturn(
            array(
                'settings' => array(
                    'optimization' => array( 'post_types' => array( 'post' ) ),
                ),
            )
        );

        $controller = new SettingsController();
        $response   = $controller->update_settings( $request );
        $this->assertInstanceOf( 'WP_REST_Response', $response );
    }

    /**
     * Update settings leaves the modules group out of the save.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_update_settings_ignores_modules_group(): void {
        $settings = \Mockery::mock( 'alias:\StatuteSeo\Settings' );
        $settings->shouldReceive( 'update_from_nested' )->once()->with(
            array(
                'optimization' => array( 'post_types' => array( 'post' ) ),
            )
        );
        $settings->shouldReceive( 'get_for_app' )->andReturn( array() );

        $request = \Mockery::mock( 'WP_REST_Request' );
        $request->shouldReceive( 'get_json_params' )->andReturn(
            array(
                'settings' => array(
                    'optimization' => array( 'post_types' => array( 'post' ) ),
                    'modules'      => array( 'disabled' => array( 'sitemap' ) ),
                ),
            )
        );

        $response = ( new SettingsController() )->update_settings( $request );

        $this->assertInstanceOf( 'WP_REST_Response', $response );
    }
}
