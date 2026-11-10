<?php
/**
 * Tests for BulkProgress.
 *
 * @package StatuteSeo\Tests\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Optimize;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\BatchReceipt;
use StatuteSeo\Cloud\PendingJobs;
use StatuteSeo\Optimize\BulkProgress;
use StatuteSeo\Tests\Cloud\StubsPendingJobs;

/**
 * Covers per-post bulk progress counting, failures and cancel.
 *
 * @covers \StatuteSeo\Optimize\BulkProgress
 * @covers \StatuteSeo\Cloud\BatchReceipt
 */
class BulkProgressTest extends TestCase {

    use StubsPendingJobs;

    /**
     * Post meta store keyed by post ID.
     *
     * @var array<int, mixed>
     */
    private array $meta = array();

    /**
     * Set up Brain\Monkey and storage stubs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        $this->meta = array();
        $this->stub_pending_jobs();

        Functions\when( 'current_time' )->justReturn( '2026-11-10 10:00:00' );
        Functions\when( 'update_meta_cache' )->justReturn( array() );
        Functions\when( 'update_post_meta' )->alias(
            function ( $id, $key, $value ) {
                $this->meta[ $id ] = $value;
                return true;
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            function ( $id ) {
                return $this->meta[ $id ] ?? '';
            }
        );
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
     * Start a three-post batch for user 3.
     *
     * @return BulkProgress Tracker.
     */
    private function started(): BulkProgress {
        $progress = new BulkProgress();
        $progress->start(
            3,
            BatchReceipt::from_response(
                array(
                    'batch_id' => 'b-1',
                    'jobs'     => array(
                        array(
                            'post_id' => 10,
                            'job_id'  => 'j-10',
                        ),
                        array(
                            'post_id' => 11,
                            'job_id'  => 'j-11',
                        ),
                        array(
                            'post_id' => 12,
                            'job_id'  => 'j-12',
                        ),
                    ),
                ),
                array( 10, 11, 12 )
            ),
            BulkProgress::KIND_OPTIMIZE
        );
        return $progress;
    }

    /**
     * The batch is kept as long as its jobs can still report back.
     *
     * @return void
     */
    public function test_batch_lasts_as_long_as_its_pending_jobs(): void {
        $progress = $this->started();
        $key      = BulkProgress::TRANSIENT_PREFIX . 3;

        $this->assertSame( PendingJobs::ttl(), $this->transient_expires[ $key ] );

        $this->clock = 3 * HOUR_IN_SECONDS;
        $progress->cancel( 3, 'Cancelled.', false );
        $this->assertSame( $this->clock + PendingJobs::ttl(), $this->transient_expires[ $key ] );
    }

    /**
     * Each webhook counts its own post; failures count as failed.
     *
     * @return void
     */
    public function test_counts_completed_and_failed_per_post(): void {
        $progress = $this->started();

        $this->assertSame(
            array(
                'kind'           => 'optimize',
                'active'         => true,
                'total'          => 3,
                'completed'      => 0,
                'failed'         => 0,
                'cancelled'      => false,
                'cancel_message' => '',
                'post_statuses'  => array(),
            ),
            $progress->status( 3 )
        );

        $progress->record(
            array(
                'post_id'  => 10,
                'batch_id' => 'b-1',
            ),
            false
        );
        $progress->record(
            array(
                'post_id'  => 11,
                'batch_id' => 'b-1',
            ),
            true
        );
        $status = $progress->status( 3 );
        $this->assertTrue( $status['active'] );
        $this->assertSame( 1, $status['completed'] );
        $this->assertSame( 1, $status['failed'] );
        $this->assertSame(
            array(
                10 => 'completed',
                11 => 'failed',
            ),
            $status['post_statuses']
        );

        $progress->record(
            array(
                'post_id'  => 12,
                'batch_id' => 'b-1',
            ),
            false
        );
        $this->assertFalse( $progress->status( 3 )['active'] );
    }

    /**
     * Outcomes from an older batch and jobs outside a batch are not counted.
     *
     * @return void
     */
    public function test_ignores_other_batches_and_single_jobs(): void {
        $this->meta[10] = array(
            'batch_id' => 'old',
            'status'   => 'completed',
        );
        $progress       = $this->started();

        $progress->record(
            array(
                'post_id' => 11,
                'type'    => 'optimize',
            ),
            false
        );

        $status = $progress->status( 3 );
        $this->assertSame( 0, $status['completed'] );
        $this->assertArrayNotHasKey( 11, $this->meta );
        $this->assertNull( $progress->status( 99 ) );
    }

    /**
     * Pending jobs of the batch plus one unrelated job.
     *
     * @return void
     */
    private function seed_pending_jobs(): void {
        $this->pending_jobs = array(
            'j-10'  => array(
                'post_id'  => 10,
                'batch_id' => 'b-1',
            ),
            'j-11'  => array(
                'post_id'  => 11,
                'batch_id' => 'b-1',
            ),
            'other' => array(
                'post_id' => 5,
                'type'    => 'optimize',
            ),
        );
    }

    /**
     * Cancel without a cloud cancel stops the batch and drops only its pending jobs.
     *
     * @return void
     */
    public function test_cancel_drops_batch_pending_jobs(): void {
        $progress = $this->started();
        $this->seed_pending_jobs();

        $this->assertSame( 'b-1', $progress->batch_id( 3 ) );
        $this->assertTrue( $progress->cancel( 3, 'Cancelled here only.', true ) );
        $this->assertSame( array( 'other' ), array_keys( $this->pending_jobs ) );

        $status = $progress->status( 3 );
        $this->assertTrue( $status['cancelled'] );
        $this->assertFalse( $status['active'] );
        $this->assertSame( 'Cancelled here only.', $status['cancel_message'] );
        $this->assertFalse( $progress->cancel( 99, 'x', true ) );
        $this->assertNull( $progress->batch_id( 99 ) );
    }

    /**
     * After a cloud cancel the pending jobs stay, so results of running posts are still applied.
     *
     * @return void
     */
    public function test_cancel_keeps_pending_jobs_for_running_posts(): void {
        $progress = $this->started();
        $this->seed_pending_jobs();

        $this->assertTrue( $progress->cancel( 3, '2 queued posts cancelled and refunded.', false ) );
        $this->assertSame( array( 'j-10', 'j-11', 'other' ), array_keys( $this->pending_jobs ) );

        $progress->record( $this->pending_jobs['j-10'], false );
        $status = $progress->status( 3 );
        $this->assertTrue( $status['cancelled'] );
        $this->assertSame( 1, $status['completed'] );
        $this->assertSame( '2 queued posts cancelled and refunded.', $status['cancel_message'] );
    }
}
