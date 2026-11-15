<?php
/**
 * Tests for OgImageRenderJob.
 *
 * @package StatuteSeo\Tests\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Jobs;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\OgImage\OgImageMediaImporter;
use StatuteSeo\Cloud\OgImage\OgImageService;
use StatuteSeo\Jobs\OgImageRenderJob;
use WP_Error;

/**
 * The free social image re-render job.
 *
 * @covers \StatuteSeo\Jobs\OgImageRenderJob
 * @since 1.0.0
 */
class OgImageRenderJobTest extends TestCase {

    /**
     * Post meta by post ID and key.
     *
     * @var array<int, array<string, mixed>>
     */
    private array $meta = array();

    /**
     * Status of post 5.
     *
     * @var string
     */
    private string $post_status = 'publish';

    /**
     * Scheduled single actions.
     *
     * @var array<int, array<int, mixed>>
     */
    private array $scheduled = array();

    /**
     * Stored options by name.
     *
     * @var array<string, mixed>
     */
    private array $options = array();

    /**
     * Transients by key.
     *
     * @var array<string, mixed>
     */
    private array $transients = array();

    /**
     * Set up Brain\Monkey, a generated Facebook image and the scheduler stubs.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->meta        = array(
            5  => array( '_statute_seo_facebook_image_id' => '40' ),
            40 => array( OgImageMediaImporter::SOURCE_META => 'https://api.statuteseo.com/v1/og/a.png' ),
        );
        $this->post_status = 'publish';
        $this->scheduled   = array();
        $this->options     = array();
        $this->transients  = array();

        Functions\when( '__' )->returnArg();
        Functions\when( 'get_post_status' )->alias(
            function () {
                return $this->post_status;
            }
        );
        Functions\when( 'get_post_meta' )->alias(
            function ( $id, $key ) {
                return $this->meta[ $id ][ $key ] ?? '';
            }
        );
        Functions\when( 'update_post_meta' )->alias(
            function ( $id, $key, $value ) {
                $this->meta[ $id ][ $key ] = $value;
                return true;
            }
        );
        Functions\when( 'get_option' )->alias(
            function ( $name, $fallback = false ) {
                return $this->options[ $name ] ?? $fallback;
            }
        );
        Functions\when( 'update_option' )->alias(
            function ( $name, $value ) {
                $this->options[ $name ] = $value;
                return true;
            }
        );
        Functions\when( 'get_transient' )->alias(
            function ( $key ) {
                return $this->transients[ $key ] ?? false;
            }
        );
        Functions\when( 'set_transient' )->alias(
            function ( $key, $value ) {
                $this->transients[ $key ] = $value;
                return true;
            }
        );
        Functions\when( 'delete_transient' )->alias(
            function ( $key ) {
                unset( $this->transients[ $key ] );
                return true;
            }
        );
        Functions\when( 'is_wp_error' )->alias(
            function ( $thing ) {
                return $thing instanceof WP_Error;
            }
        );
        Functions\when( 'as_has_scheduled_action' )->justReturn( false );
        Functions\when( 'as_schedule_single_action' )->alias(
            function ( ...$args ) {
                $this->scheduled[] = $args;
                return 1;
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
     * A job whose service is the given mock.
     *
     * @since 1.0.0
     *
     * @param OgImageService $service Service mock.
     *
     * @return OgImageRenderJob Job.
     */
    private function job( OgImageService $service ): OgImageRenderJob {
        return new class( $service ) extends OgImageRenderJob {

            /**
             * Service mock.
             *
             * @var OgImageService
             */
            private $mock;

            /**
             * Constructor.
             *
             * @param OgImageService $mock Service mock.
             */
            public function __construct( $mock ) {
                $this->mock = $mock;
            }

            /**
             * The service mock.
             *
             * @return OgImageService Service.
             */
            protected function service(): OgImageService {
                return $this->mock;
            }
        };
    }

    /**
     * A service mock; `check` answers the given render status.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed>|null $render What check() answers; null for no render.
     *
     * @return OgImageService|Mockery\MockInterface Service mock.
     */
    private function service( ?array $render = null ) {
        $service = Mockery::mock( OgImageService::class );
        $service->shouldReceive( 'check' )->with( 5 )->andReturn( $render );

        return $service;
    }

    /**
     * The job reports its arguments, group and hook.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_args_are_post_and_attempt(): void {
        $this->assertSame( array( 5, 3 ), ( new OgImageRenderJob( 5, 3 ) )->get_args() );
        $this->assertSame( 'statute-seo-ai', ( new OgImageRenderJob() )->get_group() );
        $this->assertSame( 'statute_seo_og_image_render', ( new OgImageRenderJob() )->get_hook() );
    }

    /**
     * A changed image is rendered once and a ready answer needs no check.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_renders_once_when_the_image_changed(): void {
        $service = $this->service();
        $service->shouldReceive( 'changed' )->once()->with( 5 )->andReturn( true );
        $service->shouldReceive( 'generate' )->once()->with( 5 )->andReturn( array( 'status' => 'ready' ) );

        $this->job( $service )->handle( 5, 0 );

        $this->assertSame( array(), $this->scheduled );
    }

    /**
     * A queued answer schedules the first status check.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_schedules_a_check_when_the_render_is_queued(): void {
        $service = $this->service();
        $service->shouldReceive( 'changed' )->once()->andReturn( true );
        $service->shouldReceive( 'generate' )->once()->with( 5 )->andReturn(
            array(
                'status'      => 'queued',
                'job_id'      => 'j1',
                'eta_seconds' => 5,
            )
        );
        $before = time();

        $this->job( $service )->handle( 5, 0 );

        $this->assertCount( 1, $this->scheduled );
        $this->assertGreaterThanOrEqual( $before + 15, $this->scheduled[0][0] );
        $this->assertLessThanOrEqual( time() + 15, $this->scheduled[0][0] );
        $this->assertSame( 'statute_seo_og_image_render', $this->scheduled[0][1] );
        $this->assertSame( array( 5, 1 ), $this->scheduled[0][2] );
        $this->assertSame( 'statute-seo-ai', $this->scheduled[0][3] );
    }

    /**
     * A long estimate pushes the check out to the estimate.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_a_long_estimate_delays_the_check(): void {
        $service = $this->service();
        $service->shouldReceive( 'changed' )->once()->andReturn( true );
        $service->shouldReceive( 'generate' )->once()->andReturn(
            array(
                'status'      => 'queued',
                'job_id'      => 'j1',
                'eta_seconds' => 60,
            )
        );
        $before = time();

        $this->job( $service )->handle( 5, 0 );

        $this->assertGreaterThanOrEqual( $before + 60, $this->scheduled[0][0] );
    }

    /**
     * Nothing is sent when nothing the image draws changed.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_does_not_render_when_nothing_changed(): void {
        $service = $this->service();
        $service->shouldReceive( 'changed' )->once()->with( 5 )->andReturn( false );
        $service->shouldNotReceive( 'generate' );

        $this->job( $service )->handle( 5, 0 );

        $this->assertSame( array(), $this->scheduled );
    }

    /**
     * An image the owner set is never replaced.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_does_not_render_over_a_manual_image(): void {
        $this->meta[40] = array();
        $service        = $this->service();
        $service->shouldNotReceive( 'changed' );
        $service->shouldNotReceive( 'generate' );

        $this->job( $service )->handle( 5, 0 );

        $this->assertSame( array(), $this->scheduled );
    }

    /**
     * A post that is not published is left alone, without even checking the render.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_does_nothing_for_a_post_that_is_not_published(): void {
        $this->post_status = 'draft';
        $service           = Mockery::mock( OgImageService::class );
        $service->shouldNotReceive( 'check' );
        $service->shouldNotReceive( 'generate' );

        $this->job( $service )->handle( 5, 0 );

        $this->assertSame( array(), $this->scheduled );
    }

    /**
     * A queued render is not asked for again; the job checks it later.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_a_queued_render_is_checked_again_later(): void {
        $service = $this->service( array( 'status' => 'queued' ) );
        $service->shouldNotReceive( 'changed' );
        $service->shouldNotReceive( 'generate' );
        $before = time();

        $this->job( $service )->handle( 5, 4 );

        $this->assertCount( 1, $this->scheduled );
        $this->assertGreaterThanOrEqual( $before + 15, $this->scheduled[0][0] );
        $this->assertSame( array( 5, 5 ), $this->scheduled[0][2] );
    }

    /**
     * The last check of a queued render leaves it to the webhook.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_no_check_is_scheduled_after_the_last_attempt(): void {
        $service = $this->service( array( 'status' => 'queued' ) );
        $service->shouldNotReceive( 'generate' );

        $this->job( $service )->handle( 5, 20 );

        $this->assertSame( array(), $this->scheduled );
    }

    /**
     * A render that completed before the check is not rendered again unless it changed.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_a_completed_render_is_not_checked_again(): void {
        $service = $this->service( array( 'status' => 'completed' ) );
        $service->shouldReceive( 'changed' )->once()->andReturn( false );
        $service->shouldNotReceive( 'generate' );

        $this->job( $service )->handle( 5, 2 );

        $this->assertSame( array(), $this->scheduled );
    }

    /**
     * A run that finds another run of the post working only checks again later.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_a_held_lock_schedules_a_check_without_rendering(): void {
        $this->transients['statute_seo_og_image_render_5'] = 1;
        $service = Mockery::mock( OgImageService::class );
        $service->shouldNotReceive( 'check' );
        $service->shouldNotReceive( 'generate' );

        $this->job( $service )->handle( 5, 0 );

        $this->assertCount( 1, $this->scheduled );
        $this->assertSame( array( 5, 1 ), $this->scheduled[0][2] );
        $this->assertSame( 1, $this->transients['statute_seo_og_image_render_5'], 'The other run keeps its lock.' );
    }

    /**
     * The lock is released when the run is over.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_the_lock_is_released_after_the_run(): void {
        $service = $this->service();
        $service->shouldReceive( 'changed' )->once()->andReturn( false );

        $this->job( $service )->handle( 5, 0 );

        $this->assertArrayNotHasKey( 'statute_seo_og_image_render_5', $this->transients );
    }

    /**
     * Statute Cloud being busy is retried after a minute and is not recorded as a failed render.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_too_many_pending_is_retried_after_a_minute(): void {
        $service = $this->service();
        $service->shouldReceive( 'changed' )->once()->andReturn( true );
        $service->shouldReceive( 'generate' )->once()->andReturn(
            new WP_Error(
                'api_error',
                'Busy',
                array(
                    'status' => 429,
                    'code'   => 'too_many_pending',
                )
            )
        );
        $before = time();

        $this->job( $service )->handle( 5, 0 );

        $this->assertCount( 1, $this->scheduled );
        $this->assertGreaterThanOrEqual( $before + 60, $this->scheduled[0][0] );
        $this->assertLessThanOrEqual( time() + 60, $this->scheduled[0][0] );
        $this->assertSame( array( 5, 1 ), $this->scheduled[0][2] );
        $this->assertArrayNotHasKey( '_statute_seo_social_image_status', $this->meta[5] );
    }

    /**
     * A refusal for good was recorded by the service, so the job only logs it.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_a_permanent_refusal_is_only_logged(): void {
        $service = $this->service();
        $service->shouldReceive( 'changed' )->once()->andReturn( true );
        $service->shouldReceive( 'generate' )->once()->andReturn(
            new WP_Error(
                'api_error',
                'Unsupported',
                array(
                    'status' => 422,
                    'code'   => 'unsupported_script',
                )
            )
        );

        $this->job( $service )->handle( 5, 0 );

        $this->assertArrayNotHasKey( '_statute_seo_social_image_status', $this->meta[5] );
        $this->assertSame( array(), $this->scheduled );
        $this->assertSame( 'Unsupported', $this->options['statute_seo_logs'][0]['data']['message'] );
    }

    /**
     * An error from Statute Cloud is recorded as a failed render and logged.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_a_cloud_error_marks_the_render_failed(): void {
        $service = $this->service();
        $service->shouldReceive( 'changed' )->once()->andReturn( true );
        $service->shouldReceive( 'generate' )->once()->andReturn( new WP_Error( 'api_error', 'Render failed' ) );

        $this->job( $service )->handle( 5, 0 );

        $status = $this->meta[5]['_statute_seo_social_image_status'];
        $this->assertSame( 'failed', $status['status'] );
        $this->assertSame( 'Render failed', $status['message'] );
        $this->assertSame( '', $status['hash'] );
        $this->assertSame( array(), $this->scheduled );
        $log = $this->options['statute_seo_logs'][0];
        $this->assertSame( 'cloud_job', $log['action'] );
        $this->assertSame( 'error', $log['status'] );
        $this->assertSame( 'og_image_render', $log['data']['type'] );
    }
}
