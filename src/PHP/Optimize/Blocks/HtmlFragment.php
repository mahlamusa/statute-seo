<?php
/**
 * HTML fragment DOM helper.
 *
 * @package StatuteSeo\Optimize\Blocks
 * @since   1.0.0
 */

namespace StatuteSeo\Optimize\Blocks;

use DOMComment;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

defined( 'ABSPATH' ) || exit;

/**
 * Loads an HTML fragment into a DOM and reads plain text and image data from it.
 *
 * Pure PHP (no WordPress calls) so the block readers and editors built on it
 * are unit-testable.
 *
 * @since 1.0.0
 */
final class HtmlFragment {

    /**
     * ID of the wrapper element every fragment is loaded into.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const ROOT_ID = 'statute-seo-fragment-root';

    /**
     * Pattern matching a shortcode tag such as [gallery ids="1,2"] or [/caption].
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const SHORTCODE_PATTERN = '/\[\/?[a-zA-Z_][\w-]*(?:\s[^\]]*)?\]/';

    /**
     * Load an HTML fragment and return its wrapper element.
     *
     * The fragment's top-level nodes are the wrapper's child nodes.
     *
     * @since 1.0.0
     *
     * @param string $html HTML fragment (UTF-8).
     *
     * @return DOMElement Wrapper element holding the fragment.
     */
    public static function load( string $html ): DOMElement {
        $doc      = new DOMDocument( '1.0', 'UTF-8' );
        $previous = libxml_use_internal_errors( true );
        $doc->loadHTML(
            '<?xml encoding="utf-8"?><div id="' . self::ROOT_ID . '">' . $html . '</div>',
            LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD
        );
        libxml_clear_errors();
        libxml_use_internal_errors( $previous );

        foreach ( $doc->childNodes as $node ) {
            if ( $node instanceof DOMElement && self::ROOT_ID === $node->getAttribute( 'id' ) ) {
                return $node;
            }
        }

        // Unreachable for any string input; keep a valid empty root regardless.
        $root = $doc->createElement( 'div' );
        $doc->appendChild( $root );
        return $root;
    }

    /**
     * Plain text of an HTML fragment, whitespace collapsed.
     *
     * @since 1.0.0
     *
     * @param string $html HTML fragment.
     *
     * @return string Plain text.
     */
    public static function text( string $html ): string {
        return self::node_text( self::load( $html ) );
    }

    /**
     * Whether the plain text of an HTML fragment holds a shortcode.
     *
     * Blocks whose text holds a shortcode are never edited: a rewrite could drop
     * the shortcode, escape its attributes or put a link inside it.
     *
     * @since 1.0.0
     *
     * @param string $html HTML fragment.
     *
     * @return bool True when a shortcode tag is present.
     */
    public static function has_shortcode( string $html ): bool {
        return 1 === preg_match( self::SHORTCODE_PATTERN, self::text( $html ) );
    }

    /**
     * Plain text of a DOM node, whitespace collapsed.
     *
     * @since 1.0.0
     *
     * @param DOMNode $node Node to read.
     *
     * @return string Plain text.
     */
    public static function node_text( DOMNode $node ): string {
        return trim( (string) preg_replace( '/\s+/u', ' ', self::raw_text( $node ) ) );
    }

    /**
     * Text content of a DOM node with a line break at every br element.
     *
     * Like `textContent`, but words on either side of a br stay separated.
     *
     * @since 1.0.0
     *
     * @param DOMNode $node Node to read.
     *
     * @return string Raw text, whitespace not collapsed.
     */
    private static function raw_text( DOMNode $node ): string {
        if ( $node instanceof DOMText ) {
            return $node->data;
        }
        if ( $node instanceof DOMElement && 'br' === strtolower( $node->tagName ) ) {
            return "\n";
        }
        if ( $node instanceof DOMComment ) {
            return '';
        }

        $text = '';
        foreach ( $node->childNodes as $child ) {
            $text .= self::raw_text( $child );
        }
        return $text;
    }

    /**
     * Whether the first list in an HTML fragment holds another list.
     *
     * Nested lists are never rewritten: their items are sent and rebuilt as one
     * flat list, so the sub-list would be lost.
     *
     * @since 1.0.0
     *
     * @param string $html HTML fragment holding a ul or ol.
     *
     * @return bool True when a ul or ol sits inside the first list.
     */
    public static function has_nested_list( string $html ): bool {
        $list_element = self::first_element( self::load( $html ), array( 'ul', 'ol' ) );
        return null !== $list_element && null !== self::first_element( $list_element, array( 'ul', 'ol' ) );
    }

    /**
     * Plain text of each list item in an HTML fragment.
     *
     * Reads the items of the first list; nested list text stays with its
     * parent item.
     *
     * @since 1.0.0
     *
     * @param string $html HTML fragment holding a ul or ol.
     *
     * @return string[] One entry per item.
     */
    public static function list_lines( string $html ): array {
        $root         = self::load( $html );
        $list_element = self::first_element( $root, array( 'ul', 'ol' ) );
        return null === $list_element ? array() : self::element_list_lines( $list_element );
    }

    /**
     * Plain text of each direct li child of a list element.
     *
     * @since 1.0.0
     *
     * @param DOMElement $list_element The ul or ol element.
     *
     * @return string[] One entry per item.
     */
    public static function element_list_lines( DOMElement $list_element ): array {
        $lines = array();
        foreach ( $list_element->childNodes as $child ) {
            if ( $child instanceof DOMElement && 'li' === strtolower( $child->tagName ) ) {
                $lines[] = self::node_text( $child );
            }
        }
        return $lines;
    }

    /**
     * Source and alt text of the first image in an HTML fragment.
     *
     * @since 1.0.0
     *
     * @param string $html HTML fragment.
     *
     * @return array{src: string, alt: string} Image data; empty strings when no image exists.
     */
    public static function image( string $html ): array {
        $img = self::first_element( self::load( $html ), array( 'img' ) );
        return self::element_image( $img );
    }

    /**
     * Source and alt text of an img element.
     *
     * @since 1.0.0
     *
     * @param DOMElement|null $img Image element, or null.
     *
     * @return array{src: string, alt: string} Image data; empty strings when no image is given.
     */
    public static function element_image( ?DOMElement $img ): array {
        if ( null === $img ) {
            return array(
                'src' => '',
                'alt' => '',
            );
        }
        return array(
            'src' => $img->getAttribute( 'src' ),
            'alt' => $img->getAttribute( 'alt' ),
        );
    }

    /**
     * First descendant element (depth-first) whose tag is in the list.
     *
     * @since 1.0.0
     *
     * @param DOMNode  $node Node to search under.
     * @param string[] $tags Lower-case tag names.
     *
     * @return DOMElement|null Matching element, or null.
     */
    public static function first_element( DOMNode $node, array $tags ): ?DOMElement {
        foreach ( $node->childNodes as $child ) {
            if ( ! $child instanceof DOMElement ) {
                continue;
            }
            if ( in_array( strtolower( $child->tagName ), $tags, true ) ) {
                return $child;
            }
            $found = self::first_element( $child, $tags );
            if ( null !== $found ) {
                return $found;
            }
        }
        return null;
    }

    /**
     * Serialize a node back to HTML.
     *
     * @since 1.0.0
     *
     * @param DOMNode $node Node to serialize.
     *
     * @return string Outer HTML.
     */
    public static function outer_html( DOMNode $node ): string {
        $doc = $node->ownerDocument;
        return null === $doc ? '' : (string) $doc->saveHTML( $node );
    }

    /**
     * Serialize a node's children back to HTML.
     *
     * @since 1.0.0
     *
     * @param DOMNode $node Node whose children to serialize.
     *
     * @return string Inner HTML.
     */
    public static function inner_html( DOMNode $node ): string {
        $html = '';
        foreach ( $node->childNodes as $child ) {
            $html .= self::outer_html( $child );
        }
        return $html;
    }
}
