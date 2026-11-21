<?php
/**
 * Hreflang code validation.
 *
 * @package StatuteSeo\Multilingual
 * @since   1.0.0
 */

namespace StatuteSeo\Multilingual;

defined( 'ABSPATH' ) || exit;

/**
 * Validates hreflang attribute values against Google's rules.
 *
 * Google supports a two-letter ISO 639-1 language, an optional ISO 15924
 * script and an optional ISO 3166-1 alpha-2 region, or the reserved
 * x-default, and treats the value as case-insensitive. Its hreflang guide
 * (https://developers.google.com/search/docs/specialty/international/localized-versions)
 * says: "Only language codes listed in ISO 639-1 and region codes listed in
 * ISO 3166-1 Alpha 2 are supported; other codes that aren't listed in those
 * standards, such as es-419, aren't supported." Three-letter languages and
 * numeric regions are well-formed BCP 47, so they get their own results to
 * explain why Google ignores them. A three-letter language that has an
 * ISO 639-1 code gets a separate result, so the audit can name the code to
 * use instead.
 *
 * @since 1.0.0
 */
final class HreflangCode {

    /**
     * The code is supported by Google.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const VALID = 'valid';

    /**
     * The code is not a language tag at all.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const MALFORMED = 'malformed';

    /**
     * The code uses a three-letter language, which Google does not support.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const THREE_LETTER_LANGUAGE = 'three_letter_language';

    /**
     * The code uses a three-letter language that has an ISO 639-1 code.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const REPLACEABLE_LANGUAGE = 'replaceable_language';

    /**
     * The code uses a numeric region, which Google does not support.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const NUMERIC_REGION = 'numeric_region';

    /**
     * Pattern for a language, optional script and optional region.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const PATTERN = '/^([a-z]{2,3})(-[a-z]{4})?(-([a-z]{2}|[0-9]{3}))?$/iD';

    /**
     * Check a hreflang value.
     *
     * @since 1.0.0
     *
     * @param string $code The hreflang attribute value.
     *
     * @return string One of the VALID, MALFORMED, REPLACEABLE_LANGUAGE, THREE_LETTER_LANGUAGE or NUMERIC_REGION constants.
     */
    public static function check( string $code ): string {
        if ( 'x-default' === strtolower( $code ) ) {
            return self::VALID;
        }

        if ( 1 !== preg_match( self::PATTERN, $code, $parts ) ) {
            return self::MALFORMED;
        }

        if ( 3 === strlen( $parts[1] ) ) {
            return '' === TwoLetterLanguage::for_code( $parts[1] ) ? self::THREE_LETTER_LANGUAGE : self::REPLACEABLE_LANGUAGE;
        }

        if ( isset( $parts[4] ) && ctype_digit( $parts[4] ) ) {
            return self::NUMERIC_REGION;
        }

        return self::VALID;
    }
}
