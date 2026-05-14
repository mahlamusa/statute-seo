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
     * Three POST routes should be exposed under statute-seo/v1.
     *
     * @return void
     */
    public function test_register_routes_registers_three_ai_endpoints(): void {
        $controller = new ContentAiController();

        $registered = array();
        Functions\expect( 'register_rest_route' )->andReturnUsing(
            function ( $rest_namespace, $route, $args ) use ( &$registered ) {
                $registered[] = array(
                    'namespace' => $rest_namespace,
                    'route'     => $route,
                    'methods'   => $args['methods'] ?? '',
                );
            }
        );

        $controller->register_routes();

        $routes = array_column( $registered, 'route' );
        $this->assertContains( '/ai/generate-meta', $routes );
        $this->assertContains( '/ai/keywords', $routes );
        $this->assertContains( '/ai/readability', $routes );

        foreach ( $registered as $entry ) {
            $this->assertSame( 'statute-seo/v1', $entry['namespace'] );
            $this->assertSame( 'POST', $entry['methods'] );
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
}
