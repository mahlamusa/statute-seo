<?php
/**
 * Rank tracking country and language.
 *
 * @package StatuteSeo\Services\RankTracking
 * @since   1.0.0
 */

namespace StatuteSeo\Services\RankTracking;

defined( 'ABSPATH' ) || exit;

/**
 * The country and language whose Google results rank tracking checks.
 *
 * A site-level setting, saved on the rank tracking panel and sent with every
 * keyword added. Until it is saved it follows the site locale: the country
 * and language of `en_GB` are United Kingdom and English. A part of the
 * locale Statute Cloud does not offer falls back to United States or
 * English, the defaults Statute Cloud uses itself.
 *
 * Statute Cloud names countries by DataForSEO location code (2000 plus the
 * ISO 3166-1 numeric code); the plugin names them by ISO 3166-1 alpha-2 code
 * and converts at the cloud boundary. The countries match the ones the
 * content brief offers.
 *
 * Shape: `{ country, language }`.
 *
 * @since 1.0.0
 */
final class RankTrackingLocale {

    /**
     * Option holding the saved setting.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const OPTION = 'statute_seo_rank_tracking_locale';

    /**
     * Country Statute Cloud uses when none is sent.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const DEFAULT_COUNTRY = 'US';

    /**
     * Language Statute Cloud uses when none is sent.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const DEFAULT_LANGUAGE = 'en';

    /**
     * Countries offered, ISO 3166-1 alpha-2 code to DataForSEO location code.
     *
     * @since 1.0.0
     *
     * @var array<string, int>
     */
    public const COUNTRIES = array(
        'AE' => 2784,
        'AR' => 2032,
        'AT' => 2040,
        'AU' => 2036,
        'BD' => 2050,
        'BE' => 2056,
        'BR' => 2076,
        'CA' => 2124,
        'CH' => 2756,
        'CL' => 2152,
        'CO' => 2170,
        'CZ' => 2203,
        'DE' => 2276,
        'DK' => 2208,
        'EG' => 2818,
        'ES' => 2724,
        'FI' => 2246,
        'FR' => 2250,
        'GB' => 2826,
        'GH' => 2288,
        'GR' => 2300,
        'HK' => 2344,
        'HU' => 2348,
        'ID' => 2360,
        'IE' => 2372,
        'IL' => 2376,
        'IN' => 2356,
        'IT' => 2380,
        'JP' => 2392,
        'KE' => 2404,
        'KR' => 2410,
        'MX' => 2484,
        'MY' => 2458,
        'NG' => 2566,
        'NL' => 2528,
        'NO' => 2578,
        'NZ' => 2554,
        'PH' => 2608,
        'PK' => 2586,
        'PL' => 2616,
        'PT' => 2620,
        'RO' => 2642,
        'SA' => 2682,
        'SE' => 2752,
        'SG' => 2702,
        'TH' => 2764,
        'TR' => 2792,
        'TW' => 2158,
        'UA' => 2804,
        'US' => 2840,
        'VN' => 2704,
        'ZA' => 2710,
    );

    /**
     * Languages offered, as ISO 639-1 codes.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public const LANGUAGES = array( 'ar', 'cs', 'da', 'de', 'el', 'en', 'es', 'fi', 'fr', 'hu', 'id', 'it', 'ja', 'ko', 'ms', 'nl', 'pl', 'pt', 'ro', 'sv', 'th', 'tr', 'uk', 'vi' );

    /**
     * The setting in use: the saved one, else the one of the site locale.
     *
     * @since 1.0.0
     *
     * @return array{country: string, language: string} Country and language codes.
     */
    public static function get(): array {
        $saved = get_option( self::OPTION, array() );
        $saved = is_array( $saved ) ? $saved : array();
        if ( self::valid( (string) ( $saved['country'] ?? '' ), (string) ( $saved['language'] ?? '' ) ) ) {
            return array(
                'country'  => (string) $saved['country'],
                'language' => (string) $saved['language'],
            );
        }

        return self::from_locale( (string) get_locale() );
    }

    /**
     * Save the setting.
     *
     * @since 1.0.0
     *
     * @param string $country  Country code, one of {@see self::COUNTRIES}.
     * @param string $language Language code, one of {@see self::LANGUAGES}.
     *
     * @return bool True when saved, false for a country or language not offered.
     */
    public static function save( string $country, string $language ): bool {
        if ( ! self::valid( $country, $language ) ) {
            return false;
        }

        update_option(
            self::OPTION,
            array(
                'country'  => $country,
                'language' => $language,
            ),
            false
        );

        return true;
    }

    /**
     * The setting a WordPress locale maps to.
     *
     * @since 1.0.0
     *
     * @param string $locale Locale, for example `en_GB` or `de_DE_formal`.
     *
     * @return array{country: string, language: string} Country and language codes; United States and English for the parts not offered.
     */
    public static function from_locale( string $locale ): array {
        $parts    = explode( '_', $locale );
        $language = strtolower( $parts[0] );
        $country  = strtoupper( $parts[1] ?? '' );

        return array(
            'country'  => isset( self::COUNTRIES[ $country ] ) ? $country : self::DEFAULT_COUNTRY,
            'language' => in_array( $language, self::LANGUAGES, true ) ? $language : self::DEFAULT_LANGUAGE,
        );
    }

    /**
     * DataForSEO location code of a country.
     *
     * @since 1.0.0
     *
     * @param string $country Country code, one of {@see self::COUNTRIES}.
     *
     * @return int Location code; United States for a country not offered.
     */
    public static function location_code( string $country ): int {
        return self::COUNTRIES[ $country ] ?? self::COUNTRIES[ self::DEFAULT_COUNTRY ];
    }

    /**
     * Country of a DataForSEO location code.
     *
     * @since 1.0.0
     *
     * @param int $location_code Location code.
     *
     * @return string Country code, or '' for a location not offered.
     */
    public static function country( int $location_code ): string {
        $country = array_search( $location_code, self::COUNTRIES, true );

        return false === $country ? '' : $country;
    }

    /**
     * Whether a country and language are offered.
     *
     * @since 1.0.0
     *
     * @param string $country  Country code.
     * @param string $language Language code.
     *
     * @return bool True when both are offered.
     */
    private static function valid( string $country, string $language ): bool {
        return isset( self::COUNTRIES[ $country ] ) && in_array( $language, self::LANGUAGES, true );
    }
}
