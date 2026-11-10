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
use StatuteSeo\Cloud\LatestPostJob;
use StatuteSeo\Cloud\PendingJobs;
use StatuteSeo\Optimize\OptimizeService;
use StatuteSeo\Services\BulkOptimizeService;
use StatuteSeo\Tests\Cloud\StubsPendingJobs;
use WP_Error;
use WP_Post;

/**
 * Covers the in-flight guard of single and bulk optimize.
 *
 * @covers \StatuteSeo\Optimize\OptimizeService
 * @covers \StatuteSeo\Services\BulkOptimizeService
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
}
