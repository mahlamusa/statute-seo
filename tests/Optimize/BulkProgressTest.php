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
use StatuteSeo\Cloud\ConnectionStamp;
use StatuteSeo\Cloud\PendingJobs;
use StatuteSeo\Optimize\BulkProgress;
use StatuteSeo\Tests\Cloud\FakeClaimDb;
use StatuteSeo\Tests\Cloud\StubsPendingJobs;

/**
 * Covers per-post bulk progress counting, failures, cancel, several
 * batches of one user tracked side by side, and batches dropped by a disconnect.
 *
 * @covers \StatuteSeo\Optimize\BulkProgress
 * @covers \StatuteSeo\Cloud\BatchReceipt
 * @since 1.0.0
 */
class BulkProgressTest extends TestCase {

    use StubsPendingJobs;

    /**
     * Post meta rows of the outcome key, keyed by post ID.
     *
     * @var array<int, array<int, mixed>>
     */
    private array $meta = array();

    /**
     * Set up Brain\Monkey and storage stubs.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $GLOBALS['wpdb'] = new FakeClaimDb(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Options table stand-in for the locks.
        Monkey\setUp();

        $this->meta = array();
        $this->stub_pending_jobs();

        Functions\when( 'current_time' )->justReturn( '2026-11-10 10:00:00' );
        Functions\when( 'update_meta_cache' )->justReturn( array() );
        Functions\when( 'add_post_meta' )->alias(
            function ( $id, $key, $value ) {
                $this->meta[ $id ][] = $value;
                return true;
            }
        );
        Functions\when( 'delete_post_meta' )->alias(
            function ( $id, $key, $value ) {
                $this->meta[ $id ] = array_values(
                    array_filter(
                        $this->meta[ $id ] ?? array(),
                        static function ( $row ) use ( $value ) {
                            return $row !== $value;
                        }
                    )
                );
                return true;
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            function ( $id ) {
                return $this->meta[ $id ] ?? array();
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
        unset( $GLOBALS['wpdb'] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Start a batch for user 3.
     *
     * @since 1.0.0
     *
     * @param BulkProgress $progress Tracker.
     * @param string       $batch_id Batch ID.
     * @param int[]        $post_ids Post IDs of the batch.
     * @param string       $kind     Batch kind.
     *
     * @return BulkProgress Tracker.
     */
    private function start( BulkProgress $progress, string $batch_id, array $post_ids, string $kind = BulkProgress::KIND_OPTIMIZE ): BulkProgress {
        $jobs = array();
        foreach ( $post_ids as $post_id ) {
            $jobs[] = array(
                'post_id' => $post_id,
                'job_id'  => 'j-' . $post_id,
            );
        }
        $progress->start(
            3,
            BatchReceipt::from_response(
                array(
                    'batch_id' => $batch_id,
                    'jobs'     => $jobs,
                ),
                $post_ids
            ),
            $kind
        );
        return $progress;
    }

    /**
     * Start a three-post batch for user 3.
     *
     * @since 1.0.0
     *
     * @return BulkProgress Tracker.
     */
    private function started(): BulkProgress {
        return $this->start( new BulkProgress(), 'b-1', array( 10, 11, 12 ) );
    }

    /**
     * Record a webhook outcome of a post in a batch.
     *
     * @since 1.0.0
     *
     * @param BulkProgress $progress Tracker.
     * @param string       $batch_id Batch ID.
     * @param int          $post_id  Post ID.
     * @param string       $outcome  Post outcome.
     *
     * @return void
     */
    private function record( BulkProgress $progress, string $batch_id, int $post_id, string $outcome = BulkProgress::COMPLETED ): void {
        $progress->record(
            array(
                'post_id'  => $post_id,
                'batch_id' => $batch_id,
            ),
            $outcome
        );
    }

    /**
     * Progress of one of user 3's batches.
     *
     * @since 1.0.0
     *
     * @param BulkProgress $progress Tracker.
     * @param string       $batch_id Batch ID.
     *
     * @return array<string, mixed>|null Progress, or null when the batch is not listed.
     */
    private function batch_status( BulkProgress $progress, string $batch_id ): ?array {
        foreach ( $progress->statuses( 3 ) as $status ) {
            if ( $status['batch_id'] === $batch_id ) {
                return $status;
            }
        }
        return null;
    }

    /**
     * The batches are kept as long as their jobs can still report back.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_batch_lasts_as_long_as_its_pending_jobs(): void {
        $progress = $this->started();
        $key      = BulkProgress::TRANSIENT_PREFIX . 3;

        $this->assertSame( PendingJobs::ttl(), $this->transient_expires[ $key ] );

        $this->clock = 3 * HOUR_IN_SECONDS;
        $progress->cancel( 3, 'b-1', 'Cancelled.', false );
        $this->assertSame( $this->clock + PendingJobs::ttl(), $this->transient_expires[ $key ] );
    }

    /**
     * Each webhook counts its own post; failures count as failed.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_counts_completed_and_failed_per_post(): void {
        $progress = $this->started();

        $this->assertSame(
            array(
                array(
                    'batch_id'       => 'b-1',
                    'kind'           => 'optimize',
                    'active'         => true,
                    'total'          => 3,
                    'completed'      => 0,
                    'content_kept'   => 0,
                    'failed'         => 0,
                    'review'         => 0,
                    'cancelled'      => false,
                    'cancel_message' => '',
                    'post_statuses'  => array(),
                ),
            ),
            $progress->statuses( 3 )
        );

        $this->record( $progress, 'b-1', 10 );
        $this->record( $progress, 'b-1', 11, BulkProgress::FAILED );
        $status = $this->batch_status( $progress, 'b-1' );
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

        // A post whose content was kept because it changed meanwhile ends its run without counting as optimized.
        $this->record( $progress, 'b-1', 12, BulkProgress::CONTENT_KEPT );
        $status = $this->batch_status( $progress, 'b-1' );
        $this->assertFalse( $status['active'] );
        $this->assertSame( 1, $status['completed'] );
        $this->assertSame( 1, $status['content_kept'] );
        $this->assertSame( 'content_kept', $status['post_statuses'][12] );
    }

    /**
     * A titles and descriptions batch counts posts waiting for review apart from saved ones, and ends once every post has an outcome.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_meta_batch_counts_posts_waiting_for_review(): void {
        $progress = $this->start( new BulkProgress(), 'm-1', array( 20, 21, 22 ), BulkProgress::KIND_META );
        $this->record( $progress, 'm-1', 20 );
        $this->record( $progress, 'm-1', 21, BulkProgress::REVIEW );

        $status = $this->batch_status( $progress, 'm-1' );
        $this->assertTrue( $status['active'] );
        $this->assertSame( 1, $status['completed'] );
        $this->assertSame( 1, $status['review'] );

        $this->record( $progress, 'm-1', 22, BulkProgress::FAILED );
        $status = $this->batch_status( $progress, 'm-1' );
        $this->assertFalse( $status['active'] );
        $this->assertSame( 'review', $status['post_statuses'][21] );
    }

    /**
     * Outcomes from another batch and jobs outside a batch are not counted.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_ignores_other_batches_and_single_jobs(): void {
        $this->meta[10] = array(
            array(
                'batch_id' => 'old',
                'status'   => 'completed',
                'at'       => time(),
            ),
        );
        $progress       = $this->started();

        $progress->record(
            array(
                'post_id' => 11,
                'type'    => 'optimize',
            ),
            BulkProgress::COMPLETED
        );

        $this->assertSame( 0, $this->batch_status( $progress, 'b-1' )['completed'] );
        $this->assertArrayNotHasKey( 11, $this->meta );
        $this->assertSame( array(), $progress->statuses( 99 ) );
    }

    /**
     * A batch started while another request writes the user's batches waits for it, so both batches are kept.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_batches_started_together_are_both_kept(): void {
        $db   = $GLOBALS['wpdb'];
        $name = BulkProgress::LOCK_PREFIX . '3';
        // Another request holds the lock while it records its own batch.
        $db->rows[ $name ] = time() . '-other';
        $attempts          = 0;
        $db->before_insert = function () use ( $db, $name, &$attempts ) {
            ++$attempts;
            if ( 2 === $attempts ) {
                $db->before_insert = null;
                unset( $db->rows[ $name ] );
                $this->start( new BulkProgress(), 'b-1', array( 10, 11 ) );
            }
        };

        $progress = $this->start( new BulkProgress(), 'b-2', array( 12 ), BulkProgress::KIND_META );

        $this->assertSame( array( 'b-1', 'b-2' ), array_column( $progress->statuses( 3 ), 'batch_id' ) );
        $this->assertSame( array( true, true ), array_column( $progress->statuses( 3 ), 'active' ) );
        $this->assertSame( array(), $db->rows, 'The lock is released.' );
    }

    /**
     * A cancel reads the batches again under the lock, past the copy this request cached before it asked Statute Cloud.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_cancel_drops_the_cached_batches_before_writing(): void {
        $progress = $this->started();
        $this->assertTrue( $progress->has( 3, 'b-1' ) );

        $dropped = array();
        Functions\when( 'wp_cache_delete' )->alias(
            static function ( $key, $group ) use ( &$dropped ) {
                $dropped[] = $group . ':' . $key;
                return true;
            }
        );
        $progress->cancel( 3, 'b-1', 'Cancelled.', false );

        $this->assertSame(
            array(
                'options:notoptions',
                'options:_transient_' . BulkProgress::TRANSIENT_PREFIX . '3',
                'options:_transient_timeout_' . BulkProgress::TRANSIENT_PREFIX . '3',
            ),
            $dropped
        );
    }

    /**
     * A lock on the user's batches left by a request that died is taken over, so a new batch is still recorded.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_a_stale_lock_does_not_block_a_new_batch(): void {
        $GLOBALS['wpdb']->rows[ BulkProgress::LOCK_PREFIX . '3' ] = ( time() - 60 ) . '-dead';

        $progress = $this->started();

        $this->assertSame( array( 'b-1' ), array_column( $progress->statuses( 3 ), 'batch_id' ) );
        $this->assertSame( array(), $GLOBALS['wpdb']->rows );
    }

    /**
     * A second batch is added next to the first; both progress on their own.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_a_second_batch_does_not_replace_the_first(): void {
        $progress = $this->started();
        $this->start( $progress, 'b-2', array( 12, 13 ), BulkProgress::KIND_META );

        $this->assertSame( array( 'b-1', 'b-2' ), array_column( $progress->statuses( 3 ), 'batch_id' ) );
        $this->assertSame( array( 'optimize', 'meta' ), array_column( $progress->statuses( 3 ), 'kind' ) );
        $this->assertSame(
            array(
                10 => 'j-10',
                11 => 'j-11',
                12 => 'j-12',
            ),
            $progress->jobs( 3, 'b-1' )
        );
        $this->assertSame(
            array(
                12 => 'j-12',
                13 => 'j-13',
            ),
            $progress->jobs( 3, 'b-2' )
        );

        // Post 12 is in both batches: each batch counts its own outcome.
        $this->record( $progress, 'b-1', 12 );
        $this->record( $progress, 'b-2', 12, BulkProgress::FAILED );
        $this->record( $progress, 'b-2', 13 );

        $first  = $this->batch_status( $progress, 'b-1' );
        $second = $this->batch_status( $progress, 'b-2' );
        $this->assertTrue( $first['active'] );
        $this->assertSame( 1, $first['completed'] );
        $this->assertSame( 0, $first['failed'] );
        $this->assertFalse( $second['active'] );
        $this->assertSame( 1, $second['completed'] );
        $this->assertSame( 1, $second['failed'] );
    }

    /**
     * Cancelling one batch leaves the other running.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_cancel_leaves_other_batches_running(): void {
        $progress = $this->started();
        $this->start( $progress, 'b-2', array( 20 ) );

        $this->assertTrue( $progress->cancel( 3, 'b-1', 'Cancelled.', false ) );

        $this->assertTrue( $this->batch_status( $progress, 'b-1' )['cancelled'] );
        $this->assertFalse( $this->batch_status( $progress, 'b-2' )['cancelled'] );
        $this->assertTrue( $this->batch_status( $progress, 'b-2' )['active'] );
        $this->assertFalse( $progress->cancel( 3, 'unknown', 'x', false ) );
        $this->assertFalse( $progress->cancel( 99, 'b-1', 'x', false ), 'Another user has no such batch.' );
    }

    /**
     * A batch older than a pending job drops off; the user's newer batches stay.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_expired_batch_drops_off_alone(): void {
        $progress = $this->started();
        $this->start( $progress, 'b-2', array( 20 ) );

        $key = BulkProgress::TRANSIENT_PREFIX . 3;
        $this->transients[ $key ]['b-1']['queued_at'] = time() - PendingJobs::ttl() - 1;

        $this->assertSame( array( 'b-2' ), array_column( $progress->statuses( 3 ), 'batch_id' ) );
        $this->assertFalse( $progress->has( 3, 'b-1' ) );
        $this->assertTrue( $progress->has( 3, 'b-2' ) );

        $this->start( $progress, 'b-3', array( 30 ) );
        $this->assertSame( array( 'b-2', 'b-3' ), array_keys( $this->transients[ $key ] ), 'The expired batch is not stored again.' );
    }

    /**
     * A stored value that is not a list of batches reads as no batches, and the next batch replaces it.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_value_of_another_shape_reads_as_no_batches(): void {
        $key                      = BulkProgress::TRANSIENT_PREFIX . 3;
        $this->transients[ $key ] = array(
            'kind'       => 'optimize',
            'batch_id'   => 'flat',
            'post_ids'   => array( 10 ),
            'jobs'       => array( 10 => 'j-10' ),
            'cancelled'  => false,
            'started_at' => '2026-11-10 10:00:00',
        );
        $progress                 = new BulkProgress();

        $this->assertSame( array(), $progress->statuses( 3 ) );
        $this->assertFalse( $progress->has( 3, 'flat' ) );

        $this->start( $progress, 'b-1', array( 11 ) );
        $this->assertSame( array( 'b-1' ), array_keys( $this->transients[ $key ] ) );
    }

    /**
     * A webhook drops outcome rows older than a pending job and keeps newer ones.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_record_drops_outdated_outcome_rows(): void {
        $recent         = array(
            'batch_id' => 'b-0',
            'status'   => 'completed',
            'at'       => time(),
        );
        $this->meta[10] = array(
            array(
                'batch_id' => 'stale',
                'status'   => 'completed',
                'at'       => time() - PendingJobs::ttl() - 1,
            ),
            $recent,
        );
        $progress       = $this->started();

        $this->record( $progress, 'b-1', 10 );

        $this->assertSame( array( 'b-0', 'b-1' ), array_column( $this->meta[10], 'batch_id' ) );
        $this->assertSame( $recent, $this->meta[10][0] );
    }

    /**
     * Pending jobs of the batch plus one unrelated job.
     *
     * @since 1.0.0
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
     * @since 1.0.0
     *
     * @return void
     */
    public function test_cancel_drops_batch_pending_jobs(): void {
        $progress = $this->started();
        $this->seed_pending_jobs();

        $this->assertTrue( $progress->has( 3, 'b-1' ) );
        $this->assertTrue( $progress->cancel( 3, 'b-1', 'Cancelled here only.', true ) );
        $this->assertSame( array( 'other' ), array_keys( $this->pending_jobs ) );

        $status = $this->batch_status( $progress, 'b-1' );
        $this->assertTrue( $status['cancelled'] );
        $this->assertFalse( $status['active'] );
        $this->assertSame( 'Cancelled here only.', $status['cancel_message'] );
        $this->assertFalse( $progress->cancel( 99, 'b-1', 'x', true ) );
        $this->assertFalse( $progress->has( 99, 'b-1' ) );
    }

    /**
     * After a cloud cancel the pending jobs stay, so results of running posts are still applied.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_cancel_keeps_pending_jobs_for_running_posts(): void {
        $progress = $this->started();
        $this->seed_pending_jobs();

        $this->assertTrue( $progress->cancel( 3, 'b-1', '2 queued posts cancelled and refunded.', false ) );
        $this->assertSame( array( 'j-10', 'j-11', 'other' ), array_keys( $this->pending_jobs ) );

        $progress->record( $this->pending_jobs['j-10'], BulkProgress::COMPLETED );
        $status = $this->batch_status( $progress, 'b-1' );
        $this->assertTrue( $status['cancelled'] );
        $this->assertSame( 1, $status['completed'] );
        $this->assertSame( '2 queued posts cancelled and refunded.', $status['cancel_message'] );
    }

    /**
     * A batch started before the site disconnected from Statute Cloud is no longer tracked.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_batch_from_before_a_disconnect_is_no_longer_tracked(): void {
        $progress = $this->started();

        ConnectionStamp::rotate();

        $this->assertSame( array(), $progress->statuses( 3 ) );
        $this->assertFalse( $progress->has( 3, 'b-1' ) );
    }

    /**
     * A user has batches recorded once one starts, and only that user.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_recorded_once_a_batch_starts(): void {
        $this->assertFalse( BulkProgress::recorded( 3 ) );

        $this->start( new BulkProgress(), 'b-1', array( 10 ) );

        $this->assertTrue( BulkProgress::recorded( 3 ) );
        $this->assertFalse( BulkProgress::recorded( 4 ) );
    }
}
