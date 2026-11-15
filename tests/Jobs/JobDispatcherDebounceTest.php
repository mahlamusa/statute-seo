<?php
/**
 * Tests for JobDispatcher::debounce().
 *
 * @package StatuteSeo\Tests\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Jobs;

use Brain\Monkey;
use Brain\Monkey\Functions;
use Mockery;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Jobs\JobDispatcher;
use StatuteSeo\Jobs\OgImageRenderJob;

/**
 * Debouncing a job: the last call wins and the run is pushed back.
 *
 * @covers \StatuteSeo\Jobs\JobDispatcher::debounce
 * @since 1.0.0
 */
class JobDispatcherDebounceTest extends TestCase {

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
     * Pending actions are replaced by one at the delay, whatever the duplicate check would say.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_replaces_pending_actions_with_one_at_the_delay(): void {
        $order = array();
        Functions\expect( 'as_has_scheduled_action' )->never();
        Functions\expect( 'as_unschedule_all_actions' )
            ->once()
            ->with( 'statute_seo_og_image_render', array( 5, 0 ), 'statute-seo-ai' )
            ->andReturnUsing(
                function () use ( &$order ) {
                    $order[] = 'unschedule';
                }
            );
        $scheduled = array();
        Functions\expect( 'as_schedule_single_action' )
            ->once()
            ->andReturnUsing(
                function ( ...$args ) use ( &$order, &$scheduled ) {
                    $order[]   = 'schedule';
                    $scheduled = $args;
                    return 1;
                }
            );
        $before = time();

        JobDispatcher::debounce( new OgImageRenderJob( 5 ), 10 );

        $this->assertSame( array( 'unschedule', 'schedule' ), $order );
        $this->assertGreaterThanOrEqual( $before + 10, $scheduled[0] );
        $this->assertLessThanOrEqual( time() + 10, $scheduled[0] );
        $this->assertSame( 'statute_seo_og_image_render', $scheduled[1] );
        $this->assertSame( array( 5, 0 ), $scheduled[2] );
        $this->assertSame( 'statute-seo-ai', $scheduled[3] );
    }

    /**
     * A negative delay runs the job as soon as possible.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_a_negative_delay_is_not_in_the_past(): void {
        Functions\when( 'as_unschedule_all_actions' )->justReturn( null );
        $when = 0;
        Functions\when( 'as_schedule_single_action' )->alias(
            function ( $timestamp ) use ( &$when ) {
                $when = $timestamp;
                return 1;
            }
        );
        $before = time();

        JobDispatcher::debounce( new OgImageRenderJob( 5 ), -30 );

        $this->assertGreaterThanOrEqual( $before, $when );
    }
}
