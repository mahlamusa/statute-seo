<?php
/**
 * DOM edit helpers for optimize edits.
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
 * Applies text, list, alt and link edits to DOM nodes.
 *
 * Text always goes in as DOM text nodes, so the AI's plain text is escaped by
 * the serializer and can never inject markup. Pure PHP for unit testing.
 *
 * @since 1.0.0
 */
final class HtmlEditor {

    /**
     * Replace an element's children with plain text, keeping the element and its attributes.
     *
     * @since 1.0.0
     *
     * @param DOMElement $element Element to rewrite.
     * @param string     $text    New plain text.
     *
     * @return void
     */
    public static function set_text( DOMElement $element, string $text ): void {
        self::clear( $element );
        $element->appendChild( self::text_node( $element, $text ) );
    }

    /**
     * Replace an element with one of another tag, keeping its attributes and children.
     *
     * @since 1.0.0
     *
     * @param DOMElement $element Element to rename.
     * @param string     $tag     New tag name.
     *
     * @return DOMElement The replacement element (the original when it has no parent).
     */
    public static function rename( DOMElement $element, string $tag ): DOMElement {
        $parent = $element->parentNode;
        if ( null === $parent ) {
            return $element;
        }

        $renamed = self::create( $element, $tag );
        foreach ( $element->attributes as $attribute ) {
            $renamed->setAttribute( $attribute->nodeName, (string) $attribute->nodeValue );
        }
        while ( null !== $element->firstChild ) {
            $renamed->appendChild( $element->firstChild );
        }
        $parent->replaceChild( $renamed, $element );
        return $renamed;
    }

    /**
     * Replace a list element's items with one li per line.
     *
     * @since 1.0.0
     *
     * @param DOMElement $list_element The ul or ol element.
     * @param string[]   $lines        Item text.
     *
     * @return void
     */
    public static function set_list_lines( DOMElement $list_element, array $lines ): void {
        self::clear( $list_element );
        foreach ( $lines as $line ) {
            $item = self::create( $list_element, 'li' );
            $item->appendChild( self::text_node( $list_element, $line ) );
            $list_element->appendChild( $item );
        }
    }

    /**
     * Split replacement list text into non-empty item lines.
     *
     * @since 1.0.0
     *
     * @param string $text Newline-separated items.
     *
     * @return string[] Item lines.
     */
    public static function lines( string $text ): array {
        $lines = array();
        foreach ( explode( "\n", $text ) as $line ) {
            $line = trim( $line );
            if ( '' !== $line ) {
                $lines[] = $line;
            }
        }
        return $lines;
    }

    /**
     * Wrap the first occurrence of a phrase outside existing links with a link.
     *
     * Matches case-insensitively within single text nodes and keeps the
     * original casing of the matched text.
     *
     * @since 1.0.0
     *
     * @param DOMNode $scope  Node to search under.
     * @param string  $phrase Phrase to link.
     * @param string  $url    Link target.
     *
     * @return bool True when a link was added.
     */
    public static function link_phrase( DOMNode $scope, string $phrase, string $url ): bool {
        if ( '' === $phrase ) {
            return false;
        }

        foreach ( self::text_nodes( $scope ) as $node ) {
            $offset = mb_stripos( $node->data, $phrase, 0, 'UTF-8' );
            if ( false === $offset ) {
                continue;
            }

            $match = $node->splitText( $offset );
            $match->splitText( mb_strlen( $phrase, 'UTF-8' ) );

            $link = self::create( $node, 'a' );
            $link->setAttribute( 'href', $url );
            $parent = $match->parentNode;
            if ( null === $parent ) {
                return false;
            }
            $parent->replaceChild( $link, $match );
            $link->appendChild( $match );
            return true;
        }
        return false;
    }

    /**
     * Load an HTML fragment, run an edit on it and return the edited HTML.
     *
     * @since 1.0.0
     *
     * @param string   $html Fragment HTML.
     * @param callable $edit Receives the fragment root; returns true when it changed something.
     *
     * @return string|null Edited HTML, or null when the edit did not apply.
     */
    public static function edit_fragment( string $html, callable $edit ): ?string {
        $root = HtmlFragment::load( $html );
        if ( true !== $edit( $root ) ) {
            return null;
        }
        return HtmlFragment::inner_html( $root );
    }

    /**
     * Build the HTML of a new paragraph or heading element.
     *
     * @since 1.0.0
     *
     * @param string               $tag   Tag name (p or h2-h4).
     * @param string               $text  Plain text.
     * @param array<string,string> $attrs Element attributes.
     *
     * @return string Element HTML.
     */
    public static function element_html( string $tag, string $text, array $attrs = array() ): string {
        $root    = HtmlFragment::load( '' );
        $element = self::create( $root, $tag );
        foreach ( $attrs as $name => $value ) {
            $element->setAttribute( $name, $value );
        }
        $element->appendChild( self::text_node( $root, $text ) );
        $root->appendChild( $element );
        return HtmlFragment::outer_html( $element );
    }

    /**
     * Create an element in a node's document.
     *
     * @since 1.0.0
     *
     * @param DOMNode $context Any node of the target document.
     * @param string  $tag     Tag name.
     *
     * @return DOMElement New element.
     */
    public static function create( DOMNode $context, string $tag ): DOMElement {
        return $context->ownerDocument->createElement( $tag );
    }

    /**
     * Create a text node in a node's document.
     *
     * @since 1.0.0
     *
     * @param DOMNode $context Any node of the target document.
     * @param string  $text    Text.
     *
     * @return DOMText New text node.
     */
    private static function text_node( DOMNode $context, string $text ): DOMText {
        return $context->ownerDocument->createTextNode( $text );
    }

    /**
     * Remove every child of a node.
     *
     * @since 1.0.0
     *
     * @param DOMNode $node Node to empty.
     *
     * @return void
     */
    private static function clear( DOMNode $node ): void {
        while ( null !== $node->firstChild ) {
            $node->removeChild( $node->firstChild );
        }
    }

    /**
     * Text nodes under a node in document order, skipping those inside links.
     *
     * @since 1.0.0
     *
     * @param DOMNode $node Node to walk.
     *
     * @return DOMText[] Text nodes.
     */
    private static function text_nodes( DOMNode $node ): array {
        $found = array();
        foreach ( $node->childNodes as $child ) {
            if ( $child instanceof DOMText ) {
                $found[] = $child;
            } elseif ( $child instanceof DOMElement && 'a' !== strtolower( $child->tagName ) ) {
                $found = array_merge( $found, self::text_nodes( $child ) );
            }
        }
        return $found;
    }
}
