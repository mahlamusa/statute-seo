<?php
namespace StatuteSeo\Tests;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Functions;
use StatuteSeo\Abilities\AbilitiesSetting;
use StatuteSeo\Settings;

/**
 * Settings test suite.
 *
 * @covers \StatuteSeo\Settings
 */
class SettingsTest extends TestCase {

    /**
     * Set up Brain\Monkey and the sanitising functions.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( '__' )->returnArg();
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'sanitize_textarea_field' )->returnArg();
    }

    /**
     * Tear down Brain\Monkey.
     *
     * @return void
     */
    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    /**
     * Defaults are a nested array holding every settings group.
     *
     * @return void
     */
    public function test_get_defaults_returns_nested_array_with_all_groups(): void {
        $defaults = Settings::get_defaults();
        $this->assertIsArray( $defaults );
        $this->assertArrayHasKey( 'optimization', $defaults );
        $this->assertArrayHasKey( 'titles', $defaults );
        $this->assertArrayHasKey( 'general', $defaults );
        $this->assertArrayHasKey( 'sitemap', $defaults );
        $this->assertArrayHasKey( 'modules', $defaults );
    }

    /**
     * A stored option that is not an array still yields every group.
     *
     * @return void
     */
    public function test_get_all_handles_non_array_stored_option(): void {
        Functions\when( 'get_option' )->justReturn( 'broken' );

        $all = Settings::get_all();
        $this->assertIsArray( $all );
        $this->assertArrayHasKey( 'optimization', $all );
    }

    /**
     * An unknown field returns the given default.
     *
     * @return void
     */
    public function test_get_returns_default_for_missing_field(): void {
        Functions\when( 'get_option' )->justReturn( array() );

        $this->assertSame( 'fallback', Settings::get( 'optimization', 'nonexistent', 'fallback' ) );
    }

    /**
     * Boolean fields are cast to bool.
     *
     * @return void
     */
    public function test_sanitize_field_boolean(): void {
        $field = array(
            'type'    => 'boolean',
            'default' => false,
        );
        $this->assertTrue( Settings::sanitize_field( 'test', 1, $field ) );
        $this->assertFalse( Settings::sanitize_field( 'test', 0, $field ) );
        $this->assertTrue( Settings::sanitize_field( 'test', 'yes', $field ) );
    }

    /**
     * Integer fields are cast to int.
     *
     * @return void
     */
    public function test_sanitize_field_integer(): void {
        $field = array(
            'type'    => 'integer',
            'default' => 0,
        );
        $this->assertSame( 42, Settings::sanitize_field( 'test', '42', $field ) );
        $this->assertSame( 0, Settings::sanitize_field( 'test', 'abc', $field ) );
    }

    /**
     * Integer fields with a min and max are clamped on save, as the agent credit ceiling is on read.
     *
     * @return void
     */
    public function test_sanitize_field_integer_is_clamped_to_min_and_max(): void {
        $field = AbilitiesSetting::schema()['fields'][ AbilitiesSetting::MAX_CREDITS_PER_CALL ];

        $this->assertSame( 0, Settings::sanitize_field( 'test', '-5', $field ) );
        $this->assertSame( AbilitiesSetting::MAX_CEILING, Settings::sanitize_field( 'test', '999999999', $field ) );
        $this->assertSame( 75, Settings::sanitize_field( 'test', '75', $field ) );
        $this->assertSame(
            3,
            Settings::sanitize_field(
                'test',
                '1',
                array(
                    'type' => 'integer',
                    'min'  => 3,
                )
            )
        );
        $this->assertSame(
            9,
            Settings::sanitize_field(
                'test',
                '20',
                array(
                    'type' => 'integer',
                    'max'  => 9,
                )
            )
        );
    }

    /**
     * Multiselect fields keep an array of values.
     *
     * @return void
     */
    public function test_sanitize_field_multiselect(): void {
        $field  = array(
            'type'    => 'multiselect',
            'default' => array(),
        );
        $result = Settings::sanitize_field( 'test', array( 'post', 'page' ), $field );
        $this->assertSame( array( 'post', 'page' ), $result );
    }

    /**
     * Multiselect fields split a comma-separated string.
     *
     * @return void
     */
    public function test_sanitize_field_multiselect_from_string(): void {
        $field  = array(
            'type'    => 'multiselect',
            'default' => array(),
        );
        $result = Settings::sanitize_field( 'test', 'post,page', $field );
        $this->assertSame( array( 'post', 'page' ), $result );
    }

    /**
     * Select fields keep the chosen value.
     *
     * @return void
     */
    public function test_sanitize_field_select(): void {
        $field = array(
            'type'    => 'select',
            'default' => '',
        );
        $this->assertSame( 'gpt-4o', Settings::sanitize_field( 'test', 'gpt-4o', $field ) );
    }

    /**
     * Password fields keep the value.
     *
     * @return void
     */
    public function test_sanitize_field_password(): void {
        $field = array(
            'type'    => 'password',
            'default' => '',
        );
        $this->assertSame( 'sk-key', Settings::sanitize_field( 'test', 'sk-key', $field ) );
    }

    /**
     * String fields keep plain text.
     *
     * @return void
     */
    public function test_sanitize_field_string_default(): void {
        $field = array(
            'type'    => 'string',
            'default' => '',
        );
        $this->assertSame( 'hello', Settings::sanitize_field( 'test', 'hello', $field ) );
    }

    /**
     * Textarea fields keep their line breaks.
     *
     * @return void
     */
    public function test_sanitize_field_textarea_keeps_newlines(): void {
        Functions\when( 'sanitize_text_field' )->alias(
            function ( $value ) {
                return str_replace( "\n", ' ', $value );
            }
        );
        $field = array(
            'type'    => 'textarea',
            'default' => '',
        );
        $this->assertSame( "/wp-admin/\n/private/", Settings::sanitize_field( 'test', "/wp-admin/\n/private/", $field ) );
    }

    /**
     * Html fields keep post content markup.
     *
     * @return void
     */
    public function test_sanitize_field_html_keeps_markup(): void {
        Functions\when( 'sanitize_text_field' )->alias( 'strip_tags' );
        Functions\expect( 'wp_kses_post' )->once()->andReturnUsing(
            function ( $value ) {
                return $value;
            }
        );
        $field = array(
            'type'    => 'html',
            'default' => '',
        );
        $this->assertSame( '<p>Read <a href="%POSTLINK%">more</a></p>', Settings::sanitize_field( 'test', '<p>Read <a href="%POSTLINK%">more</a></p>', $field ) );
    }

    /**
     * The RSS snippets are html fields and the 404 exclude patterns are a textarea field.
     *
     * @return void
     */
    public function test_rss_snippets_and_404_exclude_patterns_field_types(): void {
        $schema = Settings::get_schema();

        $this->assertSame( 'html', $schema['general']['fields']['rss_before_content']['type'] );
        $this->assertSame( 'html', $schema['general']['fields']['rss_after_content']['type'] );
        $this->assertSame( 'textarea', $schema['404_monitor']['fields']['exclude_patterns']['type'] );
    }

    /**
     * An unknown group is empty.
     *
     * @return void
     */
    public function test_get_group_returns_empty_for_unknown_group(): void {
        Functions\when( 'get_option' )->justReturn( array() );
        $this->assertSame( array(), Settings::get_group( 'nonexistent' ) );
    }

    /**
     * Export returns every group when no groups are requested.
     *
     * @return void
     */
    public function test_get_for_export_returns_all_groups_when_filter_empty(): void {
        Functions\when( 'get_option' )->justReturn( array() );

        $exported = Settings::get_for_export( array() );
        $this->assertIsArray( $exported );
        $this->assertArrayHasKey( 'optimization', $exported );
        $this->assertArrayHasKey( 'titles', $exported );
    }

    /**
     * Export returns only the requested groups.
     *
     * @return void
     */
    public function test_get_for_export_filters_to_requested_groups(): void {
        Functions\when( 'get_option' )->justReturn( array() );

        $exported = Settings::get_for_export( array( 'optimization' ) );
        $this->assertSame( array( 'optimization' ), array_keys( $exported ) );
    }

    /**
     * Export leaves out password fields.
     *
     * @return void
     */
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

    /**
     * Export keeps keys that are not in the schema.
     *
     * @return void
     */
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
