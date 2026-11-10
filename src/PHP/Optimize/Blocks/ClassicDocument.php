<?php
/**
 * Classic-content block document.
 *
 * @package StatuteSeo\Optimize\Blocks
 * @since   1.0.0
 */

namespace StatuteSeo\Optimize\Blocks;

use DOMElement;
use DOMNode;

defined( 'ABSPATH' ) || exit;

/**
 * Classic (non-block) content as editable top-level DOM nodes.
 *
 * Expects paragraph-wrapped HTML (after `wpautop()`), the same input the
 * classic reader indexes, and writes the DOM back as HTML.
 *
 * @since 1.0.0
 */
final class ClassicDocument implements BlockDocument {

    /**
     * Fragment root holding the content.
     *
     * @since 1.0.0
     *
     * @var DOMElement
     */
    private DOMElement $root;

    /**
     * Top-level nodes keyed by original block index.
     *
     * @since 1.0.0
     *
     * @var array<int, DOMNode>
     */
    private array $nodes;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param string $html Paragraph-wrapped post content.
     */
    public function __construct( string $html ) {
        $this->root  = HtmlFragment::load( $html );
        $this->nodes = ClassicBlockReader::nodes( $this->root );
    }

    /**
     * {@inheritDoc}
     *
     * @since 1.0.0
     *
     * @param int $index Original block index.
     *
     * @return string|null Block type, or null when missing.
     */
    public function type_at( int $index ): ?string {
        return isset( $this->nodes[ $index ] ) ? ClassicBlockReader::type_of( $this->nodes[ $index ] ) : null;
    }

    /**
     * {@inheritDoc}
     *
     * @since 1.0.0
     *
     * @param int    $index Original block index.
     * @param string $text  New plain text.
     *
     * @return bool True when the block changed.
     */
    public function replace_text( int $index, string $text ): bool {
        $node = $this->element( $index );
        if ( null === $node ) {
            return false;
        }

        if ( 'list' === $this->type_at( $index ) ) {
            HtmlEditor::set_list_lines( $node, HtmlEditor::lines( $text ) );
        } else {
            HtmlEditor::set_text( $node, $text );
        }
        return true;
    }

    /**
     * {@inheritDoc}
     *
     * @since 1.0.0
     *
     * @param int $index Original block index.
     * @param int $level New heading level.
     *
     * @return bool True when the block changed.
     */
    public function set_heading_level( int $index, int $level ): bool {
        $node = $this->element( $index );
        if ( null === $node || 'heading' !== $this->type_at( $index ) ) {
            return false;
        }
        $this->nodes[ $index ] = HtmlEditor::rename( $node, 'h' . $level );
        return true;
    }

    /**
     * {@inheritDoc}
     *
     * @since 1.0.0
     *
     * @param int    $index Original block index.
     * @param string $alt   Alt text.
     *
     * @return bool True when the block changed.
     */
    public function set_alt( int $index, string $alt ): bool {
        $img = isset( $this->nodes[ $index ] ) ? ClassicBlockReader::image_element( $this->nodes[ $index ] ) : null;
        if ( null === $img ) {
            return false;
        }
        $img->setAttribute( 'alt', $alt );
        return true;
    }

    /**
     * {@inheritDoc}
     *
     * @since 1.0.0
     *
     * @param int    $index  Original block index.
     * @param string $phrase Phrase to link.
     * @param string $url    Link target.
     *
     * @return bool True when a link was added.
     */
    public function add_link( int $index, string $phrase, string $url ): bool {
        return isset( $this->nodes[ $index ] ) && HtmlEditor::link_phrase( $this->nodes[ $index ], $phrase, $url );
    }

    /**
     * {@inheritDoc}
     *
     * @since 1.0.0
     *
     * @param int                              $index  Original block index.
     * @param array<int, array<string, mixed>> $blocks New blocks.
     *
     * @return void
     */
    public function insert_after( int $index, array $blocks ): void {
        if ( ! isset( $this->nodes[ $index ] ) ) {
            return;
        }

        $after = $this->nodes[ $index ];
        foreach ( $blocks as $block ) {
            $tag     = 'heading' === $block['type'] ? 'h' . (int) $block['level'] : 'p';
            $element = HtmlEditor::create( $this->root, $tag );
            HtmlEditor::set_text( $element, (string) $block['text'] );

            $this->insert_node_after( $after, $this->root->ownerDocument->createTextNode( "\n\n" ) );
            $this->insert_node_after( $after->nextSibling ?? $after, $element );
            $after = $element;
        }
    }

    /**
     * {@inheritDoc}
     *
     * @since 1.0.0
     *
     * @return string Post content.
     */
    public function to_content(): string {
        return HtmlFragment::inner_html( $this->root );
    }

    /**
     * Top-level element at an index.
     *
     * @since 1.0.0
     *
     * @param int $index Original block index.
     *
     * @return DOMElement|null Element, or null when missing or not an element.
     */
    private function element( int $index ): ?DOMElement {
        $node = $this->nodes[ $index ] ?? null;
        return $node instanceof DOMElement ? $node : null;
    }

    /**
     * Insert a node directly after another top-level node.
     *
     * @since 1.0.0
     *
     * @param DOMNode $reference Node to insert after.
     * @param DOMNode $node      Node to insert.
     *
     * @return void
     */
    private function insert_node_after( DOMNode $reference, DOMNode $node ): void {
        if ( null === $reference->nextSibling ) {
            $this->root->appendChild( $node );
        } else {
            $this->root->insertBefore( $node, $reference->nextSibling );
        }
    }
}
