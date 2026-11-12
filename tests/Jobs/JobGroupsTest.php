<?php
/**
 * Tests that every background job runs in a group the plugin owns.
 *
 * @package StatuteSeo\Tests\Jobs
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Jobs;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use StatuteSeo\Jobs\JobDispatcher;
use StatuteSeo\Jobs\JobInterface;

/**
 * Job group registration test suite.
 *
 * Deactivation, uninstall and the retry handler only see jobs whose group is
 * listed in JobDispatcher::PLUGIN_GROUPS, so a job in any other group would
 * survive deactivation and uninstall.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Jobs\JobDispatcher
 */
class JobGroupsTest extends TestCase {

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
     * Every job class in the Jobs folder uses a group listed in PLUGIN_GROUPS.
     *
     * Jobs are built without their constructor because the group never
     * depends on constructor arguments.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_every_job_group_is_a_plugin_group(): void {
        $checked = 0;
        foreach ( glob( dirname( __DIR__, 2 ) . '/src/PHP/Jobs/*Job.php' ) as $file ) {
            $reflection = new ReflectionClass( 'StatuteSeo\\Jobs\\' . basename( $file, '.php' ) );
            if ( $reflection->isAbstract() || ! $reflection->implementsInterface( JobInterface::class ) ) {
                continue;
            }

            $group = $reflection->newInstanceWithoutConstructor()->get_group();
            $this->assertContains( $group, JobDispatcher::PLUGIN_GROUPS, $reflection->getShortName() . ' uses a group the plugin does not clear.' );
            ++$checked;
        }

        $this->assertGreaterThan( 0, $checked );
    }

    /**
     * Clearing the plugin groups clears the AI group, which holds the
     * publish-time titles and descriptions job and the image alt fill job.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_unschedule_all_plugin_groups_clears_the_ai_group(): void {
        $cleared = array();
        Functions\when( 'as_unschedule_all_actions' )->alias(
            static function ( $hook, $args, $group ) use ( &$cleared ) {
                $cleared[] = $group;
            }
        );

        JobDispatcher::unschedule_all_plugin_groups();

        $this->assertContains( JobDispatcher::GROUP_AI, $cleared );
    }
}
