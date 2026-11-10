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
use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\BatchReceipt;
use StatuteSeo\Optimize\BulkProgress;

/**
 * Covers per-post bulk progress counting, failures and cancel.
 *
 * @covers \StatuteSeo\Optimize\BulkProgress
 * @covers \StatuteSeo\Cloud\BatchReceipt
 */
class BulkProgressTest extends TestCase {

    /**
     * Transient store.
     *
     * @var array<string, mixed>
     */
    private array $transients = array();

    /**
     * Post meta store keyed by post ID.
     *
     * @var array<int, mixed>
     */
    private array $meta = array();

    /**
     * Options store.
     *
     * @var array<string, mixed>
     */
    private array $options = array();

    /**
     * Set up Brain\Monkey and storage stubs.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        $this->transients = array();
        $this->meta       = array();
        $this->options    = array();

        Functions\when( 'current_time' )->justReturn( '2026-11-10 10:00:00' );
        Functions\when( 'update_meta_cache' )->justReturn( array() );
        Functions\when( 'set_transient' )->alias(
            function ( $key, $value ) {
                $this->transients[ $key ] = $value;
                return true;
            }
        );
        Functions\when( 'get_transient' )->alias(
            function ( $key ) {
                return $this->transients[ $key ] ?? false;
            }
        );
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
        Functions\when( 'get_option' )->alias(
            function ( $key, $fallback = false ) {
                return $this->options[ $key ] ?? $fallback;
            }
        );
        Functions\when( 'update_option' )->alias(
            function ( $key, $value ) {
                $this->options[ $key ] = $value;
                return true;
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
                )
            )
        );
        return $progress;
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
                'active'        => true,
                'total'         => 3,
                'completed'     => 0,
                'failed'        => 0,
                'cancelled'     => false,
                'post_statuses' => array(),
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
     * Cancel stops the batch and drops only its pending jobs.
     *
     * @return void
     */
    public function test_cancel_drops_batch_pending_jobs(): void {
        $progress = $this->started();

        $this->options[ ApiClient::PENDING_JOBS_OPTION ] = array(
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

        $this->assertTrue( $progress->cancel( 3 ) );
        $this->assertSame( array( 'other' ), array_keys( $this->options[ ApiClient::PENDING_JOBS_OPTION ] ) );

        $status = $progress->status( 3 );
        $this->assertTrue( $status['cancelled'] );
        $this->assertFalse( $status['active'] );
        $this->assertFalse( $progress->cancel( 99 ) );
    }
}
