<?php
/**
 * Gutenberg block document.
 *
 * @package StatuteSeo\Optimize\Blocks
 * @since   1.0.0
 */

namespace StatuteSeo\Optimize\Blocks;

use DOMElement;

defined( 'ABSPATH' ) || exit;

/**
 * Parsed Gutenberg blocks as an editable, indexed document.
 *
 * Works on the array from `parse_blocks()` and hands back an array ready for
 * `serialize_blocks()`, so it is testable without WordPress. Every change
 * updates both `innerHTML` and `innerContent`, because `serialize_blocks()`
 * renders from `innerContent`.
 *
 * @since 1.0.0
 */
final class GutenbergDocument implements BlockDocument {

    /**
     * Parsed blocks being edited.
     *
     * @since 1.0.0
     *
     * @var array<int, array<string, mixed>>
     */
    private array $blocks;

    /**
     * Original block index mapped to its position in `$blocks`.
     *
     * Positions below the one being edited never move, because edits run in
     * descending index order.
     *
     * @since 1.0.0
     *
     * @var array<int, int>
     */
    private array $positions;

    /**
     * Contract types keyed by original block index.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    private array $types = array();

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param array<int, array<string, mixed>> $parsed Output of parse_blocks().
     */
    public function __construct( array $parsed ) {
        $this->blocks    = array_values( $parsed );
        $read            = ( new GutenbergBlockReader() )->read( $this->blocks );
        $this->positions = $read['positions'];
        foreach ( $read['blocks'] as $descriptor ) {
            $this->types[ (int) $descriptor['index'] ] = (string) $descriptor['type'];
        }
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
        return $this->types[ $index ] ?? null;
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
        $type = $this->type_at( $index );
        if ( 'list' === $type ) {
            return $this->replace_list( $index, HtmlEditor::lines( $text ) );
        }

        $tags = 'heading' === $type ? array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ) : array( 'p' );
        return $this->edit_html(
            $index,
            static function ( DOMElement $root ) use ( $tags, $text ): bool {
                $element = HtmlFragment::first_element( $root, $tags );
                if ( null === $element ) {
                    return false;
                }
                HtmlEditor::set_text( $element, $text );
                return true;
            }
        );
    }

    /**
     * {@inheritDoc}
     *
     * Renames the heading tag and updates the block's `level` attribute
     * (left out for level 2, the block default).
     *
     * @since 1.0.0
     *
     * @param int $index Original block index.
     * @param int $level New heading level.
     *
     * @return bool True when the block changed.
     */
    public function set_heading_level( int $index, int $level ): bool {
        if ( 'heading' !== $this->type_at( $index ) ) {
            return false;
        }

        $changed = $this->edit_html(
            $index,
            static function ( DOMElement $root ) use ( $level ): bool {
                $heading = HtmlFragment::first_element( $root, array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6' ) );
                if ( null === $heading ) {
                    return false;
                }
                HtmlEditor::rename( $heading, 'h' . $level );
                return true;
            }
        );

        if ( $changed ) {
            $position = $this->positions[ $index ];
            $attrs    = isset( $this->blocks[ $position ]['attrs'] ) && is_array( $this->blocks[ $position ]['attrs'] ) ? $this->blocks[ $position ]['attrs'] : array();
            unset( $attrs['level'] );
            if ( 2 !== $level ) {
                $attrs['level'] = $level;
            }
            $this->blocks[ $position ]['attrs'] = $attrs;
        }
        return $changed;
    }

    /**
     * {@inheritDoc}
     *
     * Updates the img tag and the block's `alt` attribute.
     *
     * @since 1.0.0
     *
     * @param int    $index Original block index.
     * @param string $alt   Alt text.
     *
     * @return bool True when the block changed.
     */
    public function set_alt( int $index, string $alt ): bool {
        $changed = $this->edit_html(
            $index,
            static function ( DOMElement $root ) use ( $alt ): bool {
                $img = HtmlFragment::first_element( $root, array( 'img' ) );
                if ( null === $img ) {
                    return false;
                }
                $img->setAttribute( 'alt', $alt );
                return true;
            }
        );

        if ( $changed ) {
            $position = $this->positions[ $index ];
            if ( ! isset( $this->blocks[ $position ]['attrs'] ) || ! is_array( $this->blocks[ $position ]['attrs'] ) ) {
                $this->blocks[ $position ]['attrs'] = array();
            }
            $this->blocks[ $position ]['attrs']['alt'] = $alt;
        }
        return $changed;
    }

    /**
     * {@inheritDoc}
     *
     * For a list with list-item inner blocks the phrase is searched item by item.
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
        $position = $this->positions[ $index ] ?? null;
        if ( null === $position ) {
            return false;
        }

        $linker = static function ( DOMElement $root ) use ( $phrase, $url ): bool {
            return HtmlEditor::link_phrase( $root, $phrase, $url );
        };

        if ( empty( $this->blocks[ $position ]['innerBlocks'] ) ) {
            return $this->edit_html( $index, $linker );
        }

        foreach ( $this->blocks[ $position ]['innerBlocks'] as $i => $inner ) {
            if ( empty( $inner['innerBlocks'] ) ) {
                $html = HtmlEditor::edit_fragment( (string) ( $inner['innerHTML'] ?? '' ), $linker );
                if ( null !== $html ) {
                    $this->blocks[ $position ]['innerBlocks'][ $i ] = self::with_html( $inner, $html );
                    return true;
                }
            }
        }
        return false;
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
        $position = $this->positions[ $index ] ?? null;
        if ( null === $position || empty( $blocks ) ) {
            return;
        }

        $new = array();
        foreach ( $blocks as $block ) {
            $new[] = self::gap();
            $new[] = 'heading' === $block['type']
                ? self::heading_block( (int) $block['level'], (string) $block['text'] )
                : self::paragraph_block( (string) $block['text'] );
        }
        array_splice( $this->blocks, $position + 1, 0, $new );
    }

    /**
     * {@inheritDoc}
     *
     * @since 1.0.0
     *
     * @return string Post content.
     */
    public function to_content(): string {
        return serialize_blocks( $this->blocks );
    }

    /**
     * The edited parsed blocks.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>> Blocks ready for serialize_blocks().
     */
    public function to_blocks(): array {
        return $this->blocks;
    }

    /**
     * Replace a list block's items.
     *
     * A list with list-item inner blocks gets new core/list-item blocks; a
     * legacy list gets new li elements in its own HTML.
     *
     * @since 1.0.0
     *
     * @param int      $index Original block index.
     * @param string[] $lines Item text.
     *
     * @return bool True when the block changed.
     */
    private function replace_list( int $index, array $lines ): bool {
        $position = $this->positions[ $index ];
        $block    = $this->blocks[ $position ];

        if ( empty( $block['innerBlocks'] ) ) {
            return $this->edit_html(
                $index,
                static function ( DOMElement $root ) use ( $lines ): bool {
                    $list_element = HtmlFragment::first_element( $root, array( 'ul', 'ol' ) );
                    if ( null === $list_element ) {
                        return false;
                    }
                    HtmlEditor::set_list_lines( $list_element, $lines );
                    return true;
                }
            );
        }

        $chunks  = array_values( array_filter( (array) $block['innerContent'], 'is_string' ) );
        $open    = $chunks[0] ?? '<ul>';
        $close   = count( $chunks ) > 1 ? (string) end( $chunks ) : '</ul>';
        $items   = array();
        $content = array( $open );
        foreach ( $lines as $line ) {
            $items[]   = self::leaf_block( 'core/list-item', array(), HtmlEditor::element_html( 'li', $line ) );
            $content[] = null;
        }
        $content[] = $close;

        $block['innerBlocks']      = $items;
        $block['innerContent']     = $content;
        $block['innerHTML']        = $open . $close;
        $this->blocks[ $position ] = $block;
        return true;
    }

    /**
     * Edit the HTML of a block without inner blocks.
     *
     * @since 1.0.0
     *
     * @param int      $index Original block index.
     * @param callable $edit  Receives the fragment root; returns true when it changed something.
     *
     * @return bool True when the block changed.
     */
    private function edit_html( int $index, callable $edit ): bool {
        $position = $this->positions[ $index ] ?? null;
        if ( null === $position || ! empty( $this->blocks[ $position ]['innerBlocks'] ) ) {
            return false;
        }

        $html = HtmlEditor::edit_fragment( (string) ( $this->blocks[ $position ]['innerHTML'] ?? '' ), $edit );
        if ( null === $html ) {
            return false;
        }
        $this->blocks[ $position ] = self::with_html( $this->blocks[ $position ], $html );
        return true;
    }

    /**
     * A block without inner blocks, with new HTML.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $block Parsed block.
     * @param string               $html  New HTML.
     *
     * @return array<string, mixed> Updated block.
     */
    private static function with_html( array $block, string $html ): array {
        $block['innerHTML']    = $html;
        $block['innerContent'] = array( $html );
        return $block;
    }

    /**
     * A new core/paragraph block.
     *
     * @since 1.0.0
     *
     * @param string $text Plain text.
     *
     * @return array<string, mixed> Parsed block.
     */
    private static function paragraph_block( string $text ): array {
        return self::leaf_block( 'core/paragraph', array(), "\n" . HtmlEditor::element_html( 'p', $text ) . "\n" );
    }

    /**
     * A new core/heading block, marked up the way the block editor saves it.
     *
     * Level 2 is the block's default, so it is left out of the attributes.
     *
     * @since 1.0.0
     *
     * @param int    $level Heading level.
     * @param string $text  Plain text.
     *
     * @return array<string, mixed> Parsed block.
     */
    private static function heading_block( int $level, string $text ): array {
        $html = HtmlEditor::element_html( 'h' . $level, $text, array( 'class' => 'wp-block-heading' ) );
        return self::leaf_block( 'core/heading', 2 === $level ? array() : array( 'level' => $level ), "\n" . $html . "\n" );
    }

    /**
     * A parsed block without inner blocks.
     *
     * @since 1.0.0
     *
     * @param string               $name  Block name.
     * @param array<string, mixed> $attrs Attributes.
     * @param string               $html  HTML.
     *
     * @return array<string, mixed> Parsed block.
     */
    private static function leaf_block( string $name, array $attrs, string $html ): array {
        return array(
            'blockName'    => $name,
            'attrs'        => $attrs,
            'innerBlocks'  => array(),
            'innerHTML'    => $html,
            'innerContent' => array( $html ),
        );
    }

    /**
     * A whitespace gap between blocks.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed> Parsed freeform gap.
     */
    private static function gap(): array {
        return array(
            'blockName'    => null,
            'attrs'        => array(),
            'innerBlocks'  => array(),
            'innerHTML'    => "\n\n",
            'innerContent' => array( "\n\n" ),
        );
    }
}
