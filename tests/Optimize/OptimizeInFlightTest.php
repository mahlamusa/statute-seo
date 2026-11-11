<?php
/**
 * Tests that an optimize job still running for a post is not paid for twice.
 *
 * @package StatuteSeo\Tests\Optimize
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Optimize;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\BatchReceipt;
use StatuteSeo\Cloud\LatestPostJob;
use StatuteSeo\Cloud\PendingJobs;
use StatuteSeo\Optimize\BulkProgress;
use StatuteSeo\Optimize\OptimizeService;
use StatuteSeo\Optimize\OptimizeStatus;
use StatuteSeo\Services\BulkOptimizeService;
use StatuteSeo\Tests\Cloud\StubsPendingJobs;
use WP_Error;
use WP_Post;

/**
 * Covers the in-flight guard of single and bulk optimize, and the queued
 * status a bulk run gives its posts, and that bulk runs started back to back
 * are both tracked.
 *
 * @covers \StatuteSeo\Optimize\OptimizeService
 * @covers \StatuteSeo\Services\BulkOptimizeService
 * @covers \StatuteSeo\Optimize\OptimizeStatus
 * @covers \StatuteSeo\Optimize\BulkProgress
 */
class OptimizeInFlightTest extends TestCase {

    use StubsPendingJobs;

    /**
     * Post meta keyed by post ID, then meta key.
     *
     * @var array<int, array<string, mixed>>
     */
    private array $meta = array();

    /**
     * Set up Brain\Monkey with in-memory post meta and transients.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();

        $this->meta = array();
        $this->stub_pending_jobs();

        Functions\when( '__' )->returnArg();
        Functions\when( 'current_user_can' )->justReturn( true );
        Functions\when( 'get_post' )->alias(
            static function ( $id ) {
                $post     = new WP_Post();
                $post->ID = (int) $id;
                return $post;
            }
        );
        Functions\when( 'update_post_meta' )->alias(
            function ( $id, $key, $value ) {
                $this->meta[ (int) $id ][ $key ] = $value;
                return true;
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            function ( $id, $key ) {
                return $this->meta[ (int) $id ][ $key ] ?? '';
            }
        );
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
     * Record a running optimize job for a post, as a submission does.
     *
     * @since 1.0.0
     *
     * @param int    $post_id Post ID.
     * @param string $job_id  Job ID.
     *
     * @return void
     */
    private function running_job( int $post_id, string $job_id ): void {
        PendingJobs::add(
            $job_id,
            array(
                'post_id' => $post_id,
                'type'    => 'optimize',
            )
        );
        LatestPostJob::remember( $post_id, 'optimize', $job_id, 'hash' );
    }

    /**
     * A second single optimize while the first runs returns the first job without a cloud call.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_single_optimize_returns_the_running_job(): void {
        $this->running_job( 5, 'job-1' );
        $post     = new WP_Post();
        $post->ID = 5;

        $receipt = ( new OptimizeService() )->queue_post( $post, array( 'basic' ) );

        $this->assertNotInstanceOf( WP_Error::class, $receipt );
        $this->assertSame( 'job-1', $receipt->job_id );
        $this->assertSame( 'queued', $receipt->status );
    }

    /**
     * A bulk run does not send a post whose optimize job still runs and reports it as in progress.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_bulk_optimize_skips_a_post_with_a_running_job(): void {
        $this->running_job( 5, 'job-1' );
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldNotReceive( 'bulk_optimize' );

        $result = ( new BulkOptimizeService( $api ) )->queue( array( 5 ), 3, array( 'basic' ) );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'no_valid_posts', $result->get_error_code() );
        $this->assertStringContainsString( 'already being optimized', $result->get_error_message() );
    }

    /**
     * A bulk run marks each post Statute Cloud queued as queued, so an editor
     * open on it watches the run; posts it did not send keep their status.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_bulk_optimize_marks_queued_posts_as_queued(): void {
        Functions\when( 'current_time' )->justReturn( '2026-11-11 10:00:00' );
        OptimizeStatus::set( 5, OptimizeStatus::COMPLETED );
        OptimizeStatus::set( 6, OptimizeStatus::FAILED, 'Old failure.' );
        $this->running_job( 7, 'job-7' );
        OptimizeStatus::set( 7, OptimizeStatus::COMPLETED );

        $optimizer = Mockery::mock( OptimizeService::class );
        $optimizer->shouldReceive( 'prepare' )->andReturn( array( 'post_id' => 1 ) );
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldReceive( 'bulk_optimize' )
            ->once()
            ->andReturn(
                new BatchReceipt(
                    'batch-1',
                    array(
                        5 => 'job-5',
                        6 => 'job-6',
                    ),
                    'queued'
                )
            );

        $result = ( new BulkOptimizeService( $api, $optimizer ) )->queue( array( 5, 6, 7 ), 3, array( 'basic' ) );

        $this->assertSame( 2, $result['queued'] );
        $this->assertSame( 1, $result['in_progress'] );
        $this->assertSame( OptimizeStatus::QUEUED, OptimizeStatus::get( 5 )['status'] );
        $this->assertSame( OptimizeStatus::QUEUED, OptimizeStatus::get( 6 )['status'] );
        $this->assertSame( '', OptimizeStatus::get( 6 )['message'] );
        $this->assertSame( OptimizeStatus::COMPLETED, OptimizeStatus::get( 7 )['status'], 'A post that was not sent keeps its status.' );
    }

    /**
     * A second bulk run is tracked next to the first instead of replacing it.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_bulk_optimize_runs_back_to_back_are_both_tracked(): void {
        Functions\when( 'current_time' )->justReturn( '2026-11-11 10:00:00' );
        Functions\when( 'update_meta_cache' )->justReturn( array() );

        $optimizer = Mockery::mock( OptimizeService::class );
        $optimizer->shouldReceive( 'prepare' )->andReturn( array( 'post_id' => 1 ) );
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldReceive( 'bulk_optimize' )
            ->twice()
            ->andReturn(
                new BatchReceipt( 'batch-1', array( 5 => 'job-5' ), 'queued' ),
                new BatchReceipt( 'batch-2', array( 6 => 'job-6' ), 'queued' )
            );
        $service = new BulkOptimizeService( $api, $optimizer );

        $service->queue( array( 5 ), 3, array( 'basic' ) );
        $service->queue( array( 6 ), 3, array( 'basic' ) );

        $statuses = ( new BulkProgress() )->statuses( 3 );
        $this->assertSame( array( 'batch-1', 'batch-2' ), array_column( $statuses, 'batch_id' ) );
        $this->assertSame( array( true, true ), array_column( $statuses, 'active' ) );
    }
}
