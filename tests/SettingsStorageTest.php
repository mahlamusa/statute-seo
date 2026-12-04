<?php
/**
 * Tests for how settings values are stored.
 *
 * @package StatuteSeo\Tests
 * @since   1.0.0
 */

namespace StatuteSeo\Tests;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use ReflectionProperty;
use StatuteSeo\Frontend\LlmsTxtOutput;
use StatuteSeo\Settings;
use StatuteSeo\Sitemap\SitemapCache;

/**
 * Checks that only values that differ from the schema defaults are stored.
 *
 * @since 1.0.0
 *
 * @covers \StatuteSeo\Settings
 */
class SettingsStorageTest extends TestCase {

    /**
     * In-memory options table.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>
     */
    private array $options = array();

    /**
     * Stub the WordPress option functions with an in-memory store.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->options = array();

        Functions\when( '__' )->returnArg();
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'sanitize_textarea_field' )->returnArg();
        Functions\when( 'wp_kses_post' )->returnArg();
        Functions\when( 'delete_transient' )->justReturn( true );
        Functions\when( 'get_option' )->alias(
            function ( $name, $fallback = false ) {
                return array_key_exists( $name, $this->options ) ? $this->options[ $name ] : $fallback;
            }
        );
        Functions\when( 'update_option' )->alias(
            function ( $name, $value ) {
                $this->options[ $name ] = $value;
                return true;
            }
        );

        foreach ( array( SitemapCache::class, LlmsTxtOutput::class ) as $class ) {
            $flag = new ReflectionProperty( $class, 'invalidated' );
            $flag->setAccessible( true );
            $flag->setValue( null, false );
        }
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
     * Saving whole groups at their defaults, as onboarding and the Settings
     * page do, stores nothing for them.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_saving_defaults_stores_nothing(): void {
        $defaults = Settings::get_defaults();

        Settings::update_from_nested(
            array(
                'titles'    => $defaults['titles'],
                'general'   => $defaults['general'],
                'image_seo' => $defaults['image_seo'],
            )
        );

        $stored = $this->options[ Settings::OPTION_KEY ];
        $this->assertSame( array(), $stored['titles'] );
        $this->assertSame( array(), $stored['general'] );
        $this->assertSame( array(), $stored['image_seo'] );
    }

    /**
     * Values that differ from the default are stored, including off and empty.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_values_that_differ_from_the_default_are_stored(): void {
        Settings::update_from_nested(
            array(
                'titles'    => array(
                    'title_separator' => '',
                    'homepage_title'  => 'Home',
                ),
                'image_seo' => array( 'add_alt' => false ),
            )
        );

        $stored = $this->options[ Settings::OPTION_KEY ];
        $this->assertSame(
            array(
                'title_separator' => '',
                'homepage_title'  => 'Home',
            ),
            $stored['titles']
        );
        $this->assertSame( array( 'add_alt' => false ), $stored['image_seo'] );
    }

    /**
     * Saving a setting back to its default removes the stored value.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_saving_a_setting_back_to_default_removes_it(): void {
        $this->options[ Settings::OPTION_KEY ] = array(
            'titles' => array(
                'title_separator' => '|',
                'homepage_title'  => 'Home',
            ),
        );

        Settings::update_from_nested( array( 'titles' => array( 'title_separator' => '-' ) ) );

        $this->assertSame( array( 'homepage_title' => 'Home' ), $this->options[ Settings::OPTION_KEY ]['titles'] );
        $this->assertSame( '-', Settings::get( 'titles', 'title_separator' ) );
    }

    /**
     * The 404 log limit is saved within 10 to 100000, so clearing the field or saving 0 cannot switch pruning off.
     *
     * @since 1.0.0
     *
     * @dataProvider log_limit_cases
     *
     * @param mixed $sent   Value the 404 Monitor page sends.
     * @param int   $stored Value stored.
     *
     * @return void
     */
    public function test_the_404_log_limit_is_clamped( $sent, int $stored ): void {
        Settings::update_from_nested( array( '404_monitor' => array( 'log_limit' => $sent ) ) );

        $this->assertSame( $stored, Settings::get( '404_monitor', 'log_limit' ) );
    }

    /**
     * Log limits sent and the values stored for them.
     *
     * @since 1.0.0
     *
     * @return array<string, array{0: mixed, 1: int}> Cases.
     */
    public static function log_limit_cases(): array {
        return array(
            'zero'          => array( 0, 10 ),
            'cleared field' => array( '', 10 ),
            'below minimum' => array( 5, 10 ),
            'above maximum' => array( 999999, 100000 ),
            'in range'      => array( '2500', 2500 ),
        );
    }

    /**
     * A raw stored option is filled with the defaults for every unstored setting.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_merge_defaults_fills_unstored_settings(): void {
        $merged = Settings::merge_defaults( array( 'broken_links' => array( 'check_external' => true ) ) );

        $this->assertTrue( $merged['broken_links']['enabled'] );
        $this->assertTrue( $merged['broken_links']['check_external'] );
        $this->assertSame( Settings::get_defaults()['titles'], Settings::merge_defaults( 'broken' )['titles'] );
    }

    /**
     * On a fresh install internal link checks run, external link checks and the Hub sync stay off.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_fresh_install_keeps_external_requests_off(): void {
        $defaults = Settings::get_defaults();

        $this->assertTrue( $defaults['broken_links']['enabled'] );
        $this->assertFalse( $defaults['broken_links']['check_external'] );
        $this->assertFalse( $defaults['hub']['send_daily_stats'] );
        $this->assertFalse( Settings::get( 'broken_links', 'check_external' ) );
    }
}
