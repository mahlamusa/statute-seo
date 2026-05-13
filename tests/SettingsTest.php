<?php
namespace StatuteSeo\Tests;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Functions;
use StatuteSeo\Settings;

/**
 * @covers \StatuteSeo\Settings
 */
class SettingsTest extends TestCase {

    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( '__' )->returnArg();
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'sanitize_textarea_field' )->returnArg();
    }

    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_get_defaults_returns_nested_array_with_all_groups(): void {
        $defaults = Settings::get_defaults();
        $this->assertIsArray( $defaults );
        $this->assertArrayHasKey( 'optimization', $defaults );
        $this->assertArrayHasKey( 'titles', $defaults );
        $this->assertArrayHasKey( 'general', $defaults );
        $this->assertArrayHasKey( 'sitemap', $defaults );
        $this->assertArrayHasKey( 'modules', $defaults );
    }

    public function test_get_all_handles_non_array_stored_option(): void {
        Functions\when( 'get_option' )->justReturn( 'broken' );

        $all = Settings::get_all();
        $this->assertIsArray( $all );
        $this->assertArrayHasKey( 'optimization', $all );
    }

    public function test_get_returns_default_for_missing_field(): void {
        Functions\when( 'get_option' )->justReturn( array() );

        $this->assertSame( 'fallback', Settings::get( 'optimization', 'nonexistent', 'fallback' ) );
    }

    public function test_sanitize_field_boolean(): void {
        $field = array(
            'type'    => 'boolean',
            'default' => false,
        );
        $this->assertTrue( Settings::sanitize_field( 'test', 1, $field ) );
        $this->assertFalse( Settings::sanitize_field( 'test', 0, $field ) );
        $this->assertTrue( Settings::sanitize_field( 'test', 'yes', $field ) );
    }

    public function test_sanitize_field_integer(): void {
        $field = array(
            'type'    => 'integer',
            'default' => 0,
        );
        $this->assertSame( 42, Settings::sanitize_field( 'test', '42', $field ) );
        $this->assertSame( 0, Settings::sanitize_field( 'test', 'abc', $field ) );
    }

    public function test_sanitize_field_multiselect(): void {
        $field  = array(
            'type'    => 'multiselect',
            'default' => array(),
        );
        $result = Settings::sanitize_field( 'test', array( 'post', 'page' ), $field );
        $this->assertSame( array( 'post', 'page' ), $result );
    }

    public function test_sanitize_field_multiselect_from_string(): void {
        $field  = array(
            'type'    => 'multiselect',
            'default' => array(),
        );
        $result = Settings::sanitize_field( 'test', 'post,page', $field );
        $this->assertSame( array( 'post', 'page' ), $result );
    }

    public function test_sanitize_field_select(): void {
        $field = array(
            'type'    => 'select',
            'default' => '',
        );
        $this->assertSame( 'gpt-4o', Settings::sanitize_field( 'test', 'gpt-4o', $field ) );
    }

    public function test_sanitize_field_password(): void {
        $field = array(
            'type'    => 'password',
            'default' => '',
        );
        $this->assertSame( 'sk-key', Settings::sanitize_field( 'test', 'sk-key', $field ) );
    }

    public function test_sanitize_field_string_default(): void {
        $field = array(
            'type'    => 'string',
            'default' => '',
        );
        $this->assertSame( 'hello', Settings::sanitize_field( 'test', 'hello', $field ) );
    }

    public function test_get_group_returns_empty_for_unknown_group(): void {
        Functions\when( 'get_option' )->justReturn( array() );
        $this->assertSame( array(), Settings::get_group( 'nonexistent' ) );
    }

    public function test_get_for_export_returns_all_groups_when_filter_empty(): void {
        Functions\when( 'get_option' )->justReturn( array() );

        $exported = Settings::get_for_export( array() );
        $this->assertIsArray( $exported );
        $this->assertArrayHasKey( 'optimization', $exported );
        $this->assertArrayHasKey( 'titles', $exported );
    }

    public function test_get_for_export_filters_to_requested_groups(): void {
        Functions\when( 'get_option' )->justReturn( array() );

        $exported = Settings::get_for_export( array( 'optimization' ) );
        $this->assertSame( array( 'optimization' ), array_keys( $exported ) );
    }

    public function test_get_for_export_excludes_password_fields(): void {
        Functions\when( 'get_option' )->justReturn(
            array(
                'instant_indexing' => array(
                    'enabled' => true,
                    'api_key' => 'secret-value',
                ),
            )
        );

        $exported = Settings::get_for_export( array( 'instant_indexing' ) );
        $this->assertArrayHasKey( 'instant_indexing', $exported );
        $this->assertArrayNotHasKey( 'api_key', $exported['instant_indexing'] );
        $this->assertArrayHasKey( 'enabled', $exported['instant_indexing'] );
    }

    public function test_get_for_export_preserves_dynamic_non_schema_keys(): void {
        // The `titles` group stores dynamic pt_*/tax_* keys not declared in get_schema().
        // Export must include them — they hold per-post-type and per-taxonomy SEO config.
        Functions\when( 'get_option' )->justReturn(
            array(
                'titles' => array(
                    'title_separator'    => '|',
                    'pt_post_title'      => '%title% | %sitename%',
                    'tax_category_title' => '%category% | %sitename%',
                ),
            )
        );

        $exported = Settings::get_for_export( array( 'titles' ) );
        $this->assertSame( '|', $exported['titles']['title_separator'] );
        $this->assertSame( '%title% | %sitename%', $exported['titles']['pt_post_title'] );
        $this->assertSame( '%category% | %sitename%', $exported['titles']['tax_category_title'] );
    }
}
