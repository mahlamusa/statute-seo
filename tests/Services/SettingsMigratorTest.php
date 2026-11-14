<?php
/**
 * SettingsMigratorTest — guard the skip-non-empty rule and template conversion path.
 *
 * @package StatuteSeo\Tests
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Functions;
use StatuteSeo\Services\SettingsMigrator;
use StatuteSeo\Settings;

/**
 * SettingsMigrator test suite.
 *
 * @covers \StatuteSeo\Services\SettingsMigrator
 */
class SettingsMigratorTest extends TestCase {

    /**
     * Captured payloads passed to Settings::update_from_nested via the test stub.
     *
     * @since 1.0.0
     *
     * @var array<int, array<string, array<string, mixed>>>
     */
    private array $captured = array();

    /**
     * Map of "group.key" => current Statute SEO value seen by Settings::get.
     *
     * @since 1.0.0
     *
     * @var array<string, mixed>
     */
    private array $current_settings = array();

    /**
     * Set up Brain\\Monkey and the option stubs.
     *
     * @since 1.0.0
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        $this->captured         = array();
        $this->current_settings = array();

        // Replace Settings::get/update_from_nested with deterministic stubs by
        // mocking the underlying get_option / update_option layer.
        Functions\when( 'get_option' )->alias(
            function ( $name, $default_value = array() ) {
                if ( Settings::OPTION_KEY === $name ) {
                    $stored = array();
                    foreach ( $this->current_settings as $path => $value ) {
                        [ $group, $key ]          = explode( '.', $path );
                        $stored[ $group ]         = $stored[ $group ] ?? array();
                        $stored[ $group ][ $key ] = $value;
                    }
                    return $stored;
                }
                return $default_value;
            }
        );
        Functions\when( 'update_option' )->alias(
            function ( $name, $payload ) {
                if ( Settings::OPTION_KEY === $name && is_array( $payload ) ) {
                    // The payload is the whole stored option, so it replaces what was stored.
                    $this->captured[]       = $payload;
                    $this->current_settings = array();
                    foreach ( $payload as $group => $values ) {
                        if ( ! is_array( $values ) ) {
                            continue;
                        }
                        foreach ( $values as $key => $value ) {
                            $this->current_settings[ $group . '.' . $key ] = $value;
                        }
                    }
                }
                return true;
            }
        );
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'wp_kses_post' )->returnArg();
        Functions\when( 'esc_url_raw' )->returnArg();
        Functions\when( 'wp_unslash' )->returnArg();
        Functions\when( '__' )->returnArg();
    }

    /**
     * Tear down Brain\\Monkey and Mockery.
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
     * Skips entries with empty value.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_skips_entries_with_empty_value(): void {
        $written = SettingsMigrator::apply(
            'yoast',
            array(
                array(
                    'target_group' => 'titles',
                    'target_key'   => 'title_separator',
                    'value'        => '',
                ),
                array(
                    'target_group' => 'titles',
                    'target_key'   => 'homepage_title',
                    'value'        => null,
                ),
            )
        );
        $this->assertSame( 0, $written );
        $this->assertEmpty( $this->captured );
    }

    /**
     * Writes entry when target setting is empty.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_writes_entry_when_target_setting_is_empty(): void {
        $written = SettingsMigrator::apply(
            'yoast',
            array(
                array(
                    'target_group' => 'titles',
                    'target_key'   => 'title_separator',
                    'value'        => '|',
                ),
            )
        );
        $this->assertSame( 1, $written );
        $this->assertSame( '|', $this->current_settings['titles.title_separator'] );
    }

    /**
     * Skips entry when target already has value.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_skips_entry_when_target_already_has_value(): void {
        $this->current_settings['titles.title_separator'] = '-';

        $written = SettingsMigrator::apply(
            'yoast',
            array(
                array(
                    'target_group' => 'titles',
                    'target_key'   => 'title_separator',
                    'value'        => '|',
                ),
            )
        );
        $this->assertSame( 0, $written );
        $this->assertSame( '-', $this->current_settings['titles.title_separator'] );
    }

    /**
     * Converts template variables when is template flag set.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_converts_template_variables_when_is_template_flag_set(): void {
        $written = SettingsMigrator::apply(
            'yoast',
            array(
                array(
                    'target_group' => 'titles',
                    'target_key'   => 'post_title_template',
                    'value'        => '%%sitename%% %%sep%% %%title%%',
                    'is_template'  => true,
                ),
            )
        );
        $this->assertSame( 1, $written );
        $this->assertSame( '%sitename% %sep% %title%', $this->current_settings['titles.post_title_template'] );
    }

    /**
     * Dig navigates nested paths.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_dig_navigates_nested_paths(): void {
        $tree   = array( 'a' => array( 'b' => array( 'c' => 'hello' ) ) );
        $actual = SettingsMigrator::dig( $tree, 'a.b.c' );
        $this->assertSame( 'hello', $actual );
    }

    /**
     * Dig returns null for missing segments.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_dig_returns_null_for_missing_segments(): void {
        $tree   = array( 'a' => array( 'b' => array() ) );
        $actual = SettingsMigrator::dig( $tree, 'a.b.c' );
        $this->assertNull( $actual );
    }

    /**
     * An import never writes the modules group, so enabled and disabled modules stay as they are.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_never_writes_the_modules_group(): void {
        $written = SettingsMigrator::apply(
            'rankmath',
            array(
                SettingsMigrator::entry( 'modules', 'enabled', array( 'sitemap' ) ),
                SettingsMigrator::entry( 'modules', 'disabled', array( 'woocommerce' ) ),
            )
        );

        $this->assertSame( 0, $written );
        $this->assertEmpty( $this->captured );
    }

    /**
     * Entries for settings that are not in the Statute SEO schema are skipped.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_skips_entries_for_settings_not_in_the_schema(): void {
        $written = SettingsMigrator::apply(
            'surerank',
            array(
                SettingsMigrator::entry( 'general', 'open_graph_enabled', true ),
                SettingsMigrator::entry( 'sitemap', 'enabled', true ),
            )
        );

        $this->assertSame( 0, $written );
        $this->assertEmpty( $this->captured );
    }
    /**
     * Saving the settings (as onboarding does) still leaves untouched settings
     * open to an import, while the one setting the user changed is kept.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_import_after_onboarding_fills_settings_left_at_default(): void {
        $titles                    = Settings::get_defaults()['titles'];
        $titles['title_separator'] = '|';
        Settings::update_from_nested( array( 'titles' => $titles ) );

        $this->assertSame( array( 'titles.title_separator' => '|' ), $this->current_settings, 'Only the changed setting is stored.' );

        $written = SettingsMigrator::apply(
            'yoast',
            array(
                SettingsMigrator::entry( 'titles', 'title_separator', '~' ),
                SettingsMigrator::entry( 'titles', 'homepage_title', 'Imported home' ),
            )
        );

        $this->assertSame( 1, $written );
        $this->assertSame( '|', $this->current_settings['titles.title_separator'] );
        $this->assertSame( 'Imported home', $this->current_settings['titles.homepage_title'] );
    }

    /**
     * A setting the user switched off is a choice, so an import never turns it back on.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_never_overwrites_a_setting_the_user_switched_off(): void {
        Settings::update_from_nested( array( 'image_seo' => array( 'add_alt' => false ) ) );

        $written = SettingsMigrator::apply( 'surerank', array( SettingsMigrator::entry( 'image_seo', 'add_alt', true ) ) );

        $this->assertSame( 0, $written );
        $this->assertFalse( $this->current_settings['image_seo.add_alt'] );
    }

    /**
     * A setting the user emptied is a choice, so an import never fills it.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function test_never_overwrites_a_setting_the_user_emptied(): void {
        Settings::update_from_nested( array( 'titles' => array( 'title_separator' => '' ) ) );

        $written = SettingsMigrator::apply( 'yoast', array( SettingsMigrator::entry( 'titles', 'title_separator', '|' ) ) );

        $this->assertSame( 0, $written );
        $this->assertSame( '', $this->current_settings['titles.title_separator'] );
    }
}
