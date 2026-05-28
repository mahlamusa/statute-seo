<?php
/**
 * Statute Cloud OAuth 2.0 client.
 *
 * @package StatuteSeo\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Handles the OAuth 2.0 Authorization Code + PKCE flow for connecting to Statute Cloud.
 *
 * State and code_verifier are stored in 10-minute transients to bridge the
 * browser redirect round-trip. Token responses are handed directly to
 * CredentialStore after decoding.
 *
 * @since 1.0.0 Added as part of Phase B cloud connector.
 */
class OAuthClient {

    /**
     * Transient prefix for PKCE code verifiers keyed by state.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const VERIFIER_TRANSIENT = 'statute_seo_oauth_verifier_';

    /**
     * OAuth client_id sent to Statute Cloud. Matches the logical alias
     * registered in Connect's `config/statute.php` `public_clients`
     * map; Connect's `ResolveOauthClientAlias` middleware translates
     * this string to the actual `oauth_clients.id` bigint before
     * Passport sees the request.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const CLIENT_ID = 'statute-seo';

    /**
     * Credential store used to persist the account after token exchange.
     *
     * @since 1.0.0
     *
     * @var CredentialStore
     */
    private CredentialStore $store;

    /**
     * Admin URL to return the user to after a successful callback, captured
     * from the state transient during handle_callback().
     *
     * @since 1.0.0
     *
     * @var string
     */
    private string $return_to = '';

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param CredentialStore $store Credential store instance.
     */
    public function __construct( CredentialStore $store ) {
        $this->store = $store;
    }

    /**
     * The admin URL to return to after the last handled callback, if any.
     *
     * @since 1.0.0
     *
     * @return string Empty string when none was stored.
     */
    public function get_return_to(): string {
        return $this->return_to;
    }

    /**
     * Begin the authorization flow.
     *
     * Generates a PKCE code_verifier + code_challenge pair, stores the
     * verifier AND the chosen redirect_uri in a 10-minute transient
     * keyed by the state nonce, and returns the full authorization URL
     * to redirect the browser to. The redirect_uri must be persisted
     * because OAuth 2.0 (RFC 6749 §4.1.3) requires the token-exchange
     * step to re-supply the same value the authorization step used.
     *
     * The Statute Cloud also expects a `site_url` query param so the
     * resulting access token can be bound to a specific Site at the
     * consent step (one OAuth grant = one site enrollment).
     *
     * @since 1.0.0
     *
     * @param string $redirect_uri The admin URL the cloud will redirect back to.
     * @param string $site_url     The WordPress site URL (e.g. home_url('/')) being connected.
     * @param string $return_to    Admin URL to send the user back to after the callback completes.
     *
     * @return string The authorization URL to redirect the browser to.
     */
    public function start_authorization_flow( string $redirect_uri, string $site_url = '', string $return_to = '' ): string {
        $code_verifier  = $this->generate_code_verifier();
        $code_challenge = $this->derive_code_challenge( $code_verifier );
        $state          = bin2hex( random_bytes( 16 ) );

        // Store the verifier + the (fixed) redirect_uri so handle_callback()
        // can resupply the redirect_uri verbatim in the token request, plus
        // the admin URL to send the user back to once the callback completes.
        // Keeping the return destination here (not in the OAuth redirect_uri)
        // means one stable redirect_uri is registered for the client while the
        // user still lands back on whichever screen started the connect.
        set_transient(
            self::VERIFIER_TRANSIENT . $state,
            array(
                'verifier'     => $code_verifier,
                'redirect_uri' => $redirect_uri,
                'return_to'    => $return_to,
            ),
            600
        );

        $default_base = defined( 'STATUTE_SEO_OAUTH_BASE_URL' ) ? STATUTE_SEO_OAUTH_BASE_URL : 'https://connect.statuteseo.com';
        $base_url     = apply_filters( 'statute_seo_oauth_base_url', $default_base );
        $base_url     = rtrim( $base_url, '/' );

        $query = array(
            'response_type'         => 'code',
            'client_id'             => self::CLIENT_ID,
            'redirect_uri'          => rawurlencode( $redirect_uri ),
            'code_challenge'        => $code_challenge,
            'code_challenge_method' => 'S256',
            'state'                 => $state,
        );

        if ( '' !== $site_url ) {
            $query['site_url'] = $site_url;
        }

        return add_query_arg( $query, $base_url . '/oauth/authorize' );
    }

    /**
     * Handle the OAuth callback, exchange the code for tokens, and store the account.
     *
     * Verifies the state parameter against the stored transient, then POSTs to
     * the token endpoint with the code_verifier to complete PKCE verification.
     *
     * @since 1.0.0
     *
     * @param string $code  The authorization code returned by the cloud.
     * @param string $state The state nonce returned by the cloud (must match stored value).
     *
     * @return Account|WP_Error The connected account or a WP_Error on failure.
     */
    public function handle_callback( string $code, string $state ): Account|WP_Error {
        $stored = get_transient( self::VERIFIER_TRANSIENT . $state );
        if ( ! is_array( $stored ) || ! isset( $stored['verifier'], $stored['redirect_uri'] ) ) {
            return new WP_Error( 'invalid_state', __( 'OAuth state mismatch or expired. Please try connecting again.', 'statute-seo' ) );
        }
        delete_transient( self::VERIFIER_TRANSIENT . $state );

        $code_verifier   = (string) $stored['verifier'];
        $redirect_uri    = (string) $stored['redirect_uri'];
        $this->return_to = isset( $stored['return_to'] ) ? (string) $stored['return_to'] : '';

        $default_base = defined( 'STATUTE_SEO_OAUTH_BASE_URL' ) ? STATUTE_SEO_OAUTH_BASE_URL : 'https://connect.statuteseo.com';
        $base_url     = apply_filters( 'statute_seo_oauth_base_url', $default_base );
        $base_url     = rtrim( $base_url, '/' );
        $token_url    = $base_url . '/oauth/token';

        $response = wp_remote_post(
            $token_url,
            array(
                'timeout' => 15,
                'headers' => array(
                    'Content-Type'        => 'application/json',
                    'Statute-API-Version' => '1',
                ),
                'body'    => wp_json_encode(
                    array(
                        'grant_type'    => 'authorization_code',
                        'client_id'     => self::CLIENT_ID,
                        'code'          => $code,
                        // RFC 6749 §4.1.3 — token request MUST include the
                        // same redirect_uri that was used at /oauth/authorize.
                        'redirect_uri'  => $redirect_uri,
                        'code_verifier' => $code_verifier,
                    )
                ),
            )
        );

        if ( is_wp_error( $response ) ) {
            return new WP_Error(
                'token_request_failed',
                sprintf(
                    /* translators: %s: error message */
                    __( 'Failed to contact Statute Cloud: %s', 'statute-seo' ),
                    $response->get_error_message()
                )
            );
        }

        $status = (int) wp_remote_retrieve_response_code( $response );
        $body   = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( 200 !== $status || ! is_array( $body ) ) {
            return new WP_Error(
                'token_exchange_failed',
                __( 'Statute Cloud returned an unexpected response during token exchange.', 'statute-seo' )
            );
        }

        $account = new Account(
            $body['account_id'] ?? '',
            $body['email'] ?? '',
            $body['plan'] ?? 'free',
            $body['access_token'] ?? '',
            $body['refresh_token'] ?? '',
            $body['webhook_secret'] ?? '',
            time() + (int) ( $body['expires_in'] ?? DAY_IN_SECONDS ),
            1
        );

        $this->store->save_account( $account );

        /**
         * Fires after a successful Statute Cloud token exchange.
         *
         * Connecting to Statute Cloud is joining the Statute SEO Hub, so
         * listeners use the decoded response (which carries site_id +
         * hub_shared_secret) to register the site for read-only telemetry.
         *
         * @since 1.0.0
         *
         * @param array<string, mixed> $body The decoded token-exchange response.
         */
        do_action( 'statute_seo_cloud_connected', $body );

        return $account;
    }

    /**
     * Refresh the access token using the stored refresh_token.
     *
     * Also updates the webhook_secret if a new one is returned (cloud rotates
     * it on every token refresh per spec section 2.1).
     *
     * @since 1.0.0
     *
     * @param Account $account Current account with the refresh token.
     *
     * @return Account|WP_Error Updated account or WP_Error on failure.
     */
    public function refresh_token( Account $account ): Account|WP_Error {
        $default_base = defined( 'STATUTE_SEO_OAUTH_BASE_URL' ) ? STATUTE_SEO_OAUTH_BASE_URL : 'https://connect.statuteseo.com';
        $base_url     = apply_filters( 'statute_seo_oauth_base_url', $default_base );
        $base_url     = rtrim( $base_url, '/' );
        $token_url    = $base_url . '/oauth/token';

        $response = wp_remote_post(
            $token_url,
            array(
                'timeout' => 15,
                'headers' => array(
                    'Content-Type'        => 'application/json',
                    'Statute-API-Version' => '1',
                ),
                'body'    => wp_json_encode(
                    array(
                        'grant_type'    => 'refresh_token',
                        'refresh_token' => $account->get_refresh_token(),
                    )
                ),
            )
        );

        if ( is_wp_error( $response ) ) {
            return new WP_Error(
                'refresh_failed',
                sprintf(
                    /* translators: %s: error message */
                    __( 'Failed to refresh Statute Cloud token: %s', 'statute-seo' ),
                    $response->get_error_message()
                )
            );
        }

        $status = (int) wp_remote_retrieve_response_code( $response );
        $body   = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( 200 !== $status || ! is_array( $body ) ) {
            // Refresh failed — disconnect.
            $this->store->disconnect();
            return new WP_Error( 'refresh_failed', __( 'Statute Cloud token refresh failed. Please reconnect.', 'statute-seo' ) );
        }

        $updated = new Account(
            $account->get_account_id(),
            $account->get_email(),
            $body['plan'] ?? $account->get_plan(),
            $body['access_token'] ?? $account->get_access_token(),
            $body['refresh_token'] ?? $account->get_refresh_token(),
            $body['webhook_secret'] ?? $account->get_webhook_secret(),
            time() + (int) ( $body['expires_in'] ?? DAY_IN_SECONDS ),
            $account->get_api_version()
        );

        $this->store->save_account( $updated );

        return $updated;
    }

    /**
     * Generate a PKCE-compliant code verifier (43–128 URL-safe chars).
     *
     * @since 1.0.0
     *
     * @return string Code verifier string.
     */
    private function generate_code_verifier(): string {
        return rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
    }

    /**
     * Derive the S256 code challenge from the verifier.
     *
     * @since 1.0.0
     *
     * @param string $code_verifier The code verifier to hash.
     *
     * @return string Base64url-encoded SHA-256 hash of the verifier.
     */
    private function derive_code_challenge( string $code_verifier ): string {
        return rtrim( strtr( base64_encode( hash( 'sha256', $code_verifier, true ) ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
    }
}
