<?php
/**
 * Tests for the bbPress title format defaults.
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
 * The bbPress forum and topic title defaults end with the separator and site
 * name, like the other title format defaults.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Settings
 */
class SettingsBbPressDefaultsTest extends TestCase {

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
        Functions\when( '__' )->returnArg();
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
     * Both title defaults end with the separator and the site name.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_forum_and_topic_title_defaults_end_with_site_name(): void {
        $defaults = Settings::get_defaults();

        $this->assertSame( '%forum_title% %sep% %sitename%', $defaults['bbpress']['forum_title'] );
        $this->assertSame( '%topic_title% %sep% %forum_title% %sep% %sitename%', $defaults['bbpress']['topic_title'] );
    }
}
