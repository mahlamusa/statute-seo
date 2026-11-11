<?php
/**
 * Site address Statute Cloud has for the connection.
 *
 * @package StatuteSeo\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud;

defined( 'ABSPATH' ) || exit;

/**
 * Remembers the site address Statute Cloud has for this connection and tells
 * whether the site has moved away from it.
 *
 * Statute Cloud sends AI results by webhook to the address the site had when
 * it connected. After a domain move, an http to https or www switch, or a
 * database cloned to another site, results would go to the old address and
 * the credits would be lost, so job submissions stop and the AI buttons ask
 * the user to reconnect. The address comes from the `site_url` of
 * GET /v1/account and is kept in an option, so the check works without a
 * cloud call, including for bulk actions and the on-publish meta job. Without
 * a `site_url` in the account response nothing is remembered and nothing is
 * blocked. Used by the API client, the cloud context, the connect callback
 * and the disconnect route.
 *
 * @since 1.0.0
 */
final class CloudSiteUrl {

    /**
     * Option holding the site address Statute Cloud reported.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const OPTION = 'statute_seo_cloud_site_url';

    /**
     * Remember the site address from a GET /v1/account response.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $account Account response.
     *
     * @return void
     */
    public static function remember( array $account ): void {
        $site_url = isset( $account['site_url'] ) && is_string( $account['site_url'] ) ? $account['site_url'] : '';
        if ( '' === $site_url ) {
            delete_option( self::OPTION );
            return;
        }
        if ( get_option( self::OPTION, '' ) !== $site_url ) {
            update_option( self::OPTION, $site_url, true );
        }
    }

    /**
     * Forget the remembered address, when the site connects again or disconnects.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public static function forget(): void {
        delete_option( self::OPTION );
    }

    /**
     * Whether this site's address differs from the one Statute Cloud has.
     *
     * WordPress gives an https home address on any request over TLS, even when
     * the home option is http, so a site connected from an https admin screen
     * is remembered with https. The same home reached over https is therefore
     * not a move, so cron, WP-CLI and http visits keep working. A switch from
     * http to https, or another host, path or port, is still a move.
     *
     * @since 1.0.0
     *
     * @return bool True when an address is remembered and it is not this site's address.
     */
    public static function has_moved(): bool {
        $site_url = get_option( self::OPTION, '' );
        if ( ! is_string( $site_url ) || '' === $site_url ) {
            return false;
        }

        return ! self::same( $site_url, home_url( '/' ) ) && ! self::same( $site_url, home_url( '/', 'https' ) );
    }

    /**
     * Whether two site addresses are the same.
     *
     * Ignores a trailing slash and the case of the scheme and host; the path
     * keeps its case.
     *
     * @since 1.0.0
     *
     * @param string $first  First address.
     * @param string $second Second address.
     *
     * @return bool True when both name the same site.
     */
    public static function same( string $first, string $second ): bool {
        return self::normalize( $first ) === self::normalize( $second );
    }

    /**
     * An address with a lower case scheme and host and no trailing slash.
     *
     * @since 1.0.0
     *
     * @param string $url Address.
     *
     * @return string Normalized address.
     */
    private static function normalize( string $url ): string {
        $url = rtrim( trim( $url ), '/' );
        if ( ! preg_match( '#^([a-z][a-z0-9+.-]*://)([^/?\#]*)(.*)$#i', $url, $parts ) ) {
            return $url;
        }

        return strtolower( $parts[1] . $parts[2] ) . $parts[3];
    }
}
