<?php
namespace SeoMaestro\Tests\Services;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Functions;
use SeoMaestro\Services\SiteAuditService;

/**
 * @covers \SeoMaestro\Services\SiteAuditService
 */
class SiteAuditServiceTest extends TestCase {

    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
    }

    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
        unset( $GLOBALS['wpdb'] );
    }

    public function test_start_audit_returns_error_when_already_running(): void {
        Functions\when( 'get_option' )->justReturn( array( 'state' => 'running' ) );
        Functions\when( '__' )->returnArg();

        $service = new SiteAuditService();
        $result  = $service->start_audit();

        $this->assertFalse( $result['success'] );
        $this->assertStringContainsString( 'already running', $result['message'] );
    }

    public function test_start_audit_returns_error_when_no_posts(): void {
        $mock_wpdb        = \Mockery::mock( 'wpdb' );
        $mock_wpdb->posts = 'wp_posts';
        $mock_wpdb->shouldReceive( 'prepare' )->andReturn( 'SELECT COUNT(*)...' );
        $mock_wpdb->shouldReceive( 'get_var' )->andReturn( '0' );
        $GLOBALS['wpdb']  = $mock_wpdb;

        Functions\when( 'get_option' )->justReturn( array( 'state' => 'idle' ) );
        Functions\when( '__' )->returnArg();

        $service = new SiteAuditService();
        $result  = $service->start_audit();

        $this->assertFalse( $result['success'] );
        $this->assertStringContainsString( 'No published posts', $result['message'] );
    }

    public function test_start_audit_succeeds_and_schedules_batch(): void {
        $mock_wpdb        = \Mockery::mock( 'wpdb' );
        $mock_wpdb->posts = 'wp_posts';
        $mock_wpdb->shouldReceive( 'prepare' )->andReturn( 'SELECT COUNT(*)...' );
        $mock_wpdb->shouldReceive( 'get_var' )->andReturn( '42' );
        $GLOBALS['wpdb']  = $mock_wpdb;

        Functions\when( 'get_option' )->justReturn( array( 'state' => 'idle' ) );
        Functions\when( 'update_option' )->justReturn( true );
        Functions\when( 'current_time' )->justReturn( '2026-03-23 12:00:00' );
        Functions\when( '__' )->returnArg();
        Functions\when( 'wp_schedule_single_event' )->justReturn( true );

        $service = new SiteAuditService();
        $result  = $service->start_audit();

        $this->assertTrue( $result['success'] );
        $this->assertStringContainsString( '42', $result['message'] );
    }

    public function test_get_status_returns_defaults_when_no_option(): void {
        Functions\when( 'get_option' )->justReturn( array() );

        $service = new SiteAuditService();
        $status  = $service->get_status();

        $this->assertSame( 'idle', $status['state'] );
        $this->assertSame( 0, $status['total'] );
        $this->assertSame( 0, $status['completed'] );
    }

    public function test_process_batch_exits_early_when_not_running(): void {
        Functions\when( 'get_option' )->justReturn( array( 'state' => 'idle' ) );

        $service = new SiteAuditService();
        // Should not throw or error - just return silently.
        $service->process_batch( 0, 20 );
        $this->assertTrue( true );
    }

    public function test_cancel_audit_returns_error_when_not_running(): void {
        Functions\when( 'get_option' )->justReturn( array( 'state' => 'idle' ) );
        Functions\when( '__' )->returnArg();

        $service = new SiteAuditService();
        $result  = $service->cancel_audit();

        $this->assertFalse( $result['success'] );
        $this->assertStringContainsString( 'No audit is running', $result['message'] );
    }

    public function test_cancel_audit_succeeds_when_running(): void {
        Functions\when( 'get_option' )->justReturn( array( 'state' => 'running' ) );
        Functions\when( 'update_option' )->justReturn( true );
        Functions\when( 'current_time' )->justReturn( '2026-03-23 12:00:00' );
        Functions\when( '__' )->returnArg();

        $service = new SiteAuditService();
        $result  = $service->cancel_audit();

        $this->assertTrue( $result['success'] );
        $this->assertStringContainsString( 'cancelled', $result['message'] );
    }

    public function test_calculate_health_score_returns_100_for_no_issues(): void {
        $service = new SiteAuditService();
        $score   = $service->calculate_health_score(
            array( 80, 90, 70 ),
            array( 'critical' => array(), 'warning' => array(), 'info' => array() )
        );
        $this->assertSame( 100, $score );
    }

    public function test_calculate_health_score_deducts_for_critical_issues(): void {
        $service = new SiteAuditService();
        $score   = $service->calculate_health_score(
            array( 80 ),
            array(
                'critical' => array(
                    array( 'type' => 'no_ssl', 'posts' => array() ),
                ),
                'warning'  => array(),
                'info'     => array(),
            )
        );
        // 100 - (1 * 5) = 95
        $this->assertSame( 95, $score );
    }

    public function test_calculate_health_score_clamps_to_zero(): void {
        $service = new SiteAuditService();
        // 25 critical posts => 100 - 125 = -25, clamped to 0.
        $posts = array_fill( 0, 25, array( 'id' => 1 ) );
        $score = $service->calculate_health_score(
            array(),
            array(
                'critical' => array(
                    array( 'type' => 'dup', 'posts' => $posts ),
                ),
                'warning'  => array(),
                'info'     => array(),
            )
        );
        $this->assertSame( 0, $score );
    }

    public function test_get_results_returns_empty_array_when_no_results(): void {
        Functions\when( 'get_option' )->justReturn( array() );

        $service = new SiteAuditService();
        $results = $service->get_results();
        $this->assertIsArray( $results );
        $this->assertEmpty( $results );
    }
}
