<?php
/**
 * Tests for the settings sections shown in the Settings sub-nav.
 *
 * @package StatuteSeo\Tests
 * @since   1.0.0
 */

namespace StatuteSeo\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Settings;

/**
 * Pins which settings sections are gated, and that retired settings stay gone.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Settings
 */
class SettingsNavMetadataTest extends TestCase {

    /**
     * Set up Brain Monkey and the translation stub.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( '__' )->returnArg();
    }

    /**
     * Tear down Brain Monkey.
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
     * Broken Link Detection, Search Console and Email Reports have no module,
     * so they are listed under Tools without a module gate.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_tools_sections_without_a_module_are_not_module_gated(): void {
        $metadata = Settings::get_nav_metadata();

        foreach ( array( 'broken_links', 'search_console', 'email_reports' ) as $group_id ) {
            $this->assertSame( 'tools', $metadata[ $group_id ]['nav_group'], $group_id );
            $this->assertArrayNotHasKey( 'gated_by_module', $metadata[ $group_id ], $group_id );
        }
    }

    /**
     * The retired optimization toggles have no defaults any more.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_retired_optimization_settings_are_gone(): void {
        $defaults = Settings::get_defaults();

        $this->assertArrayNotHasKey( 'auto_apply', $defaults['optimization'] );
        $this->assertArrayNotHasKey( 'geo_targeting', $defaults['optimization'] );
        $this->assertArrayHasKey( 'post_types', $defaults['optimization'] );
    }
}
