<?php
/**
 * Statute Cloud API address check.
 *
 * @package StatuteSeo\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud;

defined( 'ABSPATH' ) || exit;

/**
 * Tells whether a URL Statute Cloud handed back points at the Statute Cloud API host.
 *
 * Used for the writing stream URL, which the browser sends its ticket to, and
 * for the signed URL of a generated image, which the site downloads into the
 * Media Library. A URL on any other scheme, host or port is refused, and an
 * image URL must also be a signed image download path.
 *
 * @since 1.0.0
 */
final class ApiUrl {

    /**
     * Whether a URL is on the same scheme, host and port as the API base URL.
     *
     * @since 1.0.0
     *
     * @param string $url  URL to check.
     * @param string $base Statute Cloud API base URL.
     *
     * @return bool True when scheme, host and port match and the URL carries no user name or password.
     */
    public static function is_on_api_host( string $url, string $base ): bool {
        // A backslash, whitespace or control character is read differently by PHP, HTTP clients and browsers, so it could reach another host.
        if ( 1 === preg_match( '/[\\\\\s\x00-\x1f\x7f]/', $url ) ) {
            return false;
        }

        $given = wp_parse_url( $url );
        $api   = wp_parse_url( $base );
        if ( ! is_array( $given ) || ! is_array( $api ) || empty( $given['host'] ) || empty( $api['host'] ) || isset( $given['user'] ) || isset( $given['pass'] ) ) {
            return false;
        }

        return ( $given['scheme'] ?? '' ) === ( $api['scheme'] ?? '' )
            && strtolower( $given['host'] ) === strtolower( $api['host'] )
            && ( $given['port'] ?? null ) === ( $api['port'] ?? null );
    }

    /**
     * Whether a URL is a signed Statute Cloud image download.
     *
     * Statute Cloud serves a generated image at
     * `/v1/images/<hour>/<uuid>.<jpg|png|webp>` with `expires` and `signature`
     * query parameters. Any other path on the API host, such as an API
     * endpoint, is refused, so the site only ever downloads generated images.
     *
     * @since 1.0.0
     *
     * @param string $url  URL to check.
     * @param string $base Statute Cloud API base URL.
     *
     * @return bool True for a signed image download URL on the API host.
     */
    public static function is_image_download( string $url, string $base ): bool {
        if ( ! self::is_on_api_host( $url, $base ) ) {
            return false;
        }

        $parts  = wp_parse_url( $url );
        $prefix = rtrim( (string) wp_parse_url( $base, PHP_URL_PATH ), '/' );
        $path   = '#^' . preg_quote( $prefix, '#' ) . '/v1/images/[0-9]{10}/[0-9a-f-]{36}\.(?:jpg|png|webp)$#D';
        if ( 1 !== preg_match( $path, (string) ( $parts['path'] ?? '' ) ) || isset( $parts['fragment'] ) ) {
            return false;
        }

        parse_str( (string) ( $parts['query'] ?? '' ), $query );

        return isset( $query['expires'], $query['signature'] )
            && is_string( $query['expires'] ) && ctype_digit( $query['expires'] )
            && is_string( $query['signature'] ) && '' !== $query['signature'];
    }
}
