<?php
namespace StatuteSeo\Multilingual;

defined( 'ABSPATH' ) || exit;

/**
 * Validates hreflang attribute values.
 *
 * A value is a language code, an optional ISO 15924 script and an optional
 * ISO 3166-1 alpha-2 region, or the reserved x-default. Google treats the
 * value as case-insensitive, so the check does too.
 *
 * @since 1.0.0
 */
final class HreflangCode {

    /**
     * Pattern for a language, optional script and optional region.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const PATTERN = '/^[a-z]{2,3}(-[a-z]{4})?(-[a-z]{2})?$/iD';

    /**
     * Whether a value is a valid hreflang code.
     *
     * @since 1.0.0
     *
     * @param string $code The hreflang attribute value.
     *
     * @return bool True when the value is valid.
     */
    public static function is_valid( string $code ): bool {
        return 'x-default' === strtolower( $code ) || 1 === preg_match( self::PATTERN, $code );
    }
}
