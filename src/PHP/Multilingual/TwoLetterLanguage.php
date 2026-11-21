<?php
/**
 * Two-letter equivalents of three-letter language codes.
 *
 * @package StatuteSeo\Multilingual
 * @since   1.0.0
 */

namespace StatuteSeo\Multilingual;

defined( 'ABSPATH' ) || exit;

/**
 * Maps three-letter language codes to their ISO 639-1 two-letter code.
 *
 * Google's hreflang support covers only ISO 639-1 languages, so a locale
 * whose language has a two-letter code must print that code. The map lists
 * the WordPress core locales whose language is a three-letter code with an
 * exact ISO 639-1 equivalent, taken from the `iso` data of the WordPress.org
 * translations API. Languages that only belong to a two-letter
 * macrolanguage (Moroccan Arabic, South Azerbaijani, Sorani and Kurmanji
 * Kurdish) are left out: mapping them would give two different languages
 * the same code, so one of their translations would be lost.
 *
 * @since 1.0.0
 */
final class TwoLetterLanguage {

    /**
     * Three-letter language codes and their ISO 639-1 equivalent.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    private const MAP = array(
        'arg' => 'an',
        'bel' => 'be',
        'dzo' => 'dz',
        'kir' => 'ky',
        'oci' => 'oc',
        'snd' => 'sd',
        'tah' => 'ty',
        'yor' => 'yo',
    );

    /**
     * Find the ISO 639-1 code for a three-letter language code.
     *
     * @since 1.0.0
     *
     * @param string $language A language code, in any case.
     *
     * @return string The lower-case two-letter code, or an empty string when there is none.
     */
    public static function for_code( string $language ): string {
        return self::MAP[ strtolower( $language ) ] ?? '';
    }
}
