<?php
namespace SeoMaestro\Utils;

/**
 * Sanitize SEO field values (title, meta description, keywords).
 */
class Sanitizer {

    const TITLE_MAX     = 60;
    const META_DESC_MAX = 160;
    const KEYWORDS_MAX  = 5;

    /**
     * Sanitize and truncate title to TITLE_MAX.
     *
     * @param string $value Raw title.
     * @return string
     */
    public static function title( $value ) {
        $s = sanitize_text_field( $value );
        return mb_strlen( $s ) > self::TITLE_MAX ? mb_substr( $s, 0, self::TITLE_MAX ) : $s;
    }

    /**
     * Sanitize and truncate meta description to META_DESC_MAX.
     *
     * @param string $value Raw description.
     * @return string
     */
    public static function meta_description( $value ) {
        $s = sanitize_textarea_field( $value );
        return mb_strlen( $s ) > self::META_DESC_MAX ? mb_substr( $s, 0, self::META_DESC_MAX ) : $s;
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
}
