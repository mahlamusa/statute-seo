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
 * State and code_verifier are stored in transients that live for
 * {@see self::PENDING_FLOW_TTL} to bridge the browser redirect round-trip.
 * Token responses are handed directly to CredentialStore after decoding.
 *
 * @since 1.0.0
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
     * Seconds a pending authorization flow stays usable.
     *
     * Long enough for a new user to register and verify their email address
     * on Statute Cloud mid-connect, since the site ownership challenge at
     * approve needs the pending flow. The flow stays single-use and bound to
     * its PKCE verifier.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const PENDING_FLOW_TTL = 60 * MINUTE_IN_SECONDS;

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
     * Option used as a cross-process lock while a token refresh is in flight.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const REFRESH_LOCK_OPTION = 'statute_seo_cloud_refresh_lock';

    /**
     * Seconds after which a refresh lock is treated as abandoned.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const REFRESH_LOCK_TTL = 30;

    /**
     * Seconds to wait for another request's refresh before giving up.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const REFRESH_WAIT_SECONDS = 5;

    /**
     * Seconds Statute Cloud stays marked unreachable after a refresh that can be retried.
     *
     * Statute Cloud accepts the just-rotated refresh token once more for up
     * to 24 hours when its answer was lost, as long as the new access token
     * it issued has not been used. The flag stays short anyway, so a site
     * whose refresh failed retries soon instead of staying cut off.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const REFRESH_RETRY_SECONDS = 30;

    /**
     * Credential store used to persist the account after token exchange.
     *
     * @since 1.0.0
     *
     * @var CredentialStore
     */
    private CredentialStore $store;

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
     * Begin the authorization flow.
     *
     * Generates a PKCE code_verifier + code_challenge pair, stores the
     * verifier AND the chosen redirect_uri in a transient
     * keyed by the state nonce, and returns the full authorization URL
     * to redirect the browser to. The redirect_uri must be persisted
     * because OAuth 2.0 (RFC 6749 §4.1.3) requires the token-exchange
     * step to re-supply the same value the authorization step used.
     *
     * The Statute Cloud also expects a `site_url` query param so the
     * resulting access token can be bound to a specific Site at the
     * consent step (one OAuth grant = one site enrollment).
     *
     * The `webhook_url` query param tells the cloud where to send job
     * results. It comes from rest_url(), so it carries the `?rest_route=`
     * form on sites with plain permalinks and follows a renamed REST prefix.
     * It is kept in the transient too, so handle_callback() can remember the
     * address the cloud was given.
     *
     * The validated return URL is kept in the same transient, never in the
     * authorization URL, so the callback can send the user back to the
     * screen they connected from.
     *
     * @since 1.0.0
     *
     * @param string $redirect_uri The admin URL the cloud will redirect back to.
     * @param string $site_url     The WordPress site URL (e.g. home_url('/')) being connected.
     * @param string $return_url   Validated admin screen to return to after connecting, or an empty string.
     *
     * @return string The authorization URL to redirect the browser to.
     */
    public function start_authorization_flow( string $redirect_uri, string $site_url, string $return_url ): string {
        $code_verifier  = $this->generate_code_verifier();
        $code_challenge = $this->derive_code_challenge( $code_verifier );
        $state          = bin2hex( random_bytes( 16 ) );
        $webhook_url    = rest_url( CloudSiteUrl::CALLBACK_ROUTE );

        // Store the verifier AND redirect_uri so handle_callback() can
        // resupply the redirect_uri verbatim in the token request.
        set_transient(
            self::VERIFIER_TRANSIENT . $state,
            array(
                'verifier'     => $code_verifier,
                'redirect_uri' => $redirect_uri,
                'return_url'   => $return_url,
                'webhook_url'  => $webhook_url,
            ),
            self::PENDING_FLOW_TTL
        );

        $base_url = $this->get_base_url();

        $query = array(
            'response_type'         => 'code',
            'client_id'             => self::CLIENT_ID,
            'redirect_uri'          => rawurlencode( $redirect_uri ),
            'code_challenge'        => $code_challenge,
            'code_challenge_method' => 'S256',
            'state'                 => $state,
            'webhook_url'           => rawurlencode( $webhook_url ),
        );

        if ( '' !== $site_url ) {
            $query['site_url'] = $site_url;
        }

        return add_query_arg( $query, $base_url . '/oauth/authorize' );
    }

    /**
     * Return the screen URL stored for an authorization flow.
     *
     * Reads without deleting, so it must run before handle_callback(),
     * which removes the transient.
     *
     * @since 1.0.0
     *
     * @param string $state The state nonce returned by the cloud.
     *
     * @return string The stored return URL, or an empty string when there is none.
     */
    public function get_return_url( string $state ): string {
        $stored = get_transient( self::VERIFIER_TRANSIENT . $state );

        return is_array( $stored ) && isset( $stored['return_url'] ) ? (string) $stored['return_url'] : '';
    }

    /**
     * Return the PKCE code challenge of a pending authorization flow.
     *
     * Statute Cloud signs its ownership challenge with this value, so the
     * site can tell the challenge belongs to a flow it started. Reads without
     * deleting: the OAuth callback still needs the verifier afterwards.
     *
     * @since 1.0.0
     *
     * @param string $state The state nonce sent with the authorization request.
     *
     * @return string|null The code challenge, or null when no flow is pending for the state.
     */
    public function pending_code_challenge( string $state ): ?string {
        $stored = get_transient( self::VERIFIER_TRANSIENT . $state );
        if ( ! is_array( $stored ) || ! isset( $stored['verifier'] ) || ! is_string( $stored['verifier'] ) || '' === $stored['verifier'] ) {
            return null;
        }

        return $this->derive_code_challenge( $stored['verifier'] );
    }

    /**
     * Handle the OAuth callback, exchange the code for tokens, and store the account.
     *
     * Verifies the state parameter against the stored transient, then POSTs to
     * the token endpoint with the code_verifier to complete PKCE verification.
     * Forgets the site address remembered for the previous connection, so a
     * site that reconnects after moving is not held back by its old address,
     * and remembers the callback address sent with this connection. Clears
     * the unreachable flag, since Statute Cloud just answered.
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
        if ( ! is_array( $stored ) || ! isset( $stored['verifier'], $stored['redirect_uri'], $stored['webhook_url'] ) ) {
            return new WP_Error( 'invalid_state', __( 'OAuth state mismatch or expired. Please try connecting again.', 'statute-seo' ) );
        }
        delete_transient( self::VERIFIER_TRANSIENT . $state );

        $code_verifier = (string) $stored['verifier'];
        $redirect_uri  = (string) $stored['redirect_uri'];

        $base_url  = $this->get_base_url();
        $token_url = $base_url . '/oauth/token';

        $response = wp_remote_post(
            $token_url,
            array(
                'timeout'   => 15,
                'sslverify' => apply_filters( 'statute_seo_sslverify', true ),
                'headers'   => array(
                    'Content-Type'        => 'application/json',
                    'Statute-API-Version' => '1',
                ),
                'body'      => wp_json_encode(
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
        delete_transient( ApiClient::UNREACHABLE_TRANSIENT );
        CloudSiteUrl::forget();
        CloudSiteUrl::remember_callback_url( (string) $stored['webhook_url'] );

        return $account;
    }

    /**
     * Refresh the access token using the stored refresh_token.
     *
     * Refreshes are serialized with a short lock: the cloud revokes every
     * token of the site when a refresh token is used twice, so two requests
     * refreshing at once would disconnect the site. A request that finds the
     * token already rotated by another request reuses that result.
     *
     * A request waiting for another request's refresh stops as soon as that
     * refresh disconnected the site (`refresh_failed`) or marked Statute
     * Cloud unreachable (`cloud_unreachable`), instead of waiting the full
     * wait time.
     *
     * @since 1.0.0
     *
     * @param Account $account Current account with the refresh token.
     *
     * @return Account|WP_Error Updated account or WP_Error on failure.
     */
    public function refresh_token( Account $account ): Account|WP_Error {
        $lock = $this->acquire_refresh_lock();
        if ( null === $lock ) {
            // Another request is refreshing; wait for its result.
            $deadline = microtime( true ) + self::REFRESH_WAIT_SECONDS;
            do {
                usleep( 250000 );
                $stored = $this->store->get_fresh_account();
                if ( null === $stored ) {
                    return $this->refresh_failed();
                }
                if ( $stored->get_refresh_token() !== $account->get_refresh_token() ) {
                    return $stored;
                }
                if ( $this->is_unreachable_now() ) {
                    return ApiClient::unreachable_error();
                }
            } while ( microtime( true ) < $deadline );

            return new WP_Error( 'refresh_in_progress', __( 'Statute Cloud is busy refreshing access. Please try again.', 'statute-seo' ) );
        }

        try {
            $rotated = $this->get_rotated_account( $account );

            return $rotated ? $rotated : $this->request_refresh( $account );
        } finally {
            OptionLock::release( self::REFRESH_LOCK_OPTION, $lock );
        }
    }

    /**
     * Refresh an expired access token unless Statute Cloud is marked unreachable.
     *
     * Used before a request when the stored token has expired, so requests
     * back off while the unreachable flag is set instead of each sending a
     * new refresh. A refresh after Statute Cloud rejected the token (a 401)
     * calls {@see self::refresh_token()} directly, since the cloud just answered.
     *
     * @since 1.0.0
     *
     * @param Account $account Current account with the refresh token.
     *
     * @return Account|WP_Error Updated account, `cloud_unreachable` while the flag is set, or the refresh error.
     */
    public function refresh_expired_token( Account $account ): Account|WP_Error {
        if ( $this->is_unreachable() ) {
            return ApiClient::unreachable_error();
        }

        return $this->refresh_token( $account );
    }

    /**
     * Take the refresh lock, replacing it when a previous holder died.
     *
     * Uses {@see OptionLock} so that of two overlapping requests only one sends the
     * refresh token: Connect revokes the whole token family when a refresh token is
     * presented twice.
     *
     * @since 1.0.0
     *
     * @return string|null Token of the lock this request now holds, or null when another request holds it.
     */
    private function acquire_refresh_lock(): ?string {
        return OptionLock::acquire( self::REFRESH_LOCK_OPTION, self::REFRESH_LOCK_TTL );
    }

    /**
     * Return the stored account when another request already rotated the token.
     *
     * @since 1.0.0
     *
     * @param Account $account The account this request started with.
     *
     * @return Account|null The newer stored account, or null when not rotated.
     */
    private function get_rotated_account( Account $account ): ?Account {
        $stored = $this->store->get_fresh_account();

        if ( $stored && $stored->get_refresh_token() !== $account->get_refresh_token() ) {
            return $stored;
        }

        return null;
    }

    /**
     * Exchange the refresh token for a new access token.
     *
     * Also updates the webhook_secret if a new one is returned (cloud rotates
     * it on every token refresh). Sends the public client_id, which the cloud
     * requires on every refresh_token grant.
     *
     * Only a 400 or 401 answer, which Connect gives when it rejects the
     * refresh token or the client, disconnects the site. A rate limit, a
     * server error, a non-JSON answer or a transport error keeps the account
     * so the next request can retry the refresh. A successful refresh clears
     * the unreachable flag.
     *
     * The new tokens are used only once they are read back from the store.
     * When they could not be saved, the site keeps the tokens it has and the
     * refresh counts as one that can be retried: Statute Cloud accepts the old
     * refresh token again while the new access token is unused.
     *
     * @since 1.0.0
     *
     * @param Account $account Current account with the refresh token.
     *
     * @return Account|WP_Error Updated account, `refresh_failed` after a rejection, or `cloud_unreachable` when the refresh can be retried or its tokens were not saved.
     */
    private function request_refresh( Account $account ): Account|WP_Error {
        $base_url  = $this->get_base_url();
        $token_url = $base_url . '/oauth/token';

        $response = wp_remote_post(
            $token_url,
            array(
                'timeout'   => 15,
                'sslverify' => apply_filters( 'statute_seo_sslverify', true ),
                'headers'   => array(
                    'Content-Type'        => 'application/json',
                    'Statute-API-Version' => '1',
                ),
                'body'      => wp_json_encode(
                    array(
                        'grant_type'    => 'refresh_token',
                        'client_id'     => self::CLIENT_ID,
                        'refresh_token' => $account->get_refresh_token(),
                    )
                ),
            )
        );

        if ( is_wp_error( $response ) ) {
            return $this->refresh_unavailable();
        }

        $status = (int) wp_remote_retrieve_response_code( $response );

        // Connect answers 400 or 401 only when it rejects the refresh token or the client.
        if ( 400 === $status || 401 === $status ) {
            $this->store->disconnect();
            return $this->refresh_failed();
        }

        $body = json_decode( wp_remote_retrieve_body( $response ), true );

        if ( 200 !== $status || ! is_array( $body ) ) {
            return $this->refresh_unavailable();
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
        $saved = $this->store->get_fresh_account();
        if ( null === $saved || $saved->get_access_token() !== $updated->get_access_token() || $saved->get_refresh_token() !== $updated->get_refresh_token() ) {
            return $this->refresh_unavailable();
        }
        delete_transient( ApiClient::UNREACHABLE_TRANSIENT );

        return $updated;
    }

    /**
     * Mark Statute Cloud unreachable for a short time after a refresh that can be retried.
     *
     * Sets the flag ApiClient sets for other temporary cloud failures, so
     * callers back off instead of retrying the refresh on every request, and
     * the error is not mistaken for a lost connection. The flag lasts
     * {@see self::REFRESH_RETRY_SECONDS} instead of five minutes, so the site
     * retries soon, well inside the time Statute Cloud still accepts the
     * rotated refresh token (up to 24 hours, while its new access token is
     * unused).
     *
     * @since 1.0.0
     *
     * @return WP_Error The `cloud_unreachable` error.
     */
    private function refresh_unavailable(): WP_Error {
        set_transient( ApiClient::UNREACHABLE_TRANSIENT, 1, self::REFRESH_RETRY_SECONDS );

        return new WP_Error(
            'cloud_unreachable',
            __( 'Statute Cloud unreachable — retry in 30 seconds. Check status at status.statuteseo.com.', 'statute-seo' )
        );
    }

    /**
     * Whether Statute Cloud is marked unreachable.
     *
     * @since 1.0.0
     *
     * @return bool True while the unreachable flag is set.
     */
    private function is_unreachable(): bool {
        return (bool) get_transient( ApiClient::UNREACHABLE_TRANSIENT );
    }

    /**
     * Whether Statute Cloud is marked unreachable, reading past this request's option cache.
     *
     * Without an external object cache a transient is stored as options, and
     * WordPress remembers a missing option for the rest of the request, so a
     * flag set by another request would never be seen while waiting. With an
     * external object cache the transient is read from that shared cache.
     *
     * @since 1.0.0
     *
     * @return bool True while the unreachable flag is set.
     */
    private function is_unreachable_now(): bool {
        if ( ! wp_using_ext_object_cache() ) {
            wp_cache_delete( 'notoptions', 'options' );
            wp_cache_delete( '_transient_' . ApiClient::UNREACHABLE_TRANSIENT, 'options' );
            wp_cache_delete( '_transient_timeout_' . ApiClient::UNREACHABLE_TRANSIENT, 'options' );
        }

        return $this->is_unreachable();
    }

    /**
     * Build the error returned after the refresh token was rejected and the site disconnected.
     *
     * @since 1.0.0
     *
     * @return WP_Error The `refresh_failed` error.
     */
    private function refresh_failed(): WP_Error {
        return new WP_Error( 'refresh_failed', __( 'Statute Cloud token refresh failed. Please reconnect.', 'statute-seo' ) );
    }

    /**
     * Ask Statute Cloud to revoke an access token.
     *
     * Best effort with a short timeout: the response, including a transport
     * error, is ignored so a slow or unreachable cloud never blocks the
     * caller (disconnecting, or uninstalling the plugin).
     *
     * @since 1.0.0
     *
     * @param string $access_token The access token to revoke.
     *
     * @return void
     */
    public function revoke_token( string $access_token ): void {
        wp_remote_post(
            $this->get_base_url() . '/oauth/revoke',
            array(
                'timeout' => 5,
                'headers' => array(
                    'Content-Type'        => 'application/json',
                    'Statute-API-Version' => '1',
                ),
                'body'    => wp_json_encode( array( 'token' => $access_token ) ),
            )
        );
    }

    /**
     * Get the OAuth base URL.
     *
     * @since 1.0.0
     *
     * @return string The resolved and normalized base URL.
     */
    public function get_base_url(): string {
        $default_base = defined( 'STATUTE_SEO_OAUTH_BASE_URL' ) ? STATUTE_SEO_OAUTH_BASE_URL : 'https://connect.statuteseo.com';
        $base_url     = apply_filters( 'statute_seo_oauth_base_url', $default_base );
        return rtrim( (string) $base_url, '/' );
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
