<?php
/**
 * Tests for the per-post optimize status.
 *
 * @package StatuteSeo\Tests\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Optimize;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\PendingJobs;
use StatuteSeo\Optimize\OptimizeStatus;

/**
 * Covers reading a post's optimize status, including a queued run whose result can no longer arrive.
 *
 * @covers \StatuteSeo\Optimize\OptimizeStatus
 * @covers \StatuteSeo\Cloud\PendingJobs::outlived
 */
class OptimizeStatusTest extends TestCase {

    /**
     * Post meta keyed by post ID, then meta key.
     *
     * @var array<int, array<string, mixed>>
     */
    private array $meta = array();

    /**
     * Set up Brain\Monkey with in-memory post meta.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        $this->meta = array();
        Functions\when( '__' )->returnArg();
        Functions\when( 'update_post_meta' )->alias(
            function ( $post_id, $key, $value ) {
                $this->meta[ $post_id ][ $key ] = $value;
                return true;
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            function ( $post_id, $key ) {
                return $this->meta[ $post_id ][ $key ] ?? '';
            }
        );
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
     * Store a status recorded the given number of seconds ago.
     *
     * @since 1.0.0
     *
     * @param string $status Status.
     * @param int    $age    Seconds since it was recorded.
     *
     * @return void
     */
    private function store( string $status, int $age ): void {
        $this->meta[5]['_statute_seo_optimize_status'] = array(
            'status'  => $status,
            'message' => '',
            'at'      => time() - $age,
        );
    }

    /**
     * A queued run within the pending-job lifetime is still queued.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_recent_queued_status_stays_queued(): void {
        OptimizeStatus::set( 5, OptimizeStatus::QUEUED );

        $status = OptimizeStatus::get( 5 );

        $this->assertSame( OptimizeStatus::QUEUED, $status['status'] );
        $this->assertSame( '', $status['message'] );
    }

    /**
     * A queued run older than the pending-job lifetime is reported as failed.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_queued_status_older_than_pending_job_lifetime_is_failed(): void {
        $this->store( OptimizeStatus::QUEUED, PendingJobs::ttl() + 1 );

        $status = OptimizeStatus::get( 5 );

        $this->assertSame( OptimizeStatus::FAILED, $status['status'] );
        $this->assertSame( 'No result arrived from Statute Cloud. Run it again.', $status['message'] );
    }

    /**
     * An old completed run is returned as stored.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_old_completed_status_is_unchanged(): void {
        $this->store( OptimizeStatus::COMPLETED, PendingJobs::ttl() + 1 );

        $this->assertSame( OptimizeStatus::COMPLETED, OptimizeStatus::get( 5 )['status'] );
    }

    /**
     * A post that was never optimized has no status.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_never_optimized_post_has_no_status(): void {
        $this->assertNull( OptimizeStatus::get( 5 ) );
    }
}
