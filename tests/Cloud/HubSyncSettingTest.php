<?php
/**
 * Tests for the Hub sync setting.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Cloud\Hub\HubSyncSetting;

/**
 * Covers the default, the stored value and the schema of Send daily site stats to the Hub.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Cloud\Hub\HubSyncSetting
 */
class HubSyncSettingTest extends TestCase {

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
     * The Hub sync is off when nothing is stored, so a connected site sends nothing until an administrator opts in.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_off_by_default(): void {
        Functions\when( 'get_option' )->justReturn( array() );

        $this->assertFalse( HubSyncSetting::is_enabled() );
    }

    /**
     * A stored on switch turns the Hub sync on, and a stored off switch keeps it off.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_follows_the_stored_value(): void {
        Functions\when( 'get_option' )->justReturn( array( 'hub' => array( 'send_daily_stats' => true ) ) );
        $this->assertTrue( HubSyncSetting::is_enabled() );

        Functions\when( 'get_option' )->justReturn( array( 'hub' => array( 'send_daily_stats' => false ) ) );
        $this->assertFalse( HubSyncSetting::is_enabled() );
    }

    /**
     * The schema declares one boolean switch, off by default, with the label the Connect notice names.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_schema_declares_the_switch(): void {
        $field = HubSyncSetting::schema()['fields']['send_daily_stats'];

        $this->assertSame( 'Send daily site stats to the Hub', $field['label'] );
        $this->assertSame( 'boolean', $field['type'] );
        $this->assertFalse( $field['default'] );
    }
}
