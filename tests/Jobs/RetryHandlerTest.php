<?php
/**
 * Tests for the handler that retries failed background jobs.
 *
 * @package StatuteSeo\Tests\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Jobs;

use ActionScheduler;
use Brain\Monkey;
use Brain\Monkey\Actions;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use StatuteSeo\Jobs\GenerateMetaOnPublishJob;
use StatuteSeo\Jobs\ImageAltContentJob;
use StatuteSeo\Jobs\JobDispatcher;
use StatuteSeo\Jobs\RetryHandler;

/**
 * RetryHandler test suite.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Jobs\RetryHandler
 */
class RetryHandlerTest extends TestCase {

    /**
     * Set up Brain\Monkey and the transient stubs the retry counter uses.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'wp_json_encode' )->alias( 'json_encode' );
        Functions\when( 'get_transient' )->justReturn( false );
        Functions\when( 'set_transient' )->justReturn( true );
        Functions\when( 'delete_transient' )->justReturn( true );
    }

    /**
     * Tear down Brain\Monkey and the stored actions.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function tearDown(): void {
        ActionScheduler::$actions = array();
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Store a failed action for the handler to look up.
     *
     * @since 1.0.0
     *
     * @param int    $action_id Action ID.
     * @param string $hook      Action hook.
     * @param string $group     Action group.
     *
     * @return void
     */
    private function store_action( int $action_id, string $hook, string $group ): void {
        ActionScheduler::$actions[ $action_id ] = new class( $hook, $group ) {
            /**
             * Action hook.
             *
             * @since 1.0.0
             *
             * @var string
             */
            private $hook;

            /**
             * Action group.
             *
             * @since 1.0.0
             *
             * @var string
             */
            private $group;

            /**
             * Build the action.
             *
             * @since 1.0.0
             *
             * @param string $hook  Action hook.
             * @param string $group Action group.
             */
            public function __construct( string $hook, string $group ) {
                $this->hook  = $hook;
                $this->group = $group;
            }

            /**
             * Action hook.
             *
             * @since 1.0.0
             *
             * @return string The hook.
             */
            public function get_hook() {
                return $this->hook;
            }

            /**
             * Action arguments.
             *
             * @since 1.0.0
             *
             * @return array Post or attachment ID and user ID.
             */
            public function get_args() {
                return array( 12, 5 );
            }

            /**
             * Action group.
             *
             * @since 1.0.0
             *
             * @return string The group.
             */
            public function get_group() {
                return $this->group;
            }
        };
    }

    /**
     * A failed publish-time titles and descriptions job is not sent again,
     * because the failure may come after Statute Cloud already charged for it.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_paid_publish_meta_job_is_never_retried(): void {
        $this->store_action( 7, GenerateMetaOnPublishJob::HOOK, JobDispatcher::GROUP_AI );
        $exception = new RuntimeException( 'failed after the cloud call' );

        $scheduled = array();
        Functions\when( 'as_schedule_single_action' )->alias(
            static function ( ...$args ) use ( &$scheduled ) {
                $scheduled[] = $args;
            }
        );
        Actions\expectDone( 'statute_seo_job_failed' )->once()->with( GenerateMetaOnPublishJob::HOOK, array( 12, 5 ), $exception );

        ( new RetryHandler() )->handle_failure( 7, $exception );

        $this->assertSame( array(), $scheduled );
        $this->assertSame( 1, did_action( 'statute_seo_job_failed' ) );
    }

    /**
     * A failed image alt fill job, which makes no cloud call, is retried.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_image_alt_fill_job_is_retried(): void {
        $this->store_action( 8, ( new ImageAltContentJob() )->get_hook(), JobDispatcher::GROUP_AI );

        Functions\expect( 'as_schedule_single_action' )->once()->andReturnUsing(
            function ( $timestamp, $hook, $args, $group ) {
                $this->assertSame( 'statute_seo_image_alt_fill_content', $hook );
                $this->assertSame( array( 12, 5 ), $args );
                $this->assertSame( JobDispatcher::GROUP_AI, $group );
                return 1;
            }
        );

        ( new RetryHandler() )->handle_failure( 8, new RuntimeException( 'failed' ) );
    }
}
