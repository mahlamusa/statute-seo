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
use RuntimeException;
use StatuteSeo\Cloud\ApiClient;
use StatuteSeo\Cloud\BatchReceipt;
use StatuteSeo\Cloud\ConnectionStamp;
use StatuteSeo\Cloud\LatestPostJob;
use StatuteSeo\Cloud\PendingJobs;
use StatuteSeo\Cloud\PostJobClaims;
use StatuteSeo\Optimize\BulkProgress;
use StatuteSeo\Optimize\OptimizeService;
use StatuteSeo\Optimize\OptimizeStatus;
use StatuteSeo\Services\BulkOptimizeService;
use StatuteSeo\Tests\Cloud\FakeClaimDb;
use StatuteSeo\Tests\Cloud\StubsPendingJobs;
use WP_Error;
use WP_Post;

/**
 * Covers the in-flight guard of single and bulk optimize, and the queued
 * status a bulk run gives its posts, and that bulk runs started back to back
 * are both tracked, and that a disconnect frees posts whose job can no
 * longer finish.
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
        $GLOBALS['wpdb'] = new FakeClaimDb(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Options table stand-in for the locks.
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
        unset( $GLOBALS['wpdb'] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Database stand-in for the test.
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
     * While Statute Cloud is marked unreachable a bulk run sends nothing, and the message names no wait time.
     *
     * The flag can last only seconds after a failed token refresh, so the
     * message must not promise a duration.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_bulk_optimize_while_unreachable_names_no_wait_time(): void {
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( true );
        $api->shouldNotReceive( 'bulk_optimize' );

        $result = ( new BulkOptimizeService( $api ) )->queue( array( 5 ), 3, array( 'basic' ) );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'cloud_unreachable', $result->get_error_code() );
        $this->assertSame( ApiClient::unreachable_error()->get_error_message(), $result->get_error_message() );
        $this->assertStringNotContainsString( 'min', $result->get_error_message() );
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
     * A post another request is still sending is not sent again, is reported as in progress, and is not charged.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_bulk_optimize_skips_a_post_another_run_is_sending(): void {
        Functions\when( 'current_time' )->justReturn( '2026-11-11 10:00:00' );
        $other = new PostJobClaims( 'optimize' );
        $other->claim( 5 );

        $optimizer = Mockery::mock( OptimizeService::class );
        $optimizer->shouldReceive( 'prepare_stored' )->andReturnUsing(
            static function ( WP_Post $post ) {
                return array( 'post_id' => (int) $post->ID );
            }
        );
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldReceive( 'bulk_optimize' )
            ->once()
            ->with( array( array( 'post_id' => 6 ) ), Mockery::type( 'array' ), 3 )
            ->andReturn( new BatchReceipt( 'batch-1', array( 6 => 'job-6' ), 'queued' ) );

        $run = ( new BulkOptimizeService( $api, $optimizer ) )->queue_with_outcomes( array( 5, 6 ), 3, array( 'basic' ), false );

        $this->assertSame(
            array(
                5 => 'in_progress',
                6 => 'queued',
            ),
            $run['outcomes']
        );
        $this->assertSame( 1, $run['result']['in_progress'] );
        $this->assertSame( array( PostJobClaims::PREFIX . 'optimize_5' ), $this->held_locks(), 'Only the other request still holds a claim.' );
    }

    /**
     * A bulk run releases its claims whether Statute Cloud took the batch, refused it or the request threw.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_bulk_optimize_releases_its_claims_on_every_outcome(): void {
        Functions\when( 'current_time' )->justReturn( '2026-11-11 10:00:00' );
        $optimizer = Mockery::mock( OptimizeService::class );
        $optimizer->shouldReceive( 'prepare_stored' )->andReturn( array( 'post_id' => 5 ) );
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldReceive( 'bulk_optimize' )->andReturn(
            new BatchReceipt( 'batch-1', array( 5 => 'job-5' ), 'queued' ),
            new WP_Error( 'http_request_failed', 'Timed out.' )
        );
        $service = new BulkOptimizeService( $api, $optimizer );

        $service->queue( array( 5 ), 3, array( 'basic' ) );
        $this->assertSame( array(), $this->held_locks(), 'Released after the batch was queued.' );

        $this->assertInstanceOf( WP_Error::class, $service->queue( array( 6 ), 3, array( 'basic' ) ) );
        $this->assertSame( array(), $this->held_locks(), 'Released after a cloud error or timeout.' );

        $throwing = Mockery::mock( ApiClient::class );
        $throwing->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $throwing->shouldReceive( 'bulk_optimize' )->andThrow( new RuntimeException( 'Boom.' ) );
        try {
            ( new BulkOptimizeService( $throwing, $optimizer ) )->queue( array( 7 ), 3, array( 'basic' ) );
            $this->fail( 'The exception must reach the caller.' );
        } catch ( RuntimeException $e ) {
            $this->assertSame( array(), $this->held_locks(), 'Released when the request threw.' );
        }
    }

    /**
     * A single optimize of a post another request is still sending is refused as in progress, without a cloud call.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_single_optimize_refuses_a_post_another_request_is_sending(): void {
        $other = new PostJobClaims( 'optimize' );
        $other->claim( 5 );
        $post     = new WP_Post();
        $post->ID = 5;

        $result = ( new OptimizeService() )->queue_post( $post, array( 'basic' ) );

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( OptimizeService::IN_PROGRESS, $result->get_error_code() );
        $this->assertSame( array( 'status' => 409 ), $result->get_error_data() );
    }

    /**
     * Option names of the locks held in the options table stand-in.
     *
     * @since 1.0.0
     *
     * @return string[] Lock names.
     */
    private function held_locks(): array {
        return array_keys( $GLOBALS['wpdb']->rows );
    }

    /**
     * After a disconnect and reconnect, an optimize queued before it no longer
     * counts as running: the post is sent again and its old status reads failed.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_optimize_queued_before_a_disconnect_no_longer_blocks_the_post(): void {
        Functions\when( 'current_time' )->justReturn( '2026-11-11 10:00:00' );
        $this->running_job( 5, 'job-old' );
        OptimizeStatus::set( 5, OptimizeStatus::QUEUED );

        ConnectionStamp::rotate();

        $this->assertNull( LatestPostJob::in_flight( 5, 'optimize' ) );
        $this->assertSame( OptimizeStatus::FAILED, OptimizeStatus::get( 5 )['status'] );

        $optimizer = Mockery::mock( OptimizeService::class );
        $optimizer->shouldReceive( 'prepare_stored' )->andReturn( array( 'post_id' => 5 ) );
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldReceive( 'bulk_optimize' )
            ->once()
            ->andReturn( new BatchReceipt( 'batch-1', array( 5 => 'job-new' ), 'queued' ) );

        $result = ( new BulkOptimizeService( $api, $optimizer ) )->queue( array( 5 ), 3, array( 'basic' ) );

        $this->assertSame( 1, $result['queued'] );
        $this->assertSame( 0, $result['in_progress'] );
        $this->assertSame( OptimizeStatus::QUEUED, OptimizeStatus::get( 5 )['status'] );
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
        $optimizer->shouldReceive( 'prepare_stored' )->andReturn( array( 'post_id' => 1 ) );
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
        $this->assertSame( array( 'batch_id', 'queued', 'skipped', 'too_long', 'in_progress', 'not_audited' ), array_keys( $result ), 'The Posts list and REST answer keep their counts only.' );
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
        $optimizer->shouldReceive( 'prepare_stored' )->andReturn( array( 'post_id' => 1 ) );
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

    /**
     * A bulk run builds each request from the stored audit and never audits inline.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_bulk_optimize_uses_the_stored_audit(): void {
        $this->stub_bulk_run();
        $post_ids = range( 10, 59 );
        foreach ( $post_ids as $post_id ) {
            $this->meta[ $post_id ]['_statute_seo_audit_data'] = $this->failing_audit();
        }
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldReceive( 'bulk_optimize' )
            ->once()
            ->with( Mockery::on( static fn( $posts ) => 50 === count( $posts ) ), Mockery::type( 'array' ), 3 )
            ->andReturn( new BatchReceipt( 'batch-1', array( 10 => 'job-10' ), 'queued' ) );

        $result = ( new BulkOptimizeService( $api ) )->queue( $post_ids, 3, array( 'seo_title' ) );

        $this->assertSame( 1, $result['queued'] );
        $this->assertSame( 0, $result['not_audited'] );
    }

    /**
     * A post without a stored audit is not sent: it is counted as not audited and an audit is queued for it.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_bulk_optimize_reports_and_queues_unaudited_posts(): void {
        $this->stub_bulk_run();
        $queued = array();
        Functions\when( 'as_has_scheduled_action' )->justReturn( false );
        Functions\when( 'as_enqueue_async_action' )->alias(
            static function ( $hook, $args ) use ( &$queued ) {
                $queued[] = array( $hook, $args );
                return 1;
            }
        );
        $this->meta[5]['_statute_seo_audit_data'] = $this->failing_audit();
        $api                                      = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldReceive( 'bulk_optimize' )
            ->once()
            ->with( Mockery::on( static fn( $posts ) => array( 5 ) === array_column( $posts, 'post_id' ) ), Mockery::type( 'array' ), 3 )
            ->andReturn( new BatchReceipt( 'batch-1', array( 5 => 'job-5' ), 'queued' ) );

        $service = new BulkOptimizeService( $api );
        $run     = $service->queue_with_outcomes( array( 5, 6 ), 3, array( 'seo_title' ), false );
        $result  = $run['result'];

        $this->assertSame(
            array(
                'batch_id'    => 'batch-1',
                'queued'      => 1,
                'skipped'     => 0,
                'too_long'    => 0,
                'in_progress' => 0,
                'not_audited' => 1,
            ),
            $result,
            'The Posts list and REST answer keep their counts only.'
        );
        $this->assertSame(
            array(
                5 => 'queued',
                6 => 'not_audited',
            ),
            $run['outcomes']
        );
        $this->assertSame( array( array( 'statute_seo_run_audit_post', array( 6 ) ) ), $queued );
    }

    /**
     * A post the user cannot edit and a post with nothing to fix are told apart in the outcomes, not in the counts.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_bulk_optimize_outcomes_name_each_post(): void {
        $this->stub_bulk_run();
        Functions\when( 'current_user_can' )->alias(
            static function ( $cap, $id = 0 ): bool {
                return 7 !== $id;
            }
        );
        $this->meta[5]['_statute_seo_audit_data'] = $this->failing_audit();
        $this->meta[8]['_statute_seo_audit_data'] = (string) json_encode( array( 'criteria' => array() ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Test fixture outside WordPress.
        $api                                      = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldReceive( 'bulk_optimize' )->once()->andReturn( new BatchReceipt( 'batch-1', array( 5 => 'job-5' ), 'queued' ) );

        $service = new BulkOptimizeService( $api );
        $run     = $service->queue_with_outcomes( array( 7, 5, 8 ), 3, array( 'seo_title' ), false );
        $result  = $run['result'];

        $this->assertSame( 2, $result['skipped'] );
        $this->assertSame(
            array(
                7 => 'not_editable',
                5 => 'queued',
                8 => 'nothing_to_fix',
            ),
            $run['outcomes']
        );
    }

    /**
     * Only the first fifty selected posts are considered, as the scope modal previews and prices them.
     *
     * A post among the first fifty that is skipped does not pull in a post
     * beyond them, so the batch never holds a post the modal did not price.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_bulk_optimize_considers_only_the_first_fifty_posts(): void {
        $this->stub_bulk_run();
        $queued = array();
        Functions\when( 'as_has_scheduled_action' )->justReturn( false );
        Functions\when( 'as_enqueue_async_action' )->alias(
            static function ( $hook, $args ) use ( &$queued ) {
                $queued[] = $args[0];
                return 1;
            }
        );
        $post_ids = range( 10, 69 );
        foreach ( $post_ids as $post_id ) {
            if ( $post_id >= 15 ) {
                $this->meta[ $post_id ]['_statute_seo_audit_data'] = $this->failing_audit();
            }
        }
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldReceive( 'bulk_optimize' )
            ->once()
            ->with( Mockery::on( static fn( $posts ) => range( 15, 59 ) === array_column( $posts, 'post_id' ) ), Mockery::type( 'array' ), 3 )
            ->andReturn( new BatchReceipt( 'batch-1', array( 15 => 'job-15' ), 'queued' ) );

        $result = ( new BulkOptimizeService( $api ) )->queue( $post_ids, 3, array( 'seo_title' ) );

        $this->assertSame( 5, $result['not_audited'] );
        $this->assertSame( range( 10, 14 ), $queued );
    }

    /**
     * A bulk run where no post has a stored audit sends nothing and says an audit is on its way.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_bulk_optimize_of_only_unaudited_posts_explains_the_wait(): void {
        $this->stub_bulk_run();
        Functions\when( 'as_has_scheduled_action' )->justReturn( false );
        Functions\when( 'as_enqueue_async_action' )->justReturn( 1 );
        $api = Mockery::mock( ApiClient::class );
        $api->shouldReceive( 'is_cloud_unreachable' )->andReturn( false );
        $api->shouldNotReceive( 'bulk_optimize' );

        $service = new BulkOptimizeService( $api );
        $run     = $service->queue_with_outcomes( array( 5, 6 ), 3, array( 'seo_title' ), false );
        $result  = $run['result'];

        $this->assertInstanceOf( WP_Error::class, $result );
        $this->assertSame( 'no_valid_posts', $result->get_error_code() );
        $this->assertStringContainsString( 'no SEO audit yet', $result->get_error_message() );
        $this->assertSame(
            array(
                5 => 'not_audited',
                6 => 'not_audited',
            ),
            $run['outcomes'],
            'A run with nothing to send still names each post.'
        );
    }

    /**
     * Stub what building an optimize request needs, and fail on any HTTP request or database query.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private function stub_bulk_run(): void {
        Functions\when( 'get_post' )->alias(
            static function ( $id ) {
                return new WP_Post(
                    (object) array(
                        'ID'           => (int) $id,
                        'post_type'    => 'post',
                        'post_title'   => 'Post ' . $id,
                        'post_content' => '<p>Text of post ' . $id . '.</p>',
                    )
                );
            }
        );
        Functions\when( 'get_locale' )->justReturn( 'en_US' );
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'has_blocks' )->justReturn( false );
        Functions\when( 'wpautop' )->returnArg();
        Functions\when( 'get_permalink' )->justReturn( 'https://example.test/post/' );
        Functions\when( 'current_time' )->justReturn( '2026-11-11 10:00:00' );
        Functions\when( 'is_wp_error' )->alias(
            static function ( $thing ) {
                return $thing instanceof WP_Error;
            }
        );
        foreach ( array( 'wp_remote_get', 'wp_remote_head', 'wp_remote_request', 'wp_safe_remote_get', 'wp_safe_remote_head' ) as $http ) {
            Functions\expect( $http )->never();
        }
        $GLOBALS['wpdb'] = new FakeClaimDb(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Lock queries only; any other database query fails the test.
    }

    /**
     * Stored audit JSON with a failing SEO title check.
     *
     * @since 1.0.0
     *
     * @return string Meta value.
     */
    private function failing_audit(): string {
        return (string) json_encode( // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Test fixture outside WordPress.
            array(
                'criteria' => array(
                    'basic_seo' => array(
                        array(
                            'id'     => 'seo_title_length',
                            'status' => 'fail',
                        ),
                    ),
                ),
            )
        );
    }
}
