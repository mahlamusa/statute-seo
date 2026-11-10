<?php
/**
 * Classic-editor content reader.
 *
 * @package StatuteSeo\Optimize\Blocks
 * @since   1.0.0
 */

namespace StatuteSeo\Optimize\Blocks;

use DOMElement;
use DOMNode;
use DOMText;

defined( 'ABSPATH' ) || exit;

/**
 * Describes classic (non-block) post content as top-level blocks for Statute Cloud.
 *
 * Each top-level DOM node is one block: p, h1-h6, img, figure, ul and ol are
 * typed; anything else is `other`. Whitespace-only text between elements is
 * not a block. Expects HTML that already went through `wpautop()` so
 * paragraphs are real p elements.
 *
 * @since 1.0.0
 */
final class ClassicBlockReader {

    /**
     * Describe the top-level blocks of classic content.
     *
     * @since 1.0.0
     *
     * @param string $html Paragraph-wrapped post content.
     *
     * @return array<int, array<string, mixed>> Block descriptors (contract shape).
     */
    public function read( string $html ): array {
        $blocks = array();
        foreach ( self::nodes( HtmlFragment::load( $html ) ) as $index => $node ) {
            $blocks[] = array( 'index' => $index ) + self::describe( $node );
        }
        return $blocks;
    }

    /**
     * Top-level nodes that count as blocks, keyed by block index.
     *
     * @since 1.0.0
     *
     * @param DOMElement $root Fragment wrapper from HtmlFragment::load().
     *
     * @return array<int, DOMNode> Nodes keyed by block index.
     */
    public static function nodes( DOMElement $root ): array {
        $nodes = array();
        foreach ( $root->childNodes as $node ) {
            if ( $node instanceof DOMText && '' === trim( $node->textContent ) ) {
                continue;
            }
            $nodes[] = $node;
        }
        return $nodes;
    }

    /**
     * Block type of a top-level node.
     *
     * @since 1.0.0
     *
     * @param DOMNode $node Top-level node.
     *
     * @return string One of paragraph, heading, image, list, other.
     */
    public static function type_of( DOMNode $node ): string {
        if ( ! $node instanceof DOMElement ) {
            return 'other';
        }

        $tag = strtolower( $node->tagName );
        if ( 'img' === $tag || ( 'figure' === $tag && null !== HtmlFragment::first_element( $node, array( 'img' ) ) ) ) {
            return 'image';
        }
        if ( 'p' === $tag ) {
            return self::is_image_paragraph( $node ) ? 'image' : 'paragraph';
        }
        if ( preg_match( '/^h[1-6]$/', $tag ) ) {
            return 'heading';
        }
        if ( 'ul' === $tag || 'ol' === $tag ) {
            return 'list';
        }
        return 'other';
    }

    /**
     * The img element of an image block node.
     *
     * @since 1.0.0
     *
     * @param DOMNode $node Image block node (img, figure, or p wrapping an img).
     *
     * @return DOMElement|null The img element, or null.
     */
    public static function image_element( DOMNode $node ): ?DOMElement {
        if ( $node instanceof DOMElement && 'img' === strtolower( $node->tagName ) ) {
            return $node;
        }
        return HtmlFragment::first_element( $node, array( 'img' ) );
    }

    /**
     * Describe one top-level node in the contract shape (without its index).
     *
     * @since 1.0.0
     *
     * @param DOMNode $node Top-level node.
     *
     * @return array<string, mixed> Descriptor fields.
     */
    private static function describe( DOMNode $node ): array {
        $type = self::type_of( $node );

        switch ( $type ) {
            case 'paragraph':
                return array(
                    'type' => 'paragraph',
                    'text' => HtmlFragment::node_text( $node ),
                );

            case 'heading':
                return array(
                    'type'  => 'heading',
                    'level' => $node instanceof DOMElement ? (int) substr( $node->tagName, 1 ) : 2,
                    'text'  => HtmlFragment::node_text( $node ),
                );

            case 'image':
                return array( 'type' => 'image' ) + HtmlFragment::element_image( self::image_element( $node ) );

            case 'list':
                return array(
                    'type' => 'list',
                    'text' => $node instanceof DOMElement ? implode( "\n", HtmlFragment::element_list_lines( $node ) ) : '',
                );

            default:
                return array( 'type' => 'other' );
        }
    }

    /**
     * Whether a p element only wraps an image (what wpautop makes of a bare img).
     *
     * @since 1.0.0
     *
     * @param DOMElement $paragraph The p element.
     *
     * @return bool True when the paragraph holds an img and no text.
     */
    private static function is_image_paragraph( DOMElement $paragraph ): bool {
        return null !== HtmlFragment::first_element( $paragraph, array( 'img' ) )
            && '' === HtmlFragment::node_text( $paragraph );
    }
}
