<?php
namespace SeoMaestro\Tests;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Functions;
use SeoMaestro\Settings;

/**
 * @covers \SeoMaestro\Settings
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
        $this->assertArrayHasKey( 'api', $defaults );
        $this->assertArrayHasKey( 'audit', $defaults );
        $this->assertArrayHasKey( 'optimization', $defaults );
        $this->assertArrayHasKey( 'titles', $defaults );
        $this->assertArrayHasKey( 'general', $defaults );
        $this->assertArrayHasKey( 'sitemap', $defaults );
        $this->assertArrayHasKey( 'modules', $defaults );
    }

    public function test_get_defaults_has_correct_api_defaults(): void {
        $defaults = Settings::get_defaults();
        $this->assertSame( '', $defaults['api']['openai_api_key'] );
        $this->assertSame( 'gpt-4o', $defaults['api']['openai_model'] );
        $this->assertSame( 10, $defaults['api']['rate_limit'] );
    }

    public function test_get_all_merges_stored_with_defaults(): void {
        Functions\when( 'get_option' )->justReturn( array(
            'api' => array( 'rate_limit' => 20 ),
        ) );

        $all = Settings::get_all();
        $this->assertSame( 20, $all['api']['rate_limit'] );
        // Default should still be present.
        $this->assertSame( 'gpt-4o', $all['api']['openai_model'] );
    }

    public function test_get_all_handles_non_array_stored_option(): void {
        Functions\when( 'get_option' )->justReturn( 'broken' );

        $all = Settings::get_all();
        $this->assertIsArray( $all );
        $this->assertArrayHasKey( 'api', $all );
    }

    public function test_get_returns_single_field_value(): void {
        Functions\when( 'get_option' )->justReturn( array(
            'api' => array( 'rate_limit' => 15 ),
        ) );

        $this->assertSame( 15, Settings::get( 'api', 'rate_limit' ) );
    }

    public function test_get_returns_default_for_missing_field(): void {
        Functions\when( 'get_option' )->justReturn( array() );

        $this->assertSame( 'fallback', Settings::get( 'api', 'nonexistent', 'fallback' ) );
    }

    public function test_get_nested_values_masks_password_fields(): void {
        Functions\when( 'get_option' )->justReturn( array(
            'api' => array( 'openai_api_key' => 'sk-secret-123' ),
        ) );

        $values = Settings::get_nested_values();
        $this->assertSame( Settings::MASK_PLACEHOLDER, $values['api']['openai_api_key'] );
    }

    public function test_get_nested_values_does_not_mask_empty_passwords(): void {
        Functions\when( 'get_option' )->justReturn( array(
            'api' => array( 'openai_api_key' => '' ),
        ) );

        $values = Settings::get_nested_values();
        $this->assertSame( '', $values['api']['openai_api_key'] );
    }

    public function test_update_from_nested_preserves_masked_password(): void {
        $stored = array(
            'api' => array( 'openai_api_key' => 'sk-real-key', 'rate_limit' => 10 ),
        );
        Functions\when( 'get_option' )->justReturn( $stored );

        $saved = null;
        Functions\expect( 'update_option' )->once()->andReturnUsing( function ( $key, $value ) use ( &$saved ) {
            $saved = $value;
            return true;
        } );

        Settings::update_from_nested( array(
            'api' => array(
                'openai_api_key' => Settings::MASK_PLACEHOLDER,
                'rate_limit'     => 20,
            ),
        ) );

        // Password should remain unchanged.
        $this->assertSame( 'sk-real-key', $saved['api']['openai_api_key'] );
        // Other field should update.
        $this->assertSame( 20, $saved['api']['rate_limit'] );
    }

    public function test_sanitize_field_boolean(): void {
        $field = array( 'type' => 'boolean', 'default' => false );
        $this->assertTrue( Settings::sanitize_field( 'test', 1, $field ) );
        $this->assertFalse( Settings::sanitize_field( 'test', 0, $field ) );
        $this->assertTrue( Settings::sanitize_field( 'test', 'yes', $field ) );
    }

    public function test_sanitize_field_integer(): void {
        $field = array( 'type' => 'integer', 'default' => 0 );
        $this->assertSame( 42, Settings::sanitize_field( 'test', '42', $field ) );
        $this->assertSame( 0, Settings::sanitize_field( 'test', 'abc', $field ) );
    }

    public function test_sanitize_field_multiselect(): void {
        $field = array( 'type' => 'multiselect', 'default' => array() );
        $result = Settings::sanitize_field( 'test', array( 'post', 'page' ), $field );
        $this->assertSame( array( 'post', 'page' ), $result );
    }

    public function test_sanitize_field_multiselect_from_string(): void {
        $field = array( 'type' => 'multiselect', 'default' => array() );
        $result = Settings::sanitize_field( 'test', 'post,page', $field );
        $this->assertSame( array( 'post', 'page' ), $result );
    }

    public function test_sanitize_field_select(): void {
        $field = array( 'type' => 'select', 'default' => '' );
        $this->assertSame( 'gpt-4o', Settings::sanitize_field( 'test', 'gpt-4o', $field ) );
    }

    public function test_sanitize_field_password(): void {
        $field = array( 'type' => 'password', 'default' => '' );
        $this->assertSame( 'sk-key', Settings::sanitize_field( 'test', 'sk-key', $field ) );
    }

    public function test_sanitize_field_string_default(): void {
        $field = array( 'type' => 'string', 'default' => '' );
        $this->assertSame( 'hello', Settings::sanitize_field( 'test', 'hello', $field ) );
    }

    public function test_get_group_returns_empty_for_unknown_group(): void {
        Functions\when( 'get_option' )->justReturn( array() );
        $this->assertSame( array(), Settings::get_group( 'nonexistent' ) );
    }
}
