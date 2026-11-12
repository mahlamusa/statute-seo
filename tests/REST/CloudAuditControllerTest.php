<?php
/**
 * Tests for CloudAuditController.
 *
 * @package StatuteSeo\Tests\REST
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\REST;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\REST\CloudAuditController;

/**
 * Covers the Site Auditor cloud audit routes.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\REST\CloudAuditController
 */
class CloudAuditControllerTest extends TestCase {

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
     * Tear down Brain\Monkey.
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
     * One route reads the state (GET) and starts an audit (POST).
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_registers_read_and_start_route(): void {
        $registered = array();
        Functions\expect( 'register_rest_route' )->once()->andReturnUsing(
            function ( ...$params ) use ( &$registered ) {
                $registered = array_combine( array( 'namespace', 'route', 'args' ), $params );
            }
        );

        $controller = new CloudAuditController();
        $controller->register_routes();

        $this->assertSame( 'statute-seo/v1', $registered['namespace'] );
        $this->assertSame( '/site-audit/cloud', $registered['route'] );
        $this->assertSame( 'GET', $registered['args'][0]['methods'] );
        $this->assertSame( array( $controller, 'get_state' ), $registered['args'][0]['callback'] );
        $this->assertSame( 'POST', $registered['args'][1]['methods'] );
        $this->assertSame( array( $controller, 'start' ), $registered['args'][1]['callback'] );
    }

    /**
     * Only users who can see the cloud audit card and the Site Auditor page
     * may use the routes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_permission_matches_the_cloud_audit_card(): void {
        $caps = array();
        Functions\when( 'current_user_can' )->alias(
            function ( $cap ) use ( &$caps ) {
                return in_array( $cap, $caps, true );
            }
        );
        $controller = new CloudAuditController();

        $this->assertFalse( $controller->check_permission() );

        $caps = array( 'statute_seo_site_auditor' );
        $this->assertFalse( $controller->check_permission() );

        $caps = array( 'manage_options' );
        $this->assertTrue( $controller->check_permission() );
    }
}
