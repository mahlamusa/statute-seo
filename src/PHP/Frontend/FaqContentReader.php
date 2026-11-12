<?php
/**
 * FAQ section reader.
 *
 * @package StatuteSeo\Frontend
 * @since   1.0.0
 */

namespace StatuteSeo\Frontend;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the question and answer pairs of the FAQ sections in post content.
 *
 * A FAQ section is any element with the `statute-seo-faq` class (the group
 * block the FAQ generator inserts). Each `details` element inside it is one
 * pair: the `summary` is the question, the rest of the element the answer.
 * Reading the saved markup keeps the FAQPage schema in step with whatever the
 * author later edits in the block, and ignores `details` blocks outside a FAQ
 * section.
 *
 * @since 1.0.0
 */
final class FaqContentReader {

    /**
     * Class name that marks a FAQ section.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const SECTION_CLASS = 'statute-seo-faq';

    /**
     * Elements whose text is kept apart from the text around them.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const BLOCK_TAGS = array( 'p', 'div', 'br', 'li', 'ul', 'ol', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'blockquote', 'pre', 'figure', 'figcaption', 'table', 'tr', 'td', 'th', 'details', 'summary' );

    /**
     * Question and answer pairs in post content.
     *
     * @since 1.0.0
     *
     * @param string $content Raw post content (block markup or HTML).
     *
     * @return array<int, array{question: string, answer: string}> Plain-text pairs with both parts present, in document order.
     */
    public function read( string $content ): array {
        if ( false === strpos( $content, self::SECTION_CLASS ) ) {
            return array();
        }

        $document = new DOMDocument();
        $previous = libxml_use_internal_errors( true );
        $loaded   = $document->loadHTML( '<?xml encoding="utf-8"?><div>' . $content . '</div>', LIBXML_NONET );
        libxml_clear_errors();
        libxml_use_internal_errors( $previous );
        if ( ! $loaded ) {
            return array();
        }

        $xpath   = new DOMXPath( $document );
        $details = $xpath->query(
            sprintf(
                '//*[contains(concat(" ", normalize-space(@class), " "), " %s ")]//details',
                self::SECTION_CLASS
            )
        );

        $pairs = array();
        foreach ( $details ? $details : array() as $node ) {
            $pair = $node instanceof DOMElement ? $this->read_pair( $node ) : null;
            if ( null !== $pair ) {
                $pairs[] = $pair;
            }
        }

        return $pairs;
    }

    /**
     * Read one `details` element.
     *
     * @since 1.0.0
     *
     * @param DOMElement $details The element.
     *
     * @return array{question: string, answer: string}|null Pair, or null when the question or answer is empty.
     */
    private function read_pair( DOMElement $details ): ?array {
        $question = '';
        $answer   = '';
        foreach ( $details->childNodes as $child ) {
            if ( '' === $question && $child instanceof DOMElement && 'summary' === strtolower( $child->tagName ) ) {
                $question = self::collapse( self::raw_text( $child ) );
                continue;
            }
            $answer .= self::raw_text( $child );
        }

        $answer = self::collapse( $answer );
        if ( '' === $question || '' === $answer ) {
            return null;
        }

        return array(
            'question' => $question,
            'answer'   => $answer,
        );
    }

    /**
     * Text of a node, with a space around block-level elements so paragraphs do not run together.
     *
     * @since 1.0.0
     *
     * @param DOMNode $node Node to read.
     *
     * @return string Text, whitespace not yet collapsed.
     */
    private static function raw_text( DOMNode $node ): string {
        if ( ! $node instanceof DOMElement ) {
            return XML_TEXT_NODE === $node->nodeType || XML_CDATA_SECTION_NODE === $node->nodeType ? (string) $node->textContent : '';
        }

        $text = '';
        foreach ( $node->childNodes as $child ) {
            $text .= self::raw_text( $child );
        }

        return in_array( strtolower( $node->tagName ), self::BLOCK_TAGS, true ) ? ' ' . $text . ' ' : $text;
    }

    /**
     * Collapse runs of whitespace, including no-break spaces, to one space.
     *
     * @since 1.0.0
     *
     * @param string $text Text.
     *
     * @return string Trimmed text.
     */
    private static function collapse( string $text ): string {
        return trim( (string) preg_replace( '/[\s\x{00A0}]+/u', ' ', $text ) );
    }
}
