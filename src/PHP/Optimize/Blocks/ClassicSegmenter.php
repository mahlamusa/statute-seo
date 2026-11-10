<?php
/**
 * Classic content segmenter.
 *
 * @package StatuteSeo\Optimize\Blocks
 * @since   1.0.0
 */

namespace StatuteSeo\Optimize\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * Splits raw classic (non-block) post content into top-level segments with their byte spans.
 *
 * Works on the content exactly as stored (no `wpautop()`), so an optimize only
 * rewrites the segments it edits and every other byte stays as it was.
 *
 * A segment is a top-level block element (p, headings, lists, figure, div,
 * table, …) with everything inside it, an HTML comment, or a paragraph of
 * loose text and inline markup — loose text is split into paragraphs at blank
 * lines, the same way `wpautop()` renders it.
 *
 * @since 1.0.0
 */
final class ClassicSegmenter {

    /**
     * Tags that start a top-level segment of their own.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const BLOCK_TAGS = array(
        'address',
        'article',
        'aside',
        'audio',
        'blockquote',
        'canvas',
        'details',
        'dialog',
        'dd',
        'div',
        'dl',
        'dt',
        'embed',
        'fieldset',
        'figcaption',
        'figure',
        'footer',
        'form',
        'h1',
        'h2',
        'h3',
        'h4',
        'h5',
        'h6',
        'header',
        'hgroup',
        'hr',
        'iframe',
        'li',
        'main',
        'math',
        'nav',
        'noscript',
        'object',
        'ol',
        'p',
        'pre',
        'script',
        'section',
        'style',
        'svg',
        'table',
        'textarea',
        'ul',
        'video',
    );

    /**
     * Block tags without a closing tag.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const VOID_TAGS = array( 'embed', 'hr' );

    /**
     * Pattern for one tag (opening, closing or self-closing), quoted attribute values allowed to hold `>`.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const TAG_PATTERN = '<(\/?)([a-zA-Z][a-zA-Z0-9-]*)\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>';

    /**
     * Split content into segments.
     *
     * @since 1.0.0
     *
     * @param string $content Raw post content.
     *
     * @return array<int, array{start: int, length: int, kind: string, tag: string}> Segments in order.
     *         Kind is element, comment or text; tag is the lower-case element name (empty otherwise).
     */
    public function segments( string $content ): array {
        $segments   = array();
        $length     = strlen( $content );
        $pos        = 0;
        $text_start = 0;

        while ( $pos < $length ) {
            $lt = strpos( $content, '<', $pos );
            if ( false === $lt ) {
                break;
            }

            if ( 0 === substr_compare( $content, '<!--', $lt, 4 ) ) {
                $close = strpos( $content, '-->', $lt + 4 );
                $end   = false === $close ? $length : $close + 3;
                $this->add_text( $segments, $content, $text_start, $lt );
                $segments[] = $this->segment( $lt, $end, 'comment', '' );
                $pos        = $end;
                $text_start = $end;
                continue;
            }

            if ( ! preg_match( '/\G' . self::TAG_PATTERN . '/', $content, $match, 0, $lt ) ) {
                $pos = $lt + 1;
                continue;
            }

            $tag = strtolower( $match[2] );
            if ( '' !== $match[1] || ! in_array( $tag, self::BLOCK_TAGS, true ) ) {
                $pos = $lt + strlen( $match[0] );
                continue;
            }

            $end = $this->element_end( $content, $tag, $lt, $match[0] );
            $this->add_text( $segments, $content, $text_start, $lt );
            $segments[] = $this->segment( $lt, $end, 'element', $tag );
            $pos        = $end;
            $text_start = $end;
        }

        $this->add_text( $segments, $content, $text_start, $length );
        return $segments;
    }

    /**
     * Byte offset just past the end of a top-level element.
     *
     * Counts nested elements of the same name; raw-text elements end at their
     * first closing tag. An element that is never closed runs to the end.
     *
     * @since 1.0.0
     *
     * @param string $content Content.
     * @param string $tag     Lower-case tag name.
     * @param int    $start   Offset of the opening tag.
     * @param string $opening The opening tag.
     *
     * @return int End offset.
     */
    private function element_end( string $content, string $tag, int $start, string $opening ): int {
        $after = $start + strlen( $opening );
        if ( in_array( $tag, self::VOID_TAGS, true ) || '/>' === substr( $opening, -2 ) ) {
            return $after;
        }

        $depth   = 1;
        $offset  = $after;
        $pattern = '/<(\/?)' . preg_quote( $tag, '/' ) . '\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/i';
        $raw     = in_array( $tag, array( 'script', 'style', 'pre', 'textarea' ), true );

        while ( preg_match( $pattern, $content, $match, PREG_OFFSET_CAPTURE, $offset ) ) {
            $offset = $match[0][1] + strlen( $match[0][0] );
            if ( '/' === $match[1][0] ) {
                --$depth;
            } elseif ( ! $raw && '/>' !== substr( $match[0][0], -2 ) ) {
                ++$depth;
            }
            if ( 0 === $depth ) {
                return $offset;
            }
        }
        return strlen( $content );
    }

    /**
     * Add the paragraphs of a loose-text run, split at blank lines and trimmed.
     *
     * @since 1.0.0
     *
     * @param array<int, array{start: int, length: int, kind: string, tag: string}> $segments Segments, appended to.
     * @param string                                                                $content  Content.
     * @param int                                                                   $start    Run start.
     * @param int                                                                   $end      Run end.
     *
     * @return void
     */
    private function add_text( array &$segments, string $content, int $start, int $end ): void {
        if ( $end <= $start ) {
            return;
        }

        $run    = substr( $content, $start, $end - $start );
        $chunks = preg_split( '/\n[ \t\r]*\n/', $run, -1, PREG_SPLIT_OFFSET_CAPTURE );
        foreach ( (array) $chunks as $chunk ) {
            $text = $chunk[0];
            $trim = ltrim( $text );
            if ( '' === trim( $text ) ) {
                continue;
            }
            $chunk_start = $start + $chunk[1] + ( strlen( $text ) - strlen( $trim ) );
            $segments[]  = $this->segment( $chunk_start, $chunk_start + strlen( rtrim( $trim ) ), 'text', '' );
        }
    }

    /**
     * Build a segment record.
     *
     * @since 1.0.0
     *
     * @param int    $start Start offset.
     * @param int    $end   End offset.
     * @param string $kind  element, comment or text.
     * @param string $tag   Element name, or empty.
     *
     * @return array{start: int, length: int, kind: string, tag: string} Segment.
     */
    private function segment( int $start, int $end, string $kind, string $tag ): array {
        return array(
            'start'  => $start,
            'length' => $end - $start,
            'kind'   => $kind,
            'tag'    => $tag,
        );
    }
}
