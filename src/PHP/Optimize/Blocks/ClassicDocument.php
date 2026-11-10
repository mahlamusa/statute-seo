<?php
/**
 * Classic-content block document.
 *
 * @package StatuteSeo\Optimize\Blocks
 * @since   1.0.0
 */

namespace StatuteSeo\Optimize\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * Classic (non-block) content as editable top-level segments.
 *
 * Works on the content as stored. An edit changes only the bytes it must
 * inside its own segment ({@see HtmlEditor}); every other byte of the post —
 * shortcodes, unicode URLs, inline SVG, line breaks — is written back exactly
 * as it was.
 *
 * @since 1.0.0
 */
final class ClassicDocument implements BlockDocument {

    /**
     * Original content.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private string $content;

    /**
     * Segments keyed by original block index.
     *
     * @since 1.0.0
     *
     * @var array<int, array{start: int, length: int, kind: string, tag: string}>
     */
    private array $segments;

    /**
     * Current HTML of each segment, keyed by original block index.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    private array $html = array();

    /**
     * HTML inserted after each segment, keyed by original block index.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    private array $inserted = array();

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param string $content Raw post content.
     */
    public function __construct( string $content ) {
        $this->content  = $content;
        $this->segments = ( new ClassicSegmenter() )->segments( $content );
        foreach ( $this->segments as $index => $segment ) {
            $this->html[ $index ] = substr( $content, $segment['start'], $segment['length'] );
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
        return isset( $this->segments[ $index ] ) ? ClassicBlockReader::type_of( $this->segments[ $index ], $this->html[ $index ] ) : null;
    }

    /**
     * {@inheritDoc}
     *
     * @since 1.0.0
     *
     * @param int $index Original block index.
     *
     * @return string Block HTML, or an empty string.
     */
    public function html_at( int $index ): string {
        return $this->html[ $index ] ?? '';
    }

    /**
     * {@inheritDoc}
     *
     * A loose-text paragraph becomes the escaped text; an element keeps its tag and attributes.
     *
     * @since 1.0.0
     *
     * @param int    $index Original block index.
     * @param string $text  New plain text.
     *
     * @return bool True when the block changed.
     */
    public function replace_text( int $index, string $text ): bool {
        if ( ! isset( $this->segments[ $index ] ) ) {
            return false;
        }

        if ( 'text' === $this->segments[ $index ]['kind'] ) {
            $this->html[ $index ] = HtmlEditor::escape( $text );
            return true;
        }

        $is_list = 'list' === $this->type_at( $index );
        return $this->edit(
            $index,
            static function ( string $html ) use ( $is_list, $text ): ?string {
                return $is_list ? HtmlEditor::set_list_lines( $html, HtmlEditor::lines( $text ) ) : HtmlEditor::set_text( $html, $text );
            }
        );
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
        if ( 'heading' !== $this->type_at( $index ) ) {
            return false;
        }
        $changed = $this->edit(
            $index,
            static function ( string $html ) use ( $level ): ?string {
                return HtmlEditor::rename_element( $html, 'h' . $level );
            }
        );
        if ( $changed ) {
            $this->segments[ $index ]['tag'] = 'h' . $level;
        }
        return $changed;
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
        return $this->edit(
            $index,
            static function ( string $html ) use ( $alt ): ?string {
                return HtmlEditor::set_img_alt( $html, $alt );
            }
        );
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
        return $this->edit(
            $index,
            static function ( string $html ) use ( $phrase, $url ): ?string {
                return HtmlEditor::link_phrase( $html, $phrase, $url );
            }
        );
    }

    /**
     * {@inheritDoc}
     *
     * New blocks go in as p or heading elements after the segment, so they
     * stay separate from whatever loose text follows.
     *
     * @since 1.0.0
     *
     * @param int                              $index  Original block index.
     * @param array<int, array<string, mixed>> $blocks New blocks.
     *
     * @return void
     */
    public function insert_after( int $index, array $blocks ): void {
        if ( ! isset( $this->segments[ $index ] ) ) {
            return;
        }

        $html = '';
        foreach ( $blocks as $block ) {
            $text  = (string) $block['text'];
            $tag   = 'heading' === $block['type'] ? 'h' . (int) $block['level'] : 'p';
            $html .= "\n\n" . HtmlEditor::element_html( $tag, $text );
        }
        $this->inserted[ $index ] = ( $this->inserted[ $index ] ?? '' ) . $html;
    }

    /**
     * {@inheritDoc}
     *
     * @since 1.0.0
     *
     * @return string Post content: the original bytes with only the edited segments replaced.
     */
    public function to_content(): string {
        $out    = '';
        $cursor = 0;
        foreach ( $this->segments as $index => $segment ) {
            $out   .= substr( $this->content, $cursor, $segment['start'] - $cursor );
            $out   .= $this->html[ $index ] . ( $this->inserted[ $index ] ?? '' );
            $cursor = $segment['start'] + $segment['length'];
        }
        return $out . substr( $this->content, $cursor );
    }

    /**
     * Edit one segment's HTML.
     *
     * @since 1.0.0
     *
     * @param int      $index Original block index.
     * @param callable $edit  Receives the segment HTML; returns the edited HTML, or null when it cannot apply.
     *
     * @return bool True when the segment changed.
     */
    private function edit( int $index, callable $edit ): bool {
        if ( ! isset( $this->segments[ $index ] ) ) {
            return false;
        }
        $html = $edit( $this->html[ $index ] );
        if ( null === $html ) {
            return false;
        }
        $this->html[ $index ] = $html;
        return true;
    }
}
