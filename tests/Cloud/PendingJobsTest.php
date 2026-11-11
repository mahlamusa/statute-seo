<?php
/**
 * Tests for PendingJobs.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use Brain\Monkey;
use Brain\Monkey\Filters;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\ConnectionStamp;
use StatuteSeo\Cloud\PendingJobs;

/**
 * Covers how long a pending job waits for its webhook, and that a disconnect forgets it.
 *
 * @covers \StatuteSeo\Cloud\PendingJobs
 */
class PendingJobsTest extends TestCase {

    use StubsPendingJobs;

    /**
     * Minutes after which Statute Connect fails a job that is still queued.
     *
     * @var int
     */
    private const CONNECT_QUEUED_SWEEP_MINUTES = 180;

    /**
     * Delays between Statute Connect webhook attempts, in seconds (six attempts, five delays).
     *
     * @var int[]
     */
    private const CONNECT_RETRY_DELAYS = array( 30, 120, 600, 3600, 21600 );

    /**
     * Set up Brain\Monkey and the transient store.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->stub_pending_jobs();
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
     * The default lifetime covers the queued sweep plus every webhook retry.
     *
     * @return void
     */
    public function test_default_ttl_outlasts_connect_delivery_window(): void {
        $window = self::CONNECT_QUEUED_SWEEP_MINUTES * MINUTE_IN_SECONDS + array_sum( self::CONNECT_RETRY_DELAYS );

        $this->assertGreaterThanOrEqual( $window, PendingJobs::ttl() );

        PendingJobs::add( 'j1', array( 'type' => 'faq' ) );
        $this->assertSame( PendingJobs::ttl(), $this->transient_expires[ PendingJobs::key( 'j1' ) ] );
    }

    /**
     * The lifetime filter overrides the default.
     *
     * @return void
     */
    public function test_ttl_filter_overrides_default(): void {
        Filters\expectApplied( 'statute_seo_pending_job_ttl' )->andReturn( 60 );

        $this->assertSame( 60, PendingJobs::ttl() );
    }

    /**
     * A job submitted three hours ago is still pending.
     *
     * @return void
     */
    public function test_job_submitted_three_hours_ago_is_still_pending(): void {
        PendingJobs::add( 'j1', array( 'type' => 'faq' ) );

        $this->clock = 3 * HOUR_IN_SECONDS;

        $this->assertSame( 'faq', PendingJobs::get( 'j1' )['type'] ?? null );
    }

    /**
     * A job queued before the site disconnected from Statute Cloud reads as unknown.
     *
     * @return void
     */
    public function test_job_queued_before_a_disconnect_is_unknown(): void {
        PendingJobs::add( 'j1', array( 'type' => 'faq' ) );

        ConnectionStamp::rotate();
        PendingJobs::add( 'j2', array( 'type' => 'faq' ) );

        $this->assertNull( PendingJobs::get( 'j1' ) );
        $this->assertSame( 'faq', PendingJobs::get( 'j2' )['type'] ?? null );
    }
}
