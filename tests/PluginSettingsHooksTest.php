<?php
/**
 * Tests for the settings option hooks on the plugin bootstrap.
 *
 * @package StatuteSeo\Tests
 * @since   1.0.0
 */

namespace StatuteSeo\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use StatuteSeo\Plugin;

/**
 * Checks that the option hooks read unstored settings as their defaults.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Plugin
 */
class PluginSettingsHooksTest extends TestCase {

    /**
     * Hooks passed to as_unschedule_all_actions.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    private array $unscheduled = array();

    /**
     * Hooks passed to as_schedule_recurring_action.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    private array $scheduled = array();

    /**
     * Stub WordPress and Action Scheduler functions.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->unscheduled = array();
        $this->scheduled   = array();

        Functions\when( '__' )->returnArg();
        Functions\when( 'as_has_scheduled_action' )->justReturn( false );
        Functions\when( 'as_unschedule_all_actions' )->alias(
            function ( $hook ) {
                $this->unscheduled[] = $hook;
            }
        );
        Functions\when( 'as_schedule_recurring_action' )->alias(
            function ( $timestamp, $interval, $hook ) {
                $this->scheduled[] = $hook;
                return 1;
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
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Build the plugin without running its bootstrap.
     *
     * @since 1.0.0
     *
     * @return Plugin
     */
    private function plugin(): Plugin {
        return ( new ReflectionClass( Plugin::class ) )->newInstanceWithoutConstructor();
    }

    /**
     * Switching off the broken-links scan, which is on by default and so
     * was never stored, unschedules the scan.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_switching_off_a_default_on_scan_unschedules_it(): void {
        $this->plugin()->on_settings_update( array(), array( 'broken_links' => array( 'enabled' => false ) ) );

        $this->assertSame( array( 'statute_seo_broken_links_scan' ), $this->unscheduled );
        $this->assertSame( array(), $this->scheduled );
    }

    /**
     * Saving the scan back to its default, which removes the stored off,
     * schedules the scan again.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_switching_the_scan_back_on_schedules_it(): void {
        $this->plugin()->on_settings_update( array( 'broken_links' => array( 'enabled' => false ) ), array( 'broken_links' => array() ) );

        $this->assertSame( array( 'statute_seo_broken_links_scan' ), $this->scheduled );
    }

    /**
     * Creating the empty option on activation schedules the default-on scan.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_adding_the_empty_option_schedules_the_default_on_scan(): void {
        $this->plugin()->on_settings_add( 'statute_seo_settings', array() );

        $this->assertSame( array( 'statute_seo_broken_links_scan' ), $this->scheduled );
    }
}
