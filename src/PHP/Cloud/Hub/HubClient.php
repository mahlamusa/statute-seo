<?php
/**
 * SEO Hub HTTP client.
 *
 * @package StatuteSeo\Cloud\Hub
 */

namespace StatuteSeo\Cloud\Hub;

use StatuteSeo\Cloud\CredentialStore;
use StatuteSeo\Services\ModuleRegistry;
use StatuteSeo\Services\ScoreHistoryService;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * HubClient.
 *
 * Read-only SEO Hub membership client for the free plugin. Performs two
 * calls against Statute Connect's site-originated telemetry surface:
 *
 *   - register():  POST /hub/v1/sites/register (Bearer) — exchanges the
 *                  cloud OAuth token for a per-site shared secret.
 *   - heartbeat(): POST /hub/v1/sites/{id}/heartbeat (Bearer + HMAC) —
 *                  pushes a health snapshot once per day.
 *
 * Telemetry only flows UP from site to hub.
 * capability and is intentionally absent here; the foundation lives in the
 * free plugin and Pro extends it.
 *
 * @since 1.0.0
 */
class HubClient {

    /**
     * Request timeout in seconds.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const TIMEOUT = 5;

    /**
     * Cloud OAuth credential store (provides the Bearer token).
     *
     * @since 1.0.0
     *
     * @var CredentialStore
     */
    private CredentialStore $credentials;

    /**
     * Hub membership state store (site id + shared secret).
     *
     * @since 1.0.0
     *
     * @var HubStore
     */
    private HubStore $hub;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param CredentialStore $credentials Cloud OAuth credential store.
     * @param HubStore        $hub         Hub membership state store.
     */
    public function __construct( CredentialStore $credentials, HubStore $hub ) {
        $this->credentials = $credentials;
        $this->hub         = $hub;
    }

    /**
     * Register this site with the Hub and persist the returned secret.
     *
     * Requires a connected cloud account (the Bearer token). On success the
     * Hub-assigned site id and per-site shared secret are stored encrypted
     * and the membership opt-in flag is set.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>|WP_Error Decoded response or error.
     */
    public function register() {
        $account = $this->credentials->get_account();
        if ( null === $account ) {
            return new WP_Error(
                'statute_seo_hub_not_connected',
                __( 'Connect a Statute SEO cloud account before joining the Hub.', 'statute-seo' )
            );
        }

        $payload = array(
            'site_name'      => (string) get_bloginfo( 'name' ),
            'wp_version'     => (string) get_bloginfo( 'version' ),
            'plugin_version' => STATUTE_SEO_VERSION,
        );

        $response = $this->post(
            $this->endpoint( '/hub/v1/sites/register' ),
            wp_json_encode( $payload ),
            array( 'Authorization' => 'Bearer ' . $account->get_access_token() )
        );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $code = (int) wp_remote_retrieve_response_code( $response );
        $body = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( 201 !== $code || ! is_array( $body ) || empty( $body['site_id'] ) || empty( $body['shared_secret'] ) ) {
            return new WP_Error(
                'statute_seo_hub_register_failed',
                __( 'The Hub rejected the registration request.', 'statute-seo' ),
                array( 'status' => $code )
            );
        }

        $this->hub->save_registration( (string) $body['site_id'], (string) $body['shared_secret'] );

        return $body;
    }

    /**
     * Send a signed health heartbeat to the Hub.
     *
     * Requires prior registration. The body is HMAC-SHA256 signed over the
     * canonical string "{timestamp}.{nonce}.{body}" using the raw shared
     * secret, matching Connect's inbound verifier.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>|WP_Error Decoded response or error.
     */
    public function heartbeat() {
        if ( ! $this->hub->is_registered() ) {
            return new WP_Error(
                'statute_seo_hub_not_registered',
                __( 'This site is not registered with the Hub.', 'statute-seo' )
            );
        }

        $account = $this->credentials->get_account();
        if ( null === $account ) {
            return new WP_Error(
                'statute_seo_hub_not_connected',
                __( 'The cloud account is no longer connected.', 'statute-seo' )
            );
        }

        $site_id = $this->hub->get_site_id();
        $secret  = $this->hub->get_shared_secret();
        if ( '' === $secret ) {
            return new WP_Error(
                'statute_seo_hub_secret_missing',
                __( 'The Hub shared secret could not be read. Re-register the site.', 'statute-seo' )
            );
        }

        $body      = (string) wp_json_encode( $this->build_telemetry() );
        $timestamp = (string) time();
        $nonce     = wp_generate_uuid4();
        $signature = 'sha256=' . hash_hmac( 'sha256', $timestamp . '.' . $nonce . '.' . $body, $secret );

        $response = $this->post(
            $this->endpoint( '/hub/v1/sites/' . rawurlencode( $site_id ) . '/heartbeat' ),
            $body,
            array(
                'Authorization'           => 'Bearer ' . $account->get_access_token(),
                'X-Statute-Hub-Sig'       => $signature,
                'X-Statute-Hub-Timestamp' => $timestamp,
                'X-Statute-Hub-Nonce'     => $nonce,
            )
        );

        if ( is_wp_error( $response ) ) {
            return $response;
        }

        $code    = (int) wp_remote_retrieve_response_code( $response );
        $decoded = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( 202 !== $code ) {
            return new WP_Error(
                'statute_seo_hub_heartbeat_failed',
                __( 'The Hub rejected the heartbeat.', 'statute-seo' ),
                array( 'status' => $code )
            );
        }

        $this->hub->touch_heartbeat();

        return is_array( $decoded ) ? $decoded : array();
    }

    /**
     * Build the read-only health telemetry payload.
     *
     * Reports what the free plugin can compute cheaply: module counts and
     * dependency health. The `data` array is filterable so the Pro plugin
     * (or other code) can enrich it with response times, error counts, and
     * licence expiry without the free plugin owning those concerns.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed>
     */
    private function build_telemetry(): array {
        $modules = ModuleRegistry::get_all();

        // Count only effectively-active modules (enabled AND dependencies
        // met). A module toggled on without its integration plugin installed
        // is dormant — its effective `enabled` is false — so it is neither
        // active nor an error.
        $active = array_filter( $modules, static fn ( array $module ): bool => ! empty( $module['enabled'] ) );

        /**
         * Filter the Hub heartbeat health data.
         *
         * @since 1.0.0
         *
         * @param array<string, mixed> $data The default telemetry data fields.
         */
        $data = apply_filters(
            'statute_seo_hub_heartbeat_data',
            array(
                'modules_total'           => count( $active ),
                // The free plugin has no per-module runtime error signal;
                // Pro enriches this via the filter above.
                'modules_with_errors'     => 0,
                'errors_24h'              => 0,
                'avg_response_ms'         => null,
                'behind_versions'         => 0,
                'license_expires_in_days' => null,
                'critical_issues_count'   => 0,
                'seo_score'               => $this->current_seo_score(),
            )
        );

        return array(
            'wp_version'     => (string) get_bloginfo( 'version' ),
            'plugin_version' => STATUTE_SEO_VERSION,
            'data'           => is_array( $data ) ? $data : array(),
        );
    }

    /**
     * The site's latest average SEO score, or null when no snapshot exists.
     *
     * Read from the rolling score-history snapshots so the Hub can surface
     * each site's content SEO score alongside operational health.
     *
     * @since 1.0.0
     *
     * @return int|null
     */
    private function current_seo_score(): ?int {
        $series = ScoreHistoryService::get_series( 1 );
        if ( empty( $series ) ) {
            return null;
        }

        $latest = end( $series );

        return isset( $latest['avg_score'] ) ? (int) $latest['avg_score'] : null;
    }

    /**
     * Resolve a Hub endpoint URL from the configured API base.
     *
     * @since 1.0.0
     *
     * @param string $path Endpoint path beginning with a slash.
     *
     * @return string
     */
    private function endpoint( string $path ): string {
        $default = defined( 'STATUTE_SEO_API_BASE_URL' ) ? STATUTE_SEO_API_BASE_URL : 'https://api.statuteseo.com';
        $base    = rtrim( (string) apply_filters( 'statute_seo_api_base_url', $default ), '/' );

        return $base . $path;
    }

    /**
     * Issue a JSON POST request with the shared header set.
     *
     * @since 1.0.0
     *
     * @param string                $url     Target URL.
     * @param string                $body    JSON-encoded request body.
     * @param array<string, string> $headers Additional request headers.
     *
     * @return array<string, mixed>|WP_Error Raw wp_remote_post result.
     */
    private function post( string $url, string $body, array $headers ) {
        return wp_remote_post(
            $url,
            array(
                'timeout' => self::TIMEOUT,
                'headers' => array_merge(
                    array(
                        'Content-Type'        => 'application/json',
                        'Accept'              => 'application/json',
                        'Statute-API-Version' => '1',
                    ),
                    $headers
                ),
                'body'    => $body,
            )
        );
    }
}
