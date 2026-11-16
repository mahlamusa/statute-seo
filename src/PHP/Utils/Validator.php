<?php
namespace StatuteSeo\Utils;

defined( 'ABSPATH' ) || exit;

/**
 * Validate SEO field lengths and counts.
 */
class Validator {

    /**
     * Whether title is within TITLE_MAX.
     *
     * @param string $value Title.
     * @return bool
     */
    public static function title( $value ) {
        $len = mb_strlen( sanitize_text_field( $value ) );
        return $len <= Sanitizer::TITLE_MAX;
    }

    /**
     * Whether meta description is within META_DESC_MAX.
     *
     * @param string $value Meta description.
     * @return bool
     */
    public static function meta_description( $value ) {
        $len = mb_strlen( sanitize_textarea_field( $value ) );
        return $len <= Sanitizer::META_DESC_MAX;
    }

    /**
     * Whether focus keywords count is within KEYWORDS_MAX.
     *
     * @param mixed $value Keywords (array or string).
     * @return bool
     */
    public static function focus_keywords( $value ) {
        if ( ! is_array( $value ) ) {
            return true;
        }
        return count( $value ) <= Sanitizer::KEYWORDS_MAX;
    }
}
