<?php
/**
 * TemplateVariableConverterTest — verify competitor placeholder translation.
 *
 * @package StatuteSeo\Tests
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Services;

use PHPUnit\Framework\TestCase;
use StatuteSeo\Services\TemplateVariableConverter;

/**
 * @covers \StatuteSeo\Services\TemplateVariableConverter
 */
class TemplateVariableConverterTest extends TestCase {

    /**
     * @return void
     */
    public function test_yoast_converts_title_separator_and_sitename(): void {
        $result = TemplateVariableConverter::convert( '%%title%% %%sep%% %%sitename%%', 'yoast' );
        $this->assertSame( '%title% %sep% %sitename%', $result );
    }

    /**
     * @return void
     */
    public function test_yoast_converts_legacy_name_to_author(): void {
        $result = TemplateVariableConverter::convert( '%%name%% on %%sitename%%', 'yoast' );
        $this->assertSame( '%author% on %sitename%', $result );
    }

    /**
     * @return void
     */
    public function test_seopress_converts_sitetitle_to_sitename(): void {
        $result = TemplateVariableConverter::convert( '%%post_title%% %%sep%% %%sitetitle%%', 'seopress' );
        $this->assertSame( '%title% %sep% %sitename%', $result );
    }

    /**
     * @return void
     */
    public function test_rankmath_passes_existing_percent_syntax_through(): void {
        $result = TemplateVariableConverter::convert( '%title% %sep% %sitename%', 'rankmath' );
        $this->assertSame( '%title% %sep% %sitename%', $result );
    }

    /**
     * @return void
     */
    public function test_aioseo_converts_hash_tokens(): void {
        $result = TemplateVariableConverter::convert( '#post_title #separator_sa #site_title', 'aio' );
        $this->assertSame( '%title% %sep% %sitename%', $result );
    }

    /**
     * @return void
     */
    public function test_unknown_plugin_returns_input_unchanged(): void {
        $result = TemplateVariableConverter::convert( '%%title%%', 'unknown' );
        $this->assertSame( '%%title%%', $result );
    }

    /**
     * @return void
     */
    public function test_empty_template_returns_empty_string(): void {
        $result = TemplateVariableConverter::convert( '', 'yoast' );
        $this->assertSame( '', $result );
    }

    /**
     * @return void
     */
    public function test_yoast_unknown_token_passes_through(): void {
        $result = TemplateVariableConverter::convert( '%%title%% — %%not_a_real_token%%', 'yoast' );
        $this->assertSame( '%title% — %%not_a_real_token%%', $result );
    }
}
