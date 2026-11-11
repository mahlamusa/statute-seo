<?php
/**
 * Tests for the daily Search Console sync job.
 *
 * @package StatuteSeo\Tests\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Jobs;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Jobs\GscSyncJob;
use StatuteSeo\Services\GscService;
use WP_Error;

/**
 * Covers when the job records a sync.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Jobs\GscSyncJob
 */
class GscSyncJobTest extends TestCase {

    /**
     * Set up Brain\Monkey and the lock and log stubs.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'is_wp_error' )->alias(
            static function ( $thing ) {
                return $thing instanceof WP_Error;
            }
        );
        Functions\when( 'get_transient' )->justReturn( false );
        Functions\when( 'set_transient' )->justReturn( true );
        Functions\when( 'delete_transient' )->justReturn( true );
        Functions\when( 'get_option' )->justReturn( array() );
        Functions\when( 'update_option' )->justReturn( true );
        Functions\when( 'current_time' )->justReturn( '2026-01-01 00:00:00' );
    }

    /**
     * Tear down Brain\Monkey and Mockery.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * A connected service mock.
     *
     * @since 1.0.0
     *
     * @return GscService&Mockery\MockInterface Service.
     */
    private function connected_service() {
        $service = Mockery::mock( GscService::class );
        $service->shouldReceive( 'is_connected' )->andReturn( true );
        return $service;
    }

    /**
     * When every call fails the last sync time is not updated.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_does_not_mark_synced_when_every_call_fails(): void {
        $service = $this->connected_service();
        $service->shouldReceive( 'get_search_performance' )->andReturn( new WP_Error( 'gsc_property_required', 'x' ) );
        $service->shouldReceive( 'get_index_coverage' )->andReturn( new WP_Error( 'not_connected', 'x' ) );
        $service->shouldNotReceive( 'mark_synced' );

        ( new GscSyncJob( $service ) )->handle();

        $this->addToAssertionCount( 1 );
    }

    /**
     * When at least one call succeeds the sync is recorded.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_marks_synced_when_a_call_succeeds(): void {
        $service = $this->connected_service();
        $service->shouldReceive( 'get_search_performance' )->andReturn( array( 'rows' => array() ) );
        $service->shouldReceive( 'get_index_coverage' )->andReturn( new WP_Error( 'api_error', 'x' ) );
        $service->shouldReceive( 'mark_synced' )->once();

        ( new GscSyncJob( $service ) )->handle();

        $this->addToAssertionCount( 1 );
    }
}
