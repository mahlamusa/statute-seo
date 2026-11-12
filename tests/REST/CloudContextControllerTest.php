<?php
/**
 * Tests for CloudContextController.
 *
 * @package StatuteSeo\Tests\REST
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\REST;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\REST\CloudContextController;

/**
 * Covers the read-only cloud context route.
 *
 * @covers \StatuteSeo\REST\CloudContextController
 */
class CloudContextControllerTest extends TestCase {

    /**
     * Set up Brain\Monkey.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
    }

    /**
     * Tear down Brain\Monkey.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * The route is GET only, with optional refresh and billing flags.
     *
     * @return void
     */
    public function test_registers_read_only_route(): void {
        $registered = array();
        Functions\expect( 'register_rest_route' )->once()->andReturnUsing(
            function ( ...$params ) use ( &$registered ) {
                $registered = array_combine( array( 'namespace', 'route', 'args' ), $params );
            }
        );

        ( new CloudContextController() )->register_routes();

        $this->assertSame( 'statute-seo/v1', $registered['namespace'] );
        $this->assertSame( '/cloud/context', $registered['route'] );
        $this->assertSame( 'GET', $registered['args']['methods'] );
        $this->assertArrayHasKey( 'refresh', $registered['args']['args'] );
        $this->assertArrayHasKey( 'billing', $registered['args']['args'] );
    }

    /**
     * Only users who can edit posts may read the context.
     *
     * @return void
     */
    public function test_permission_requires_edit_posts(): void {
        Functions\expect( 'current_user_can' )->twice()->with( 'edit_posts' )->andReturn( true, false );

        $controller = new CloudContextController();

        $this->assertTrue( $controller->check_permission() );
        $this->assertFalse( $controller->check_permission() );
    }
}
