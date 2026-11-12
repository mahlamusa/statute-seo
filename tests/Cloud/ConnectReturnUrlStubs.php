<?php
/**
 * WordPress URL helper stubs shared by the connect return URL tests.
 *
 * @package StatuteSeo\Tests\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Tests\Cloud;

use Brain\Monkey\Functions;

/**
 * Stubs the URL helpers ConnectReturnUrl uses for a site at https://example.test.
 *
 * @since 1.0.0
 */
final class ConnectReturnUrlStubs {

    /**
     * Register the stubs; call after Brain\Monkey setUp.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public static function register(): void {
        Functions\when( 'admin_url' )->alias(
            static function ( $path = '' ) {
                return 'https://example.test/wp-admin/' . ltrim( (string) $path, '/' );
            }
        );
        Functions\when( 'esc_url_raw' )->alias(
            static function ( $url ) {
                return preg_match( '#^https?://#', (string) $url ) || 0 === strpos( (string) $url, '/' ) ? (string) $url : '';
            }
        );
        Functions\when( 'wp_parse_url' )->alias( 'parse_url' );
        Functions\when( 'absint' )->alias(
            static function ( $value ) {
                return abs( (int) $value );
            }
        );
        Functions\when( 'wp_validate_redirect' )->alias(
            static function ( $url, $fallback ) {
                $host = wp_parse_url( $url, PHP_URL_HOST );
                return null === $host || 'example.test' === $host ? $url : $fallback;
            }
        );
        Functions\when( 'remove_query_arg' )->alias(
            static function ( array $keys, $url ) {
                $parts = explode( '?', $url, 2 );
                if ( ! isset( $parts[1] ) ) {
                    return $url;
                }
                parse_str( $parts[1], $args );
                $query = http_build_query( array_diff_key( $args, array_flip( $keys ) ) );
                return $parts[0] . ( '' !== $query ? '?' . $query : '' );
            }
        );
    }
}
