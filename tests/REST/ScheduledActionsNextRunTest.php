<?php
/**
 * Tests for the next run and status the Scheduled Actions list returns.
 *
 * @package StatuteSeo\Tests\REST
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\REST;

use Brain\Monkey;
use Brain\Monkey\Functions;
use DateTime;
use DateTimeZone;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\REST\ScheduledActionsController;
use WP_REST_Request;

/**
 * The page reads next_run, which the endpoint did not send, and every action
 * showed as pending because action objects do not carry their status. Pending
 * actions must carry an ISO 8601 UTC next run and the status from the store,
 * and finished actions their last Action Scheduler log message as the result.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\REST\ScheduledActionsController
 */
class ScheduledActionsNextRunTest extends TestCase {

    /**
     * Set up Brain\Monkey.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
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
     * Build an action double scheduled at the given UTC time.
     *
     * @since 1.0.0
     *
     * @param string $utc Scheduled time in UTC, Y-m-d H:i:s.
     *
     * @return object Action double.
     */
    private function action( string $utc ) {
        $schedule = new class( new DateTime( $utc, new DateTimeZone( 'UTC' ) ) ) {

            /**
             * Scheduled time.
             *
             * @since 1.0.0
             *
             * @var DateTime
             */
            private $date;

            /**
             * Keep the scheduled time.
             *
             * @since 1.0.0
             *
             * @param DateTime $date Scheduled time.
             */
            public function __construct( DateTime $date ) {
                $this->date = $date;
            }

            /**
             * Scheduled time, like Action Scheduler schedules.
             *
             * @since 1.0.0
             *
             * @return DateTime Scheduled time.
             */
            public function get_date() {
                return $this->date;
            }
        };

        $action = Mockery::mock();
        $action->shouldReceive( 'get_schedule' )->andReturn( $schedule );
        $action->shouldReceive( 'get_args' )->andReturn( array() );

        return $action;
    }

    /**
     * Build an Action Scheduler log entry double.
     *
     * @since 1.0.0
     *
     * @param string $message Log message.
     *
     * @return object Log entry double.
     */
    private function log_entry( string $message ) {
        $entry = Mockery::mock();
        $entry->shouldReceive( 'get_message' )->andReturn( $message );

        return $entry;
    }

    /**
     * Pending actions carry their next run; finished actions carry their own status, no next run and their last log message.
     *
     * @runInSeparateProcess
     * @preserveGlobalState disabled
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_pending_actions_carry_next_run_and_store_status(): void {
        $store = Mockery::mock();
        $store->shouldReceive( 'get_status' )->with( 11 )->andReturn( 'pending' );
        $store->shouldReceive( 'get_status' )->with( 12 )->andReturn( 'complete' );
        $store_class = Mockery::mock( 'alias:\ActionScheduler_Store' );
        $store_class->shouldReceive( 'instance' )->andReturn( $store );

        // The alias double stands in for both the class and the logger it returns.
        $logger = Mockery::mock( 'alias:\ActionScheduler_Logger' );
        $logger->shouldReceive( 'get_logs' )->with( 12 )->andReturn(
            array(
                $this->log_entry( 'action created' ),
                $this->log_entry( 'action complete via WP Cron' ),
            )
        );
        $logger->shouldNotReceive( 'get_logs' )->with( 11 );
        $logger->shouldReceive( 'instance' )->andReturn( $logger );

        $pending  = $this->action( '2026-11-14 12:30:00' );
        $complete = $this->action( '2026-11-14 10:00:00' );
        Functions\when( 'as_get_scheduled_actions' )->alias(
            static function ( $args ) use ( $pending, $complete ) {
                return 'statute_seo_run_audit_post' === $args['hook'] ? array(
                    11 => $pending,
                    12 => $complete,
                ) : array();
            }
        );

        $request  = Mockery::mock( WP_REST_Request::class );
        $response = ( new ScheduledActionsController() )->get_actions( $request );
        $jobs     = array_column( $response->get_data()['jobs'], null, 'id' );

        $this->assertSame( 'pending', $jobs[11]['status'] );
        $this->assertSame( '2026-11-14T12:30:00+00:00', $jobs[11]['next_run'] );
        $this->assertSame( 'complete', $jobs[12]['status'] );
        $this->assertSame( '', $jobs[12]['next_run'] );
        $this->assertSame( '', $jobs[11]['last_result'] );
        $this->assertSame( 'action complete via WP Cron', $jobs[12]['last_result'] );
        $this->assertTrue( $jobs[11]['can_run'] );
    }
}
