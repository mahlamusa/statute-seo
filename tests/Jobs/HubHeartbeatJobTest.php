<?php
/**
 * Tests for the daily Hub heartbeat job.
 *
 * @package StatuteSeo\Tests\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Jobs;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\Hub\HubClient;
use StatuteSeo\Jobs\HubHeartbeatJob;

/**
 * Covers when the job sends the heartbeat.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Jobs\HubHeartbeatJob
 */
class HubHeartbeatJobTest extends TestCase {

    /**
     * Set up Brain\Monkey and the lock stubs.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'get_transient' )->justReturn( false );
        Functions\when( 'set_transient' )->justReturn( true );
        Functions\when( 'delete_transient' )->justReturn( true );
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
     * Store the settings option.
     *
     * @since 1.0.0
     *
     * @param array $settings The stored settings, by group.
     *
     * @return void
     */
    private function settings( array $settings ): void {
        Functions\when( 'get_option' )->justReturn( $settings );
    }

    /**
     * With nothing stored the Hub sync is off and nothing is sent.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_sends_nothing_by_default(): void {
        $this->settings( array() );
        $client = Mockery::mock( HubClient::class );
        $client->shouldReceive( 'send_heartbeat' )->never();

        ( new HubHeartbeatJob( $client ) )->handle();

        $this->addToAssertionCount( 1 );
    }

    /**
     * With Send daily site stats to the Hub turned on, the heartbeat is sent.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_sends_the_heartbeat_once_hub_sync_is_on(): void {
        $this->settings( array( 'hub' => array( 'send_daily_stats' => true ) ) );
        $client = Mockery::mock( HubClient::class );
        $client->shouldReceive( 'send_heartbeat' )->once()->andReturn( true );

        ( new HubHeartbeatJob( $client ) )->handle();

        $this->addToAssertionCount( 1 );
    }
}
