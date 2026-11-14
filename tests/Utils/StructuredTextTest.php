<?php
/**
 * Tests for StructuredText.
 *
 * @package StatuteSeo\Tests\Utils
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Utils;

use Brain\Monkey;
use Brain\Monkey\Functions;
use PHPUnit\Framework\TestCase;
use StatuteSeo\Utils\StructuredText;

/**
 * Covers plain text that keeps paragraphs and headings.
 *
 * @covers \StatuteSeo\Utils\StructuredText
 */
class StructuredTextTest extends TestCase {

    /**
     * Stub wp_strip_all_tags the way WordPress behaves without removing line breaks.
     *
     * @return void
     */
    protected function setUp(): void {
        parent::setUp();
        Monkey\setUp();
        Functions\when( 'wp_strip_all_tags' )->alias(
            static function ( $text ) {
                return trim( strip_tags( (string) preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $text ) ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- stands in for wp_strip_all_tags().
            }
        );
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
     * Paragraphs are separated by a blank line and headings are marked by level.
     *
     * @return void
     */
    public function test_keeps_paragraphs_and_marks_headings(): void {
        $html = "<h2 class=\"wp-block-heading\">First part</h2>\n<p>One  sentence.\n Another.</p>\n\n<p>Second <strong>paragraph</strong>.</p><h3>Detail</h3><ul><li>Item one</li><li>Item two</li></ul>";

        $this->assertSame(
            "## First part\n\nOne sentence. Another.\n\nSecond paragraph.\n\n### Detail\n\nItem one\n\nItem two",
            StructuredText::from_html( $html )
        );
    }

    /**
     * Classic editor content without paragraph tags keeps its blank-line paragraphs.
     *
     * @return void
     */
    public function test_keeps_blank_line_paragraphs_without_tags(): void {
        $this->assertSame( "First paragraph.\n\nSecond paragraph.", StructuredText::from_html( "First paragraph.\r\n\r\nSecond paragraph." ) );
    }

    /**
     * A line break stays inside its paragraph, and entities and non-breaking spaces become plain spaces.
     *
     * @return void
     */
    public function test_line_breaks_and_entities_stay_in_the_paragraph(): void {
        $this->assertSame(
            'Line one Line two & three four',
            StructuredText::from_html( '<p>Line one<br />Line two &amp; three&nbsp;four</p>' )
        );
    }

    /**
     * Scripts, styles and empty blocks leave no text.
     *
     * @return void
     */
    public function test_drops_scripts_and_empty_blocks(): void {
        $this->assertSame( 'Text.', StructuredText::from_html( '<p></p><script>var a = 1;</script><p>Text.</p><style>p{}</style><div> </div>' ) );
        $this->assertSame( '', StructuredText::from_html( '<p> </p>' ) );
    }

    /**
     * A heading the regular expression engine gives up on keeps the post text instead of emptying it.
     *
     * Hitting the backtrack limit on a very long post with an unclosed
     * heading must not make the post read as having no content.
     *
     * @return void
     */
    public function test_keeps_the_text_when_the_heading_pattern_hits_the_backtrack_limit(): void {
        $limit = ini_get( 'pcre.backtrack_limit' );
        $jit   = ini_get( 'pcre.jit' );
        ini_set( 'pcre.backtrack_limit', '100' ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- forces the limit the test is about.
        ini_set( 'pcre.jit', '0' ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- the JIT ignores the backtrack limit.

        try {
            $text = StructuredText::from_html( '<h2>Unclosed heading<p>' . str_repeat( 'word ', 200 ) . '</p>' );
        } finally {
            ini_set( 'pcre.backtrack_limit', (string) $limit ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- restores the setting.
            ini_set( 'pcre.jit', (string) $jit ); // phpcs:ignore WordPress.PHP.IniSet.Risky -- restores the setting.
        }

        $this->assertStringStartsWith( "Unclosed heading\n\nword word", $text );
    }
}
