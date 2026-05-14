<?php
namespace StatuteSeo\Utils;

/**
 * Sanitize SEO field values (title, meta description, keywords).
 */
class Sanitizer {

    const TITLE_MAX     = 60;
    const META_DESC_MAX = 160;
    const KEYWORDS_MAX  = 5;

    /**
     * Multibyte-safe truncate to a maximum character length.
     *
     * Performs no other sanitization — callers are expected to have already
     * normalized the input. Useful for trimming free-text settings after
     * `sanitize_text_field()` / `sanitize_textarea_field()`.
     *
     * @since 1.0.0 Extracted from {@see title()} and {@see meta_description()}
     *              so callers can truncate without pre-sanitizing again.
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
     * Sanitize and truncate title to TITLE_MAX.
     *
     * @param string $value Raw title.
     * @return string
     */
    public static function title( $value ) {
        return self::truncate( sanitize_text_field( $value ), self::TITLE_MAX );
    }

    /**
     * Sanitize and truncate meta description to META_DESC_MAX.
     *
     * @param string $value Raw description.
     * @return string
     */
    public static function meta_description( $value ) {
        return self::truncate( sanitize_textarea_field( $value ), self::META_DESC_MAX );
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
     * Sanitize an arbitrary list of strings to a capped, de-duplicated, non-empty array.
     *
     * Each entry is passed through `sanitize_text_field()`, empties are dropped, the
     * list is optionally deduplicated, and capped at $limit. Non-array inputs return [].
     *
     * @since 1.0.0 Added as part of spec 049 (Content AI Suggestions).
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
