<?php
/**
 * Classic-editor content reader.
 *
 * @package StatuteSeo\Optimize\Blocks
 * @since   1.0.0
 */

namespace StatuteSeo\Optimize\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * Describes classic (non-block) post content as top-level blocks for Statute Cloud.
 *
 * Each segment from {@see ClassicSegmenter} is one block, read from the content
 * as stored: p (or a paragraph of loose text), h1-h6, ul/ol, and images (img,
 * figure, or a paragraph that only holds an image) are typed; anything else —
 * any paragraph, heading or list whose text holds a shortcode, and any list
 * that holds a nested list — is `other`, so the AI never rewrites it. Every
 * descriptor carries `rewritable`: whether a replace_text edit on it would be
 * applied ({@see HtmlEditor::is_rewritable()}).
 *
 * @since 1.0.0
 */
final class ClassicBlockReader {

    /**
     * Describe the top-level blocks of classic content.
     *
     * @since 1.0.0
     *
     * @param string $content Raw post content.
     *
     * @return array<int, array<string, mixed>> Block descriptors (contract shape).
     */
    public function read( string $content ): array {
        $blocks = array();
        foreach ( ( new ClassicSegmenter() )->segments( $content ) as $index => $segment ) {
            $html       = substr( $content, $segment['start'], $segment['length'] );
            $descriptor = self::describe( $segment, $html );
            $blocks[]   = array( 'index' => $index ) + $descriptor + array( 'rewritable' => HtmlEditor::is_rewritable( $descriptor['type'], $html ) );
        }
        return $blocks;
    }

    /**
     * Contract type of a segment.
     *
     * @since 1.0.0
     *
     * @param array{kind: string, tag: string} $segment Segment.
     * @param string                           $html    Segment HTML.
     *
     * @return string One of paragraph, heading, image, list, other.
     */
    public static function type_of( array $segment, string $html ): string {
        $tag = $segment['tag'];
        if ( 'comment' === $segment['kind'] ) {
            return 'other';
        }
        if ( preg_match( '/^h[1-6]$/', $tag ) ) {
            return HtmlFragment::has_shortcode( $html ) ? 'other' : 'heading';
        }
        if ( 'ul' === $tag || 'ol' === $tag ) {
            return HtmlFragment::has_shortcode( $html ) || HtmlFragment::has_nested_list( $html ) ? 'other' : 'list';
        }
        if ( 'figure' === $tag ) {
            return false !== stripos( $html, '<img' ) ? 'image' : 'other';
        }
        if ( 'text' !== $segment['kind'] && 'p' !== $tag ) {
            return 'other';
        }

        if ( HtmlFragment::has_shortcode( $html ) ) {
            return 'other';
        }
        $text      = HtmlFragment::text( $html );
        $has_image = false !== stripos( $html, '<img' );
        if ( '' === $text ) {
            return $has_image ? 'image' : 'other';
        }
        return 'paragraph';
    }

    /**
     * Describe one segment in the contract shape (without its index).
     *
     * @since 1.0.0
     *
     * @param array{kind: string, tag: string} $segment Segment.
     * @param string                           $html    Segment HTML.
     *
     * @return array<string, mixed> Descriptor fields.
     */
    private static function describe( array $segment, string $html ): array {
        switch ( self::type_of( $segment, $html ) ) {
            case 'paragraph':
                return array(
                    'type' => 'paragraph',
                    'text' => HtmlFragment::text( $html ),
                );

            case 'heading':
                return array(
                    'type'  => 'heading',
                    'level' => (int) substr( $segment['tag'], 1 ),
                    'text'  => HtmlFragment::text( $html ),
                );

            case 'image':
                return array( 'type' => 'image' ) + HtmlFragment::image( $html );

            case 'list':
                return array(
                    'type' => 'list',
                    'text' => implode( "\n", HtmlFragment::list_lines( $html ) ),
                );

            default:
                return array( 'type' => 'other' );
        }
    }
}
