<?php
/**
 * Byte-preserving HTML edits for optimize.
 *
 * @package StatuteSeo\Optimize\Blocks
 * @since   1.0.0
 */

namespace StatuteSeo\Optimize\Blocks;

defined( 'ABSPATH' ) || exit;

/**
 * Applies text, list, heading-level, alt and link edits to HTML strings.
 *
 * Every edit changes only the bytes it has to: markup it does not touch —
 * self-closing tags, attribute quoting, shortcodes in attributes, unicode
 * URLs, inline SVG — comes back exactly as it was, which a DOM round trip
 * would not guarantee. AI text is always escaped before it goes in. Pure PHP
 * for unit testing.
 *
 * @since 1.0.0
 */
final class HtmlEditor {

    /**
     * Pattern for one tag (opening, closing or self-closing); quoted attribute values may hold `>`.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const TAG = '<(\/?)([a-zA-Z][a-zA-Z0-9-]*)\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>';

    /**
     * Elements whose text is never linked.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const NO_LINK_TAGS = array( 'a', 'code', 'pre', 'script', 'style', 'textarea', 'svg', 'button' );

    /**
     * Escape plain text for use as HTML text.
     *
     * @since 1.0.0
     *
     * @param string $text Plain text.
     *
     * @return string Escaped text.
     */
    public static function escape( string $text ): string {
        return htmlspecialchars( $text, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8' );
    }

    /**
     * Replace the text of an element fragment, keeping its opening and closing tags.
     *
     * @since 1.0.0
     *
     * @param string $html Fragment holding one element (surrounding whitespace allowed).
     * @param string $text New plain text.
     *
     * @return string|null Edited HTML, or null when the fragment is not a single element.
     */
    public static function set_text( string $html, string $text ): ?string {
        return self::replace_inner( $html, self::escape( $text ) );
    }

    /**
     * Replace the items of a list element fragment with one li per line.
     *
     * @since 1.0.0
     *
     * @param string   $html  Fragment holding one ul or ol.
     * @param string[] $lines Item text.
     *
     * @return string|null Edited HTML, or null when the fragment is not a single element.
     */
    public static function set_list_lines( string $html, array $lines ): ?string {
        $items = '';
        foreach ( $lines as $line ) {
            $items .= self::element_html( 'li', $line );
        }
        return self::replace_inner( $html, $items );
    }

    /**
     * Rename the element of a fragment (e.g. h1 to h2), keeping attributes and content.
     *
     * @since 1.0.0
     *
     * @param string $html Fragment holding one element.
     * @param string $tag  New tag name.
     *
     * @return string|null Edited HTML, or null when the fragment is not a single element.
     */
    public static function rename_element( string $html, string $tag ): ?string {
        $parts = self::split_element( $html );
        if ( null === $parts ) {
            return null;
        }
        $open  = (string) preg_replace( '/^<' . preg_quote( $parts['tag'], '/' ) . '/i', '<' . $tag, $parts['open'] );
        $close = '</' . $tag . '>';
        return $parts['before'] . $open . $parts['inner'] . $close . $parts['after'];
    }

    /**
     * Set the alt attribute of the first img tag in a fragment.
     *
     * @since 1.0.0
     *
     * @param string $html Fragment.
     * @param string $alt  Alt text.
     *
     * @return string|null Edited HTML, or null when the fragment has no img tag.
     */
    public static function set_img_alt( string $html, string $alt ): ?string {
        if ( ! preg_match( '/<img\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>/i', $html, $match, PREG_OFFSET_CAPTURE ) ) {
            return null;
        }

        $tag       = $match[0][0];
        $attribute = 'alt="' . self::escape( $alt ) . '"';
        $pattern   = '/(\s)alt\s*=\s*(?:"[^"]*"|\'[^\']*\'|[^\s>"\']+)/i';
        $new_tag   = preg_match( $pattern, $tag )
            ? (string) preg_replace_callback(
                $pattern,
                static function ( array $found ) use ( $attribute ): string {
                    return $found[1] . $attribute;
                },
                $tag,
                1
            )
            : '<img ' . $attribute . substr( $tag, 4 );

        return substr_replace( $html, $new_tag, $match[0][1], strlen( $tag ) );
    }

    /**
     * Wrap the first occurrence of a phrase in text with a link.
     *
     * Matches case-insensitively inside text only — never inside tags,
     * existing links, code, pre, script, style or SVG — and keeps the
     * original casing.
     *
     * @since 1.0.0
     *
     * @param string $html   Fragment.
     * @param string $phrase Phrase to link.
     * @param string $url    Link target.
     *
     * @return string|null Edited HTML, or null when the phrase was not found.
     */
    public static function link_phrase( string $html, string $phrase, string $url ): ?string {
        if ( '' === $phrase ) {
            return null;
        }

        $any_tag = '<\/?[a-zA-Z][a-zA-Z0-9-]*\b(?:[^>"\']|"[^"]*"|\'[^\']*\')*>';
        $tokens  = preg_split( '/(<!--.*?-->|' . $any_tag . ')/s', $html, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_OFFSET_CAPTURE | PREG_SPLIT_NO_EMPTY );
        $blocked = 0;
        foreach ( (array) $tokens as $token ) {
            list( $text, $offset ) = $token;
            if ( '<' === substr( $text, 0, 1 ) && preg_match( '/^' . self::TAG . '$/', $text, $tag ) ) {
                if ( in_array( strtolower( $tag[2] ), self::NO_LINK_TAGS, true ) && '/>' !== substr( $text, -2 ) ) {
                    $blocked += '' === $tag[1] ? 1 : -1;
                    $blocked  = max( 0, $blocked );
                }
                continue;
            }
            if ( $blocked > 0 || 0 === strpos( $text, '<!--' ) ) {
                continue;
            }

            $found = mb_stripos( $text, $phrase, 0, 'UTF-8' );
            if ( false === $found ) {
                continue;
            }
            $start   = $offset + strlen( mb_substr( $text, 0, $found, 'UTF-8' ) );
            $matched = mb_substr( $text, $found, mb_strlen( $phrase, 'UTF-8' ), 'UTF-8' );
            $link    = '<a href="' . self::escape( $url ) . '">' . $matched . '</a>';
            return substr_replace( $html, $link, $start, strlen( $matched ) );
        }
        return null;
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
     * Build the HTML of a new element holding plain text.
     *
     * @since 1.0.0
     *
     * @param string               $tag   Tag name.
     * @param string               $text  Plain text.
     * @param array<string,string> $attrs Element attributes.
     *
     * @return string Element HTML.
     */
    public static function element_html( string $tag, string $text, array $attrs = array() ): string {
        $attributes = '';
        foreach ( $attrs as $name => $value ) {
            $attributes .= ' ' . $name . '="' . self::escape( $value ) . '"';
        }
        return '<' . $tag . $attributes . '>' . self::escape( $text ) . '</' . $tag . '>';
    }

    /**
     * Whether a fragment holds markup that new plain text would drop.
     *
     * Links, images, inline formatting (strong, b, em, i, code, sup, sub, mark,
     * span, u, s, del, ins, kbd, abbr, small, q) and line breaks all live inside
     * the text, so replacing the text would lose them.
     *
     * @since 1.0.0
     *
     * @param string $html Fragment.
     *
     * @return bool True when it contains one of those tags.
     */
    public static function has_inline_markup( string $html ): bool {
        return 1 === preg_match( '/<(a|img|strong|b|em|i|code|br|sup|sub|mark|span|u|s|del|ins|kbd|abbr|small|q)\b/i', $html );
    }

    /**
     * Whether a block may take new text from a replace_text edit.
     *
     * Only paragraphs, headings and lists without inline markup can. The block
     * readers send this to Statute Cloud and the edit applier enforces it, so
     * the two never disagree.
     *
     * @since 1.0.0
     *
     * @param string $type Contract block type.
     * @param string $html Block HTML.
     *
     * @return bool True when new text would lose nothing.
     */
    public static function is_rewritable( string $type, string $html ): bool {
        return in_array( $type, array( 'paragraph', 'heading', 'list' ), true ) && ! self::has_inline_markup( $html );
    }

    /**
     * Replace everything between an element's opening and closing tags.
     *
     * @since 1.0.0
     *
     * @param string $html  Fragment holding one element.
     * @param string $inner New inner HTML.
     *
     * @return string|null Edited HTML, or null when the fragment is not a single element.
     */
    private static function replace_inner( string $html, string $inner ): ?string {
        $parts = self::split_element( $html );
        if ( null === $parts ) {
            return null;
        }
        return $parts['before'] . $parts['open'] . $inner . $parts['close'] . $parts['after'];
    }

    /**
     * Split a single-element fragment into its pieces.
     *
     * @since 1.0.0
     *
     * @param string $html Fragment: optional whitespace, one element, optional whitespace.
     *
     * @return array{before: string, open: string, tag: string, inner: string, close: string, after: string}|null Pieces, or null.
     */
    private static function split_element( string $html ): ?array {
        if ( ! preg_match( '/^(\s*)(' . self::TAG . ')/s', $html, $open ) || '' !== $open[3] ) {
            return null;
        }
        $tag = $open[4];
        if ( ! preg_match( '/(<\/' . preg_quote( $tag, '/' ) . '\s*>)(\s*)$/i', $html, $close, PREG_OFFSET_CAPTURE ) ) {
            return null;
        }

        $inner_start = strlen( $open[0] );
        $inner_end   = $close[1][1];
        if ( $inner_end < $inner_start ) {
            return null;
        }

        return array(
            'before' => $open[1],
            'open'   => $open[2],
            'tag'    => $tag,
            'inner'  => substr( $html, $inner_start, $inner_end - $inner_start ),
            'close'  => $close[1][0],
            'after'  => $close[2][0],
        );
    }
}
