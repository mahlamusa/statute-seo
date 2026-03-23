<?php
namespace SeoMaestro\Tests\Utils;

use PHPUnit\Framework\TestCase;
use Brain\Monkey;
use Brain\Monkey\Functions;
use SeoMaestro\Utils\Sanitizer;

/**
 * @covers \SeoMaestro\Utils\Sanitizer
 */
class SanitizerTest extends TestCase {

    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'sanitize_text_field' )->returnArg();
        Functions\when( 'sanitize_textarea_field' )->returnArg();
    }

    protected function tearDown(): void {
        Monkey\tearDown();
        parent::tearDown();
    }

    public function test_title_truncates_at_60_characters(): void {
        $long_title = str_repeat( 'a', 80 );
        $result     = Sanitizer::title( $long_title );
        $this->assertSame( 60, mb_strlen( $result ) );
    }

    public function test_title_preserves_short_titles(): void {
        $short_title = 'Short Title';
        $this->assertSame( 'Short Title', Sanitizer::title( $short_title ) );
    }

    public function test_title_handles_empty_string(): void {
        $this->assertSame( '', Sanitizer::title( '' ) );
    }

    public function test_title_handles_exactly_60_chars(): void {
        $exact = str_repeat( 'b', 60 );
        $this->assertSame( $exact, Sanitizer::title( $exact ) );
    }

    public function test_meta_description_truncates_at_160_characters(): void {
        $long_desc = str_repeat( 'c', 200 );
        $result    = Sanitizer::meta_description( $long_desc );
        $this->assertSame( 160, mb_strlen( $result ) );
    }

    public function test_meta_description_preserves_short_descriptions(): void {
        $short = 'A valid meta description.';
        $this->assertSame( $short, Sanitizer::meta_description( $short ) );
    }

    public function test_meta_description_handles_empty_string(): void {
        $this->assertSame( '', Sanitizer::meta_description( '' ) );
    }

    public function test_focus_keywords_limits_to_5(): void {
        $keywords = array( 'one', 'two', 'three', 'four', 'five', 'six', 'seven' );
        $result   = Sanitizer::focus_keywords( $keywords );
        $this->assertCount( 5, $result );
    }

    public function test_focus_keywords_accepts_comma_separated_string(): void {
        $result = Sanitizer::focus_keywords( 'seo, optimization, wordpress' );
        $this->assertCount( 3, $result );
        $this->assertSame( 'seo', $result[0] );
    }

    public function test_focus_keywords_handles_empty_array(): void {
        $this->assertEmpty( Sanitizer::focus_keywords( array() ) );
    }

    public function test_focus_keywords_handles_empty_string(): void {
        // Empty string splits into one empty element which gets filtered by array_filter in some cases.
        $result = Sanitizer::focus_keywords( '' );
        $this->assertIsArray( $result );
    }

    public function test_title_max_constant_is_60(): void {
        $this->assertSame( 60, Sanitizer::TITLE_MAX );
    }

    public function test_meta_desc_max_constant_is_160(): void {
        $this->assertSame( 160, Sanitizer::META_DESC_MAX );
    }

    public function test_keywords_max_constant_is_5(): void {
        $this->assertSame( 5, Sanitizer::KEYWORDS_MAX );
    }
}
