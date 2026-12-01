<?php
/**
 * Tests for BulkCancelService.
 *
 * @package StatuteSeo\Tests\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\Account;
use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\BatchReceipt;
use StatuteSeo\Cloud\CredentialStore;
use StatuteSeo\Cloud\LatestPostJob;
use StatuteSeo\Cloud\OAuthClient;
use StatuteSeo\Cloud\PendingJobs;
use StatuteSeo\Optimize\BulkProgress;
use StatuteSeo\Optimize\OptimizeStatus;
use StatuteSeo\Services\BulkCancelService;
use StatuteSeo\Tests\Cloud\FakeClaimDb;
use StatuteSeo\Tests\Cloud\StubsPendingJobs;
use WP_Error;

/**
 * Covers the Statute Cloud batch cancel call, the 404 fallback for a cloud
 * without it, errors that leave the batch running, the messages, and the
 * optimize status of posts whose result will never arrive.
 *
 * @covers \StatuteSeo\Services\BulkCancelService
 * @covers \StatuteSeo\Cloud\ApiClient::cancel_batch
 * @covers \StatuteSeo\Optimize\BulkProgress
 * @covers \StatuteSeo\Optimize\OptimizeStatus
 * @since 1.0.0
 */
class BulkCancelServiceTest extends TestCase {

    use StubsPendingJobs;

    /**
     * Batch ID of user 3's batch started in setUp.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const BATCH = '7d1c6a52-5d3e-4f0e-9a51-2a3f1b9c0d11';

    /**
     * Requests sent to Statute Cloud: method and URL.
     *
     * @var array<int, array{method: string, url: string}>
     */
    private array $requests = array();

    /**
     * Response status the HTTP stub answers with.
     *
     * @var int
     */
    private int $status = 200;

    /**
     * Response body the HTTP stub answers with.
     *
     * @var string
     */
    private string $body = '{}';

    /**
     * Post meta keyed by post ID, then meta key.
     *
     * @var array<int, array<string, mixed>>
     */
    private array $meta = array();

    /**
     * Set up Brain\Monkey, HTTP and storage stubs, and a two-post batch for user 3.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        $GLOBALS['wpdb'] = new FakeClaimDb(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Options table stand-in for the locks.
        Monkey\setUp();

        $this->stub_pending_jobs();
        $this->requests = array();

        Functions\when( '__' )->returnArg();
        Functions\when( 'wp_remote_retrieve_header' )->justReturn( '' );
        Functions\when( '_n' )->alias(
            static function ( $single, $plural, $number ) {
                return 1 === $number ? $single : $plural;
            }
        );
        Functions\when( 'current_time' )->justReturn( '2026-11-11 10:00:00' );
        Functions\when( 'update_meta_cache' )->justReturn( array() );
        $this->meta = array();
        Functions\when( 'get_post_meta' )->alias(
            function ( $id, $key ) {
                return $this->meta[ (int) $id ][ $key ] ?? '';
            }
        );
        Functions\when( 'update_post_meta' )->alias(
            function ( $id, $key, $value ) {
                $this->meta[ (int) $id ][ $key ] = $value;
                return true;
            }
        );
        Functions\when( 'delete_post_meta' )->alias(
            function ( $id, $key ) {
                unset( $this->meta[ (int) $id ][ $key ] );
                return true;
            }
        );
        Functions\when( 'is_wp_error' )->alias(
            static function ( $thing ) {
                return $thing instanceof WP_Error;
            }
        );
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        Functions\when( 'wp_remote_request' )->alias(
            function ( $url, $args ) {
                $this->requests[] = array(
                    'method' => $args['method'],
                    'url'    => $url,
                );
                return array();
            }
        );
        Functions\when( 'wp_remote_retrieve_response_code' )->alias(
            function () {
                return $this->status;
            }
        );
        Functions\when( 'wp_remote_retrieve_body' )->alias(
            function () {
                return $this->body;
            }
        );

        ( new BulkProgress() )->start(
            3,
            BatchReceipt::from_response(
                array(
                    'batch_id' => self::BATCH,
                    'jobs'     => array(
                        array(
                            'post_id' => 10,
                            'job_id'  => 'j-10',
                        ),
                        array(
                            'post_id' => 11,
                            'job_id'  => 'j-11',
                        ),
                    ),
                ),
                array( 10, 11 )
            ),
            BulkProgress::KIND_OPTIMIZE
        );
        foreach ( array( 10, 11 ) as $post_id ) {
            PendingJobs::add(
                'j-' . $post_id,
                array(
                    'post_id'  => $post_id,
                    'type'     => 'optimize',
                    'batch_id' => self::BATCH,
                )
            );
        }
        LatestPostJob::remember( 10, 'optimize', 'j-10', 'h10' );
        LatestPostJob::remember( 11, 'optimize', 'j-11', 'h11' );
        OptimizeStatus::set( 10, OptimizeStatus::QUEUED );
        OptimizeStatus::set( 11, OptimizeStatus::QUEUED );
    }

    /**
     * Tear down Brain\Monkey and Mockery.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        unset( $GLOBALS['wpdb'] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.
        Monkey\tearDown();
        Mockery::close();
        parent::tearDown();
    }

    /**
     * A service whose client has a connected, unexpired account.
     *
     * @since 1.0.0
     *
     * @return BulkCancelService Service.
     */
    private function service(): BulkCancelService {
        $store = Mockery::mock( CredentialStore::class );
        $store->shouldReceive( 'get_account' )->andReturn(
            new Account( 'acc', 'a@b.test', 'pro', 'token', 'refresh', 'secret', time() + 3600 )
        );
        return new BulkCancelService( new ApiClient( $store, Mockery::mock( OAuthClient::class ) ) );
    }

    /**
     * Cancel calls the batch cancel endpoint, reports the refund and keeps pending jobs for running posts.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_cancel_calls_cloud_and_reports_refund(): void {
        $this->body = '{"batch_id":"7d1c6a52-5d3e-4f0e-9a51-2a3f1b9c0d11","cancelled":3,"running":1,"completed":0}';

        $result = $this->service()->cancel( 3, self::BATCH );

        $this->assertCount( 1, $this->requests );
        $this->assertSame( 'POST', $this->requests[0]['method'] );
        $this->assertStringEndsWith( '/v1/jobs/batches/7d1c6a52-5d3e-4f0e-9a51-2a3f1b9c0d11/cancel', $this->requests[0]['url'] );

        $message = '3 queued posts cancelled and refunded. 1 post still running: it will finish, use credits and its result will be applied.';
        $this->assertSame(
            array(
                'message'   => $message,
                'refunded'  => true,
                'cancelled' => 3,
                'running'   => 1,
            ),
            $result
        );
        $this->assertSame( array( 'j-10', 'j-11' ), array_keys( $this->pending_jobs ) );
        $this->assertNotNull( LatestPostJob::in_flight( 10, 'optimize' ), 'Without cancelled job IDs the records are left to expire.' );

        $status = ( new BulkProgress() )->statuses( 3 )[0];
        $this->assertTrue( $status['cancelled'] );
        $this->assertSame( $message, $status['cancel_message'] );
    }

    /**
     * Jobs Statute Cloud reports as cancelled are forgotten so their posts can be sent again; running jobs are kept.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_cancelled_job_ids_are_forgotten(): void {
        PendingJobs::add(
            'j-other',
            array(
                'post_id'  => 12,
                'type'     => 'optimize',
                'batch_id' => 'another-batch',
            )
        );
        LatestPostJob::remember( 12, 'optimize', 'j-other', 'h12' );
        $this->body = '{"cancelled":1,"running":1,"completed":0,"cancelled_job_ids":["j-10","j-other","unknown"]}';

        $this->service()->cancel( 3, self::BATCH );

        $this->assertSame( array( 'j-11', 'j-other' ), array_keys( $this->pending_jobs ) );
        $this->assertNull( LatestPostJob::get( 10, 'optimize' ) );
        $this->assertNull( LatestPostJob::in_flight( 10, 'optimize' ) );
        $this->assertSame( 'j-11', LatestPostJob::in_flight( 11, 'optimize' )['job_id'] ?? null );
        $this->assertSame( 'j-other', LatestPostJob::in_flight( 12, 'optimize' )['job_id'] ?? null, 'A job of another batch is never forgotten.' );
        $this->assertSame( OptimizeStatus::FAILED, OptimizeStatus::get( 10 )['status'] );
        $this->assertSame( 'The optimization was cancelled.', OptimizeStatus::get( 10 )['message'] );
        $this->assertSame( OptimizeStatus::QUEUED, OptimizeStatus::get( 11 )['status'], 'A running job still sends its result.' );
    }

    /**
     * A cancelled bulk titles and descriptions job is forgotten, so the post
     * is no longer in flight and the next bulk run can select it.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_cancelled_bulk_meta_job_frees_the_post(): void {
        PendingJobs::add(
            'j-20',
            array(
                'post_id'  => 20,
                'type'     => 'bulk_meta',
                'batch_id' => self::BATCH,
                'fields'   => array( 'title' ),
            )
        );
        LatestPostJob::remember( 20, 'bulk_meta', 'j-20', 'h20' );
        OptimizeStatus::set( 20, OptimizeStatus::QUEUED );
        $this->body = '{"cancelled":1,"running":0,"completed":0,"cancelled_job_ids":["j-20"]}';

        $this->service()->cancel( 3, self::BATCH );

        $this->assertSame( OptimizeStatus::QUEUED, OptimizeStatus::get( 20 )['status'], 'A titles and descriptions job never touches the optimize status.' );

        $this->assertArrayNotHasKey( 'j-20', $this->pending_jobs );
        $this->assertNull( LatestPostJob::get( 20, 'bulk_meta' ) );
        $this->assertNull( LatestPostJob::in_flight( 20, 'bulk_meta' ) );
    }

    /**
     * With nothing running the message only reports the refund.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_message_without_running_posts(): void {
        $this->body = '{"cancelled":1,"running":0,"completed":1}';

        $result = $this->service()->cancel( 3, self::BATCH );

        $this->assertSame( '1 queued post cancelled and refunded.', $result['message'] );
    }

    /**
     * A cloud without the cancel endpoint answers 404: cancel on this site only and say so.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_missing_endpoint_cancels_locally(): void {
        $this->status = 404;
        $this->body   = '{"message":"The route could not be found."}';

        $result = $this->service()->cancel( 3, self::BATCH );

        $this->assertFalse( $result['refunded'] );
        $this->assertStringStartsWith( 'Cancelled on this site only', $result['message'] );
        $this->assertSame( array(), $this->pending_jobs );
        $this->assertSame( OptimizeStatus::FAILED, OptimizeStatus::get( 10 )['status'] );
        $this->assertSame( OptimizeStatus::FAILED, OptimizeStatus::get( 11 )['status'] );

        $status = ( new BulkProgress() )->statuses( 3 )[0];
        $this->assertTrue( $status['cancelled'] );
        $this->assertSame( $result['message'], $status['cancel_message'] );
    }

    /**
     * A local-only cancel keeps the status of a post whose result already arrived.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_local_cancel_keeps_an_arrived_result(): void {
        unset( $this->pending_jobs['j-10'] );
        OptimizeStatus::set( 10, OptimizeStatus::COMPLETED );
        $this->status = 404;

        $this->service()->cancel( 3, self::BATCH );

        $this->assertSame( OptimizeStatus::COMPLETED, OptimizeStatus::get( 10 )['status'] );
        $this->assertSame( OptimizeStatus::FAILED, OptimizeStatus::get( 11 )['status'] );
    }

    /**
     * Any other error leaves the batch running so the user can retry.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_other_error_leaves_batch_running(): void {
        $this->status = 429;
        $this->body   = '{"error":{"code":"rate_limited","message":"Too many requests."}}';

        $result = $this->service()->cancel( 3, self::BATCH );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 2, count( $this->pending_jobs ) );
        $this->assertSame( OptimizeStatus::QUEUED, OptimizeStatus::get( 10 )['status'] );
        $this->assertFalse( ( new BulkProgress() )->statuses( 3 )[0]['cancelled'] );
    }

    /**
     * Another user's batch cannot be cancelled: nothing is sent.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_no_batch_returns_error(): void {
        $result = $this->service()->cancel( 99, self::BATCH );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'no_active_bulk', $result->get_error_code() );
        $this->assertSame( array(), $this->requests );
    }

    /**
     * Start a second batch for user 3 with one queued optimize post.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function start_second_batch(): void {
        ( new BulkProgress() )->start(
            3,
            BatchReceipt::from_response(
                array(
                    'batch_id' => 'second-batch',
                    'jobs'     => array(
                        array(
                            'post_id' => 30,
                            'job_id'  => 'j-30',
                        ),
                    ),
                ),
                array( 30 )
            ),
            BulkProgress::KIND_META
        );
        PendingJobs::add(
            'j-30',
            array(
                'post_id'  => 30,
                'type'     => 'bulk_meta',
                'batch_id' => 'second-batch',
            )
        );
        LatestPostJob::remember( 30, 'bulk_meta', 'j-30', 'h30' );
    }

    /**
     * Cancelling one of two batches cancels only that batch on Statute Cloud and here.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_cancel_reaches_only_the_chosen_batch(): void {
        $this->start_second_batch();
        $this->body = '{"cancelled":1,"running":0,"completed":0,"cancelled_job_ids":["j-30"]}';

        $result = $this->service()->cancel( 3, 'second-batch' );

        $this->assertTrue( $result['refunded'] );
        $this->assertCount( 1, $this->requests );
        $this->assertStringEndsWith( '/v1/jobs/batches/second-batch/cancel', $this->requests[0]['url'] );
        $this->assertSame( array( 'j-10', 'j-11' ), array_keys( $this->pending_jobs ) );
        $this->assertNull( LatestPostJob::in_flight( 30, 'bulk_meta' ) );
        $this->assertSame( OptimizeStatus::QUEUED, OptimizeStatus::get( 10 )['status'] );

        $statuses = ( new BulkProgress() )->statuses( 3 );
        $this->assertSame( array( self::BATCH, 'second-batch' ), array_column( $statuses, 'batch_id' ) );
        $this->assertTrue( $statuses[0]['active'], 'The other batch keeps running.' );
        $this->assertFalse( $statuses[0]['cancelled'] );
        $this->assertTrue( $statuses[1]['cancelled'] );
    }

    /**
     * A local-only cancel of one batch drops only that batch's pending jobs.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_local_cancel_leaves_the_other_batch(): void {
        $this->start_second_batch();
        $this->status = 404;

        $this->service()->cancel( 3, self::BATCH );

        $this->assertSame( array( 'j-30' ), array_keys( $this->pending_jobs ) );
        $this->assertTrue( ( new BulkProgress() )->statuses( 3 )[1]['active'] );
    }

    /**
     * A batch ID the user does not have, including another user's, sends nothing.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_unknown_batch_returns_error(): void {
        foreach ( array( 'unknown', '' ) as $batch_id ) {
            $result = $this->service()->cancel( 3, $batch_id );

            $this->assertInstanceOf( WP_Error::class, $result );
            $this->assertSame( 'no_active_bulk', $result->get_error_code() );
        }
        $this->assertSame( array(), $this->requests );
    }
}
