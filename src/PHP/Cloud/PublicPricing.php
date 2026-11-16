<?php
/**
 * Statute Cloud public price list.
 *
 * @package StatuteSeo\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud;

defined( 'ABSPATH' ) || exit;

/**
 * Reads the public price list Statute Cloud publishes at `GET /v1/pricing`.
 *
 * The endpoint needs no token, so a site that has not connected yet can
 * show what each AI action costs and how many free credits a new account
 * gets. Used by the cloud context for the AI page Connect view, the Connect
 * dialog and the AI buttons while the site is not connected.
 *
 * The answer is cached in a transient for an hour. A failure (no answer, an
 * error status or a body without a `pricing` block, for example a Statute
 * Cloud that does not publish the list yet) is cached for a few minutes and
 * reported as an empty list, so the plugin shows no prices instead of an
 * error and does not call the cloud on every page load. A failure never
 * marks Statute Cloud unreachable: the AI features of a connected site do
 * not depend on this list.
 *
 * @since 1.0.0
 */
final class PublicPricing {

    /**
     * Transient holding the cached price list, or an empty array after a failure.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const CACHE_TRANSIENT = 'statute_seo_cloud_public_pricing';

    /**
     * How long a price list is cached, in seconds.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const CACHE_TTL = HOUR_IN_SECONDS;

    /**
     * How long a failed lookup is cached, in seconds.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const ERROR_TTL = 5 * MINUTE_IN_SECONDS;

    /**
     * Request timeout in seconds.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const TIMEOUT = 5;

    /**
     * The price list, from the cache and optionally from Statute Cloud.
     *
     * @since 1.0.0
     *
     * @param bool $allow_fetch Whether Statute Cloud may be called when nothing is cached.
     *
     * @return array<string, mixed>|null The decoded price list, an empty array when it is unavailable, or null when nothing is cached and fetching is not allowed.
     */
    public function get( bool $allow_fetch ): ?array {
        $cached = get_transient( self::CACHE_TRANSIENT );
        if ( is_array( $cached ) ) {
            return $cached;
        }

        return $allow_fetch ? $this->fetch() : null;
    }

    /**
     * Call GET /v1/pricing and cache the result.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed> The decoded price list, or an empty array on failure.
     */
    private function fetch(): array {
        $response = wp_remote_get(
            self::base_url() . '/v1/pricing',
            array(
                'timeout'    => self::TIMEOUT,
                'sslverify'  => apply_filters( 'statute_seo_sslverify', true ),
                // The default WordPress user agent carries the site address; the public price list needs no site data.
                'user-agent' => 'Statute SEO/' . STATUTE_SEO_VERSION,
                'headers'    => array(
                    'Accept'              => 'application/json',
                    'Statute-API-Version' => '1',
                ),
            )
        );

        $list = is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response )
            ? null
            : json_decode( wp_remote_retrieve_body( $response ), true );

        if ( ! is_array( $list ) || ! isset( $list['pricing'] ) || ! is_array( $list['pricing'] ) ) {
            set_transient( self::CACHE_TRANSIENT, array(), self::ERROR_TTL );

            return array();
        }

        $list = array_intersect_key( $list, array_flip( array( 'pricing', 'free_bonus_credits', 'rankings' ) ) );
        set_transient( self::CACHE_TRANSIENT, $list, self::CACHE_TTL );

        return $list;
    }

    /**
     * The Statute Cloud API base URL, the same one the API client calls.
     *
     * @since 1.0.0
     *
     * @return string Base URL without a trailing slash.
     */
    private static function base_url(): string {
        $default = defined( 'STATUTE_SEO_API_BASE_URL' ) ? STATUTE_SEO_API_BASE_URL : 'https://api.statuteseo.com';

        return rtrim( (string) apply_filters( 'statute_seo_api_base_url', $default ), '/' );
    }
}
