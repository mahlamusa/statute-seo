<?php
namespace StatuteSeo\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * Sanitize SEO field values (title, meta description, keywords).
 *
 * @since 1.0.0
 */
class Sanitizer {

    const TITLE_MAX     = 60;
    const META_DESC_MAX = 160;
    const KEYWORDS_MAX  = 5;

    /**
     * Longest focus keyword Statute Cloud accepts.
     *
     * @since 1.0.0
     *
     * @var int
     */
    const CLOUD_KEYWORD_MAX = 120;

    /**
     * Multibyte-safe truncate to a maximum character length.
     *
     * Performs no other sanitization — callers are expected to have already
     * normalized the input. Useful for trimming free-text settings after
     * `sanitize_text_field()` / `sanitize_textarea_field()`.
     *
     * @since 1.0.0
     *
     * @param string $value Raw value.
     * @param int    $max   Maximum character length.
     *
     * @return string
     */
    public static function truncate( string $value, int $max ): string {
        return mb_strlen( $value ) > $max ? mb_substr( $value, 0, $max ) : $value;
    }

    /**
     * Multibyte-safe truncate that never cuts a word in half.
     *
     * Cuts at the last whitespace within the limit and drops trailing
     * separators (such as "&", ":" or "-") left dangling by the cut. A single
     * word longer than the limit is cut at the limit.
     *
     * @since 1.0.0
     *
     * @param string $value Raw value.
     * @param int    $max   Maximum character length.
     *
     * @return string The value, at most $max characters long.
     */
    public static function truncate_words( string $value, int $max ): string {
        if ( mb_strlen( $value ) <= $max ) {
            return $value;
        }

        // Look one character past the limit so a word ending exactly at the
        // limit is kept whole.
        $window = mb_substr( $value, 0, $max + 1 );
        if ( ! preg_match( '/^(.*\S)\s/su', $window, $matches ) ) {
            return mb_substr( $value, 0, $max );
        }

        $cut = preg_replace( '/[\s\-\x{2013}\x{2014}:;,|&\/]+$/u', '', $matches[1] );

        return '' === $cut ? mb_substr( $value, 0, $max ) : $cut;
    }

    /**
     * Sanitize and truncate title to TITLE_MAX on a word boundary.
     *
     * @since 1.0.0
     *
     * @param string $value Raw title.
     *
     * @return string
     */
    public static function title( $value ) {
        return self::truncate_words( sanitize_text_field( $value ), self::TITLE_MAX );
    }

    /**
     * Sanitize and truncate meta description to META_DESC_MAX on a word boundary.
     *
     * @since 1.0.0
     *
     * @param string $value Raw description.
     *
     * @return string
     */
    public static function meta_description( $value ) {
        return self::truncate_words( sanitize_textarea_field( $value ), self::META_DESC_MAX );
    }

    /**
     * Sanitize focus keywords (max KEYWORDS_MAX, comma or array).
     *
     * @param mixed $value Comma-separated string or array.
     * @return array<int, string>
     */
    public static function focus_keywords( $value ) {
        if ( ! is_array( $value ) ) {
            $value = array_filter( array_map( 'trim', explode( ',', (string) $value ) ) );
        }
        return array_slice( array_map( 'sanitize_text_field', $value ), 0, self::KEYWORDS_MAX );
    }

    /**
     * Focus keywords as the list of strings Statute Cloud accepts.
     *
     * Takes the stored array or a comma-separated value; drops empty and
     * duplicate entries, which the cloud rejects, keeps at most
     * KEYWORDS_MAX and cuts each keyword to CLOUD_KEYWORD_MAX characters.
     *
     * @since 1.0.0
     *
     * @param mixed $value Stored focus keywords (array) or a comma-separated string.
     *
     * @return array<int, string> Keywords.
     */
    public static function cloud_focus_keywords( $value ): array {
        $list = is_array( $value ) ? $value : explode( ',', is_scalar( $value ) ? (string) $value : '' );
        $list = array_filter( $list, 'is_scalar' );

        return array_map(
            static function ( string $keyword ): string {
                return self::truncate( $keyword, self::CLOUD_KEYWORD_MAX );
            },
            self::string_list( $list, self::KEYWORDS_MAX )
        );
    }

    /**
     * Sanitize an arbitrary list of strings to a capped, de-duplicated, non-empty array.
     *
     * Each entry is passed through `sanitize_text_field()`, empties are dropped, the
     * list is optionally deduplicated, and capped at $limit. Non-array inputs return [].
     *
     * @since 1.0.0
     *
     * @param mixed $items  Expected to be an array of strings; any other input returns [].
     * @param int   $limit  Maximum number of entries to retain.
     * @param bool  $unique When true (default), duplicate strings are removed.
     *
     * @return array<int, string>
     */
    public static function string_list( $items, int $limit, bool $unique = true ): array {
        if ( ! is_array( $items ) ) {
            return array();
        }

        $clean = array();
        foreach ( $items as $item ) {
            $value = sanitize_text_field( (string) $item );
            if ( '' !== $value ) {
                $clean[] = $value;
            }
        }

        if ( $unique ) {
            $clean = array_values( array_unique( $clean ) );
        }

        return array_slice( $clean, 0, $limit );
    }
}
