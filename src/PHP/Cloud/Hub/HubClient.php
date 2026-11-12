<?php
/**
 * Hub heartbeat client.
 *
 * @package StatuteSeo\Cloud\Hub
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud\Hub;

use StatuteSeo\Cloud\Account;
use StatuteSeo\Cloud\CredentialStore;
use StatuteSeo\Cloud\OAuthClient;
use StatuteSeo\Database;
use StatuteSeo\Services\ScoreHistoryService;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Sends daily hub heartbeat telemetry to the Statute Hub.
 *
 * Handles site enrollment (obtaining site_id and shared_secret from the hub),
 * assembles telemetry from locally-computed SEO aggregates, signs each request
 * with HMAC-SHA256, and POSTs to the hub heartbeat endpoint.
 *
 * On a 404 response that indicates the site record was dropped, re-enrollment
 * is attempted once before returning a WP_Error. An expired access token is
 * refreshed before each call, and a 401 triggers one refresh and retry.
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
    private const TIMEOUT = 10;

    /**
     * Plugin edition reported when nothing overrides it.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const DEFAULT_EDITION = 'free';

    /**
     * Plugin editions the hub recognises.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private const EDITIONS = array( 'free', 'pro' );

    /**
     * Cloud credential store (source of Account / bearer token).
     *
     * @since 1.0.0
     *
     * @var CredentialStore
     */
    private CredentialStore $store;

    /**
     * Hub enrollment credential store.
     *
     * @since 1.0.0
     *
     * @var HubCredentials
     */
    private HubCredentials $hub_credentials;

    /**
     * HMAC request signer.
     *
     * @since 1.0.0
     *
     * @var HubSigner
     */
    private HubSigner $signer;

    /**
     * OAuth client used to refresh an expired access token.
     *
     * @since 1.0.0
     *
     * @var OAuthClient
     */
    private OAuthClient $oauth;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param CredentialStore $store           Cloud credential store.
     * @param HubCredentials  $hub_credentials Hub enrollment credential store.
     * @param HubSigner       $signer          HMAC request signer.
     * @param OAuthClient     $oauth           OAuth client for token refresh.
     */
    public function __construct( CredentialStore $store, HubCredentials $hub_credentials, HubSigner $signer, OAuthClient $oauth ) {
        $this->store           = $store;
        $this->hub_credentials = $hub_credentials;
        $this->signer          = $signer;
        $this->oauth           = $oauth;
    }

    /**
     * Build the telemetry data payload for the heartbeat.
     *
     * Reads from the latest ScoreHistoryService snapshot (if available) and
     * counts unresolved broken links from the database. All five fields are
     * nullable: a missing snapshot yields null for the four snapshot-derived
     * fields; a missing broken-links table yields null for broken_links_count.
     *
     * Extra fields can be added through the `statute_seo_hub_telemetry`
     * filter. The five base fields always keep their computed values.
     *
     * @since 1.0.0
     *
     * @return array{seo_score: int|null, missing_meta_count: int|null, low_score_count: int|null, posts_with_audits: int|null, broken_links_count: int|null} Telemetry data, plus any extra fields added by the filter.
     */
    public function build_telemetry(): array {
        $series = ScoreHistoryService::get_series( 1 );
        $latest = $series ? end( $series ) : null;

        // Map each telemetry field to its source key in the score snapshot.
        $snapshot_map = array(
            'seo_score'          => 'avg_score',
            'missing_meta_count' => 'missing_meta',
            'low_score_count'    => 'low_score',
            'posts_with_audits'  => 'posts_audited',
        );

        $telemetry = array();
        foreach ( $snapshot_map as $field => $snapshot_key ) {
            $telemetry[ $field ] = ( is_array( $latest ) && isset( $latest[ $snapshot_key ] ) && is_numeric( $latest[ $snapshot_key ] ) )
                ? (int) $latest[ $snapshot_key ]
                : null;
        }

        $telemetry['broken_links_count'] = $this->count_broken_links();

        /**
         * Filter the telemetry data sent with each hub heartbeat.
         *
         * Lets an add-on such as Statute SEO Pro report extra fields. The
         * result is merged under the base fields: base keys always keep their
         * computed values and cannot be removed or overwritten, and only new
         * keys are added. A non-array return is ignored. Extra fields travel in
         * the heartbeat data object, which the hub stores as free-form JSON, so
         * keep them small and JSON-serialisable. Some data keys are validated
         * by the hub (for example modules_total or errors_24h must be
         * non-negative integers); an invalid value makes the hub reject the
         * whole heartbeat.
         *
         * @since 1.0.0
         *
         * @param array $telemetry Base telemetry fields.
         */
        $filtered = apply_filters( 'statute_seo_hub_telemetry', $telemetry );

        return $telemetry + ( is_array( $filtered ) ? $filtered : array() );
    }

    /**
     * Enroll this site with the hub if not already enrolled.
     *
     * POSTs to {hub}/sites/register with a Bearer token and the site's basic
     * info. On success the returned site_id and shared_secret are persisted via
     * HubCredentials. Idempotent: no-op when already enrolled. A 401 refreshes
     * the access token and retries once.
     *
     * @since 1.0.0
     *
     * @param bool $is_retry True when this is the retry after a token refresh.
     *
     * @return bool|WP_Error True on success (or already enrolled), WP_Error on failure.
     */
    public function enroll( bool $is_retry = false ): bool|WP_Error {
        if ( $this->hub_credentials->is_enrolled() ) {
            return true;
        }

        $account = $this->get_valid_account( $is_retry );
        if ( is_wp_error( $account ) ) {
            return $account;
        }

        $body = wp_json_encode(
            array(
                'site_name'      => get_bloginfo( 'name' ),
                'wp_version'     => get_bloginfo( 'version' ),
                'plugin_version' => defined( 'STATUTE_SEO_VERSION' ) ? STATUTE_SEO_VERSION : '',
                'plugin_edition' => $this->get_plugin_edition(),
            )
        );

        $response = wp_remote_post(
            $this->get_hub_base_url() . '/sites/register',
            array(
                'timeout'   => self::TIMEOUT,
                'sslverify' => apply_filters( 'statute_seo_sslverify', true ),
                'headers'   => array(
                    'Authorization'       => 'Bearer ' . $account->get_access_token(),
                    'Content-Type'        => 'application/json',
                    'Statute-API-Version' => '1',
                ),
                'body'      => $body,
            )
        );

        if ( is_wp_error( $response ) ) {
            return new WP_Error(
                'hub_unreachable',
                __( 'Statute Cloud enrollment failed: could not reach Statute Cloud.', 'statute-seo' )
            );
        }

        $status = (int) wp_remote_retrieve_response_code( $response );
        if ( 401 === $status && ! $is_retry ) {
            return $this->enroll( true );
        }

        if ( $status < 200 || $status >= 300 ) {
            return new WP_Error(
                'hub_enrollment_failed',
                sprintf(
                    /* translators: %d: HTTP status code */
                    __( 'Statute Cloud enrollment failed with status %d.', 'statute-seo' ),
                    $status
                )
            );
        }

        $decoded = json_decode( wp_remote_retrieve_body( $response ), true );
        if ( ! is_array( $decoded ) || empty( $decoded['site_id'] ) || empty( $decoded['shared_secret'] ) ) {
            return new WP_Error(
                'hub_invalid_response',
                __( 'Statute Cloud enrollment returned an unexpected response.', 'statute-seo' )
            );
        }

        $this->hub_credentials->save(
            (string) $decoded['site_id'],
            (string) $decoded['shared_secret']
        );

        return true;
    }

    /**
     * Send a heartbeat telemetry payload to the hub.
     *
     * No-op when the cloud account is not connected. Auto-enrolls if not yet
     * enrolled. On a 404 (site record dropped), re-enrolls once and retries.
     * Returns WP_Error on unrecoverable failure; never throws.
     *
     * @since 1.0.0
     *
     * @return bool|WP_Error True on success, WP_Error on failure.
     */
    public function send_heartbeat(): bool|WP_Error {
        if ( ! $this->store->is_connected() ) {
            return true;
        }

        if ( ! $this->hub_credentials->is_enrolled() ) {
            $enrolled = $this->enroll();
            if ( is_wp_error( $enrolled ) ) {
                return $enrolled;
            }
        }

        return $this->do_heartbeat( false );
    }

    /**
     * Execute the heartbeat HTTP request, retrying once after re-enrollment
     * (404) or a token refresh (401).
     *
     * @since 1.0.0
     *
     * @param bool $is_retry      True when this is a re-attempt.
     * @param bool $force_refresh True to refresh the access token before sending.
     *
     * @return bool|WP_Error True on success, WP_Error on failure.
     */
    private function do_heartbeat( bool $is_retry, bool $force_refresh = false ): bool|WP_Error {
        $account = $this->get_valid_account( $force_refresh );
        if ( is_wp_error( $account ) ) {
            return $account;
        }

        $site_id = $this->hub_credentials->get_site_id();
        $secret  = $this->hub_credentials->get_shared_secret();

        if ( null === $site_id || null === $secret ) {
            return new WP_Error(
                'hub_not_enrolled',
                __( 'Statute Cloud enrollment data is missing.', 'statute-seo' )
            );
        }

        $payload = array(
            'wp_version'     => get_bloginfo( 'version' ),
            'plugin_version' => defined( 'STATUTE_SEO_VERSION' ) ? STATUTE_SEO_VERSION : '',
            'plugin_edition' => $this->get_plugin_edition(),
            'data'           => $this->build_telemetry(),
        );

        $body    = wp_json_encode( $payload );
        $headers = $this->signer->sign( $body, $secret );

        $response = wp_remote_post(
            $this->get_hub_base_url() . '/sites/' . rawurlencode( $site_id ) . '/heartbeat',
            array(
                'timeout'   => self::TIMEOUT,
                'sslverify' => apply_filters( 'statute_seo_sslverify', true ),
                'headers'   => array(
                    'Authorization'           => 'Bearer ' . $account->get_access_token(),
                    'Content-Type'            => 'application/json',
                    'Statute-API-Version'     => '1',
                    'X-Statute-Hub-Timestamp' => (string) $headers['timestamp'],
                    'X-Statute-Hub-Nonce'     => $headers['nonce'],
                    'X-Statute-Hub-Sig'       => $headers['signature'],
                ),
                'body'      => $body,
            )
        );

        if ( is_wp_error( $response ) ) {
            return new WP_Error(
                'hub_unreachable',
                __( 'Statute Cloud sync failed: could not reach Statute Cloud.', 'statute-seo' )
            );
        }

        $status = (int) wp_remote_retrieve_response_code( $response );

        // Site record dropped — re-enroll once and retry.
        if ( 404 === $status && ! $is_retry ) {
            $this->hub_credentials->clear();
            $enrolled = $this->enroll();
            if ( is_wp_error( $enrolled ) ) {
                return $enrolled;
            }
            return $this->do_heartbeat( true );
        }

        // Token rejected (e.g. expired early) — refresh once and retry. A 401 for
        // a bad request signature is not a token problem, so it is not retried.
        if ( 401 === $status && ! $is_retry && ! $this->is_signature_rejection( $response ) ) {
            return $this->do_heartbeat( true, true );
        }

        if ( $status < 200 || $status >= 300 ) {
            return new WP_Error(
                'hub_heartbeat_failed',
                sprintf(
                    /* translators: %d: HTTP status code */
                    __( 'Statute Cloud sync failed with status %d.', 'statute-seo' ),
                    $status
                )
            );
        }

        return true;
    }

    /**
     * Return the plugin edition reported to the hub.
     *
     * Defaults to free. Any value outside the editions the hub recognises
     * falls back to free, so a bad filter value never reaches the hub.
     *
     * @since 1.0.0
     *
     * @return string One of the recognised editions.
     */
    private function get_plugin_edition(): string {
        /**
         * Filter the plugin edition sent at hub enrolment and with each heartbeat.
         *
         * Statute SEO Pro returns pro. Only free and pro are accepted; any
         * other value is reported as free.
         *
         * @since 1.0.0
         *
         * @param string $edition Plugin edition. Default free.
         */
        $edition = apply_filters( 'statute_seo_plugin_edition', self::DEFAULT_EDITION );

        return in_array( $edition, self::EDITIONS, true ) ? $edition : self::DEFAULT_EDITION;
    }

    /**
     * Return the connected account with a usable access token.
     *
     * Refreshes the token when $force_refresh is set after the hub rejected
     * it, or when it has expired and Statute Cloud is not marked unreachable.
     *
     * @since 1.0.0
     *
     * @param bool $force_refresh True to refresh even if the token looks valid.
     *
     * @return Account|WP_Error The account, or WP_Error when not connected or the refresh failed.
     */
    private function get_valid_account( bool $force_refresh = false ): Account|WP_Error {
        $account = $this->store->get_account();
        if ( ! $account ) {
            return new WP_Error(
                'not_connected',
                __( 'Statute Cloud is not connected.', 'statute-seo' )
            );
        }

        if ( $force_refresh ) {
            return $this->oauth->refresh_token( $account );
        }

        if ( $account->is_token_expired() ) {
            return $this->oauth->refresh_expired_token( $account );
        }

        return $account;
    }

    /**
     * Whether a 401 response came from the hub's HMAC check, not the token.
     *
     * @since 1.0.0
     *
     * @param array $response The wp_remote_post() response.
     *
     * @return bool True when the hub rejected the request signature.
     */
    private function is_signature_rejection( array $response ): bool {
        $decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );

        return is_array( $decoded ) && 'hub_hmac_invalid' === ( $decoded['error'] ?? '' );
    }

    /**
     * Count unresolved (broken) links from the broken-links table.
     *
     * Returns null when the table does not exist (e.g. older install that
     * has never run the activation hook). Uses $wpdb->prepare() for the
     * is_resolved value.
     *
     * @since 1.0.0
     *
     * @return int|null Count of rows with is_resolved = 0, or null when the table is absent.
     */
    private function count_broken_links(): ?int {
        $table = Database::get_broken_links_table();
        if ( ! Database::table_exists( $table ) ) {
            return null;
        }

        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table name from internal helper; value prepared below.
        $count = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE is_resolved = %d", 0 ) );
        return null !== $count ? (int) $count : null;
    }

    /**
     * Return the hub base URL, filterable for test overrides.
     *
     * The hub API lives on its own subdomain in production
     * (hub.statuteseo.com/v1/*), separate from the plugin API host.
     * Defaults to STATUTE_SEO_HUB_BASE_URL . '/v1'. Local development
     * (where the hub routes are path-based at {host}/hub/v1) can repoint
     * via the `statute_seo_hub_base_url` filter.
     *
     * @since 1.0.0
     *
     * @return string Hub base URL without trailing slash.
     */
    private function get_hub_base_url(): string {
        $default = ( defined( 'STATUTE_SEO_HUB_BASE_URL' ) ? STATUTE_SEO_HUB_BASE_URL : 'https://hub.statuteseo.com' ) . '/v1';
        $url     = apply_filters( 'statute_seo_hub_base_url', $default );
        return rtrim( (string) $url, '/' );
    }

    /**
     * Return the hub web app URL (the site users sign in to, e.g. for Billing).
     *
     * Separate from {@see self::get_hub_base_url()}, which points at the hub
     * API and includes its version path. Defaults to STATUTE_SEO_HUB_BASE_URL
     * and can be repointed via the `statute_seo_hub_web_url` filter.
     *
     * @since 1.0.0
     *
     * @return string Hub web URL without trailing slash.
     */
    public static function get_hub_web_url(): string {
        $url = apply_filters( 'statute_seo_hub_web_url', STATUTE_SEO_HUB_BASE_URL );
        return rtrim( (string) $url, '/' );
    }
}
