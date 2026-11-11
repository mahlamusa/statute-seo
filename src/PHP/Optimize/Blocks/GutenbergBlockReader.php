<?php
/**
 * Gutenberg block reader.
 *
 * @package StatuteSeo\Optimize\Blocks
 * @since   1.0.0
 */

namespace StatuteSeo\Optimize\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * Describes the top-level blocks of a parsed Gutenberg post for Statute Cloud.
 *
 * Works on the array `parse_blocks()` returns, so it has no WordPress
 * dependency. Whitespace-only freeform entries (the newlines `parse_blocks()`
 * emits between blocks) are not real blocks: they get no index and are kept
 * untouched on write-back. A paragraph, heading or list whose text holds a
 * shortcode, and a list that holds a nested list, is `other`, so the AI never
 * rewrites it. Every descriptor carries `rewritable`: whether a replace_text
 * edit on it would be applied ({@see HtmlEditor::is_rewritable()}).
 *
 * @since 1.0.0
 */
final class GutenbergBlockReader {

    /**
     * Describe the top-level blocks.
     *
     * @since 1.0.0
     *
     * @param array<int, array<string, mixed>> $parsed Output of parse_blocks().
     *
     * @return array{blocks: array<int, array<string, mixed>>, positions: array<int, int>} Block descriptors
     *         (contract shape) and a map of descriptor index to position in `$parsed`.
     */
    public function read( array $parsed ): array {
        $blocks    = array();
        $positions = array();

        foreach ( array_values( $parsed ) as $position => $block ) {
            if ( self::is_whitespace( $block ) ) {
                continue;
            }
            $index               = count( $blocks );
            $descriptor          = $this->describe( $block );
            $blocks[]            = array( 'index' => $index ) + $descriptor + array( 'rewritable' => HtmlEditor::is_rewritable( $descriptor['type'], self::block_html( $block ) ) );
            $positions[ $index ] = $position;
        }

        return array(
            'blocks'    => $blocks,
            'positions' => $positions,
        );
    }

    /**
     * Whether a parsed block is a whitespace-only freeform gap.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $block Parsed block.
     *
     * @return bool True for a gap between blocks.
     */
    public static function is_whitespace( array $block ): bool {
        return empty( $block['blockName'] ) && '' === trim( (string) ( $block['innerHTML'] ?? '' ) );
    }

    /**
     * Rebuild a block's own HTML (without comment delimiters), inner blocks included.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $block Parsed block.
     *
     * @return string Block HTML.
     */
    public static function block_html( array $block ): string {
        $inner   = isset( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ? array_values( $block['innerBlocks'] ) : array();
        $content = isset( $block['innerContent'] ) && is_array( $block['innerContent'] ) ? $block['innerContent'] : array( (string) ( $block['innerHTML'] ?? '' ) );
        $html    = '';
        $next    = 0;

        foreach ( $content as $chunk ) {
            if ( is_string( $chunk ) ) {
                $html .= $chunk;
            } elseif ( isset( $inner[ $next ] ) ) {
                $html .= self::block_html( $inner[ $next ] );
                ++$next;
            }
        }
        return $html;
    }

    /**
     * Heading level of a core/heading block.
     *
     * Uses the `level` attribute, else the tag in the markup, else core's default of 2.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $block Parsed core/heading block.
     *
     * @return int Level 1-6.
     */
    public static function heading_level( array $block ): int {
        if ( isset( $block['attrs']['level'] ) ) {
            return max( 1, min( 6, (int) $block['attrs']['level'] ) );
        }
        if ( preg_match( '/<h([1-6])\b/i', (string) ( $block['innerHTML'] ?? '' ), $match ) ) {
            return (int) $match[1];
        }
        return 2;
    }

    /**
     * Describe one block in the contract shape (without its index).
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $block Parsed block.
     *
     * @return array<string, mixed> Descriptor fields.
     */
    private function describe( array $block ): array {
        $name = (string) ( $block['blockName'] ?? '' );
        $html = self::block_html( $block );

        if ( in_array( $name, array( 'core/paragraph', 'core/heading', 'core/list' ), true ) && HtmlFragment::has_shortcode( $html ) ) {
            return array( 'type' => 'other' );
        }

        switch ( $name ) {
            case 'core/paragraph':
                return array(
                    'type' => 'paragraph',
                    'text' => HtmlFragment::text( $html ),
                );

            case 'core/heading':
                return array(
                    'type'  => 'heading',
                    'level' => self::heading_level( $block ),
                    'text'  => HtmlFragment::text( $html ),
                );

            case 'core/image':
                return array( 'type' => 'image' ) + HtmlFragment::image( $html );

            case 'core/list':
                if ( HtmlFragment::has_nested_list( $html ) ) {
                    return array( 'type' => 'other' );
                }
                return array(
                    'type' => 'list',
                    'text' => implode( "\n", HtmlFragment::list_lines( $html ) ),
                );

            default:
                return array( 'type' => 'other' );
        }
    }
}
