<?php
/**
 * Plain text that keeps paragraphs and headings.
 *
 * @package StatuteSeo\Utils
 * @since   1.0.0
 */

namespace StatuteSeo\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * Turns rendered post HTML into plain text that keeps its structure.
 *
 * Paragraphs, list items and other blocks are separated by a blank line and
 * each heading starts with one `#` per level, for example `## Pricing`.
 * Whitespace inside a block collapses to single spaces, so a line break
 * stays in its paragraph. Used by the readability analysis, which reports
 * its findings per paragraph and needs to know where each one starts.
 *
 * @since 1.0.0
 */
final class StructuredText {

    /**
     * Tags that start or end a block of text.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const BLOCK_TAGS = 'p|div|li|ul|ol|dl|dt|dd|blockquote|pre|table|thead|tbody|tr|td|th|figure|figcaption|section|article|header|footer|aside|nav|main|hr';

    /**
     * Plain text of the HTML, with blocks separated by a blank line and headings marked.
     *
     * @since 1.0.0
     *
     * @param string $html Rendered post HTML.
     *
     * @return string Structured plain text, empty when the HTML has no text.
     */
    public static function from_html( string $html ): string {
        // A very long post with an unclosed heading can exhaust the backtrack
        // limit; the headings then go unmarked rather than the text going.
        $html = preg_replace_callback(
            '#<h([1-6])\b[^>]*>(.*?)</h\1\s*>#is',
            static function ( array $matches ): string {
                return "\n\n" . str_repeat( '#', (int) $matches[1] ) . ' ' . $matches[2] . "\n\n";
            },
            $html
        ) ?? $html;
        $html = (string) preg_replace( '#</?(?:' . self::BLOCK_TAGS . ')\b[^>]*>#i', "\n\n", $html );
        $html = (string) preg_replace( '#<br\b[^>]*>#i', ' ', $html );
        $text = html_entity_decode( wp_strip_all_tags( $html ), ENT_QUOTES, 'UTF-8' );

        $blocks = array();
        foreach ( preg_split( '/\R[^\S\r\n]*\R/u', $text ) as $block ) {
            $block = trim( (string) preg_replace( '/[\s\x{00A0}]+/u', ' ', $block ) );
            if ( '' !== $block && ! preg_match( '/^#+$/', $block ) ) {
                $blocks[] = $block;
            }
        }

        return implode( "\n\n", $blocks );
    }
}
