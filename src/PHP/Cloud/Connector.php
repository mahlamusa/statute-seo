<?php
/**
 * Statute Cloud connector boot class.
 *
 * @package StatuteSeo\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud;

use StatuteSeo\Cloud\Hub\HubClient;
use StatuteSeo\Cloud\Hub\HubCredentials;
use StatuteSeo\Cloud\Hub\HubSigner;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WP_Error;
use StatuteSeo\Optimize\OptimizePricing;

defined( 'ABSPATH' ) || exit;

/**
 * Orchestrates the Cloud connector boot sequence.
 *
 * Registers:
 *   - The statute_seo_cloud_base_url filter default value.
 *   - The WebhookReceiver REST callback route.
 *   - Admin REST endpoints for connect / disconnect / account status.
 *
 * @since 1.0.0
 */
final class Connector {

    /**
     * Credential store singleton.
     *
     * @since 1.0.0
     *
     * @var CredentialStore
     */
    private CredentialStore $store;

    /**
     * OAuth client for authorization flow.
     *
     * @since 1.0.0
     *
     * @var OAuthClient
     */
    private OAuthClient $oauth;

    /**
     * HTTP client for cloud API calls.
     *
     * @since 1.0.0
     *
     * @var ApiClient
     */
    private ApiClient $api_client;

    /**
     * Webhook receiver for cloud callbacks.
     *
     * @since 1.0.0
     *
     * @var WebhookReceiver
     */
    private WebhookReceiver $webhook;

    /**
     * Constructor; builds the full dependency graph.
     *
     * @since 1.0.0
     */
    public function __construct() {
        $this->store      = new CredentialStore();
        $this->oauth      = new OAuthClient( $this->store );
        $this->api_client = new ApiClient( $this->store, $this->oauth );
        $this->webhook    = new WebhookReceiver( $this->store );
    }

    /**
     * Register all hooks and routes needed by the connector.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_action( 'rest_api_init', array( $this, 'register_rest_routes' ) );

        // Handle the OAuth callback that arrives in the admin URL query string.
        add_action( 'admin_init', array( $this, 'maybe_handle_oauth_callback' ) );
    }

    /**
     * Register all cloud-related REST API routes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_rest_routes(): void {
        // Server-to-server webhook route (no capability check — HMAC auth).
        $this->webhook->register_routes();

        // Admin-facing cloud management routes.
        register_rest_route(
            'statute-seo/v1',
            '/cloud/connect',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'rest_connect' ),
                'permission_callback' => array( $this, 'require_manage_options' ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/cloud/disconnect',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'rest_disconnect' ),
                'permission_callback' => array( $this, 'require_manage_options' ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/cloud/account',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'rest_get_account' ),
                'permission_callback' => array( $this, 'require_manage_options' ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/cloud/sync',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'rest_sync' ),
                'permission_callback' => array( $this, 'require_manage_options' ),
            )
        );
    }

    /**
     * Start the OAuth authorization flow and return the redirect URL.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Unused; no parameters needed.
     *
     * @return WP_REST_Response Response containing the authorization URL.
     */
    public function rest_connect( WP_REST_Request $request ): WP_REST_Response {
        $return_page = sanitize_key( (string) $request->get_param( 'return_page' ) );
        if ( '' === $return_page || 0 !== strpos( $return_page, 'statute-seo' ) ) {
            // Only allow Statute SEO admin pages as return targets; default
            // to the Dashboard for everything else.
            $return_page = 'statute-seo';
        }

        $redirect_uri  = admin_url( 'admin.php?page=' . $return_page . '&statute_cloud_oauth=1' );
        $site_url      = (string) home_url( '/' );
        $authorize_url = $this->oauth->start_authorization_flow( $redirect_uri, $site_url );

        return new WP_REST_Response(
            array( 'authorize_url' => $authorize_url ),
            200
        );
    }

    /**
     * Revoke the cloud connection and clear stored credentials.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Unused; no parameters needed.
     *
     * @return WP_REST_Response Success response.
     */
    public function rest_disconnect( WP_REST_Request $request ): WP_REST_Response { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
        $account = $this->store->get_account();
        if ( $account ) {
            // Best-effort token revocation; errors are intentionally ignored.
            $base_url = $this->oauth->get_base_url();
            wp_remote_post(
                $base_url . '/oauth/revoke',
                array(
                    'timeout' => 5,
                    'headers' => array(
                        'Content-Type'        => 'application/json',
                        'Statute-API-Version' => '1',
                    ),
                    'body'    => wp_json_encode( array( 'token' => $account->get_access_token() ) ),
                )
            );
        }

        $this->store->disconnect();

        return new WP_REST_Response( array( 'disconnected' => true ), 200 );
    }

    /**
     * Return current cloud account status for the admin UI.
     *
     * Never returns tokens — only plan, balance, optimize pricing, and connection state.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Unused; no parameters needed.
     *
     * @return WP_REST_Response Account status response.
     */
    public function rest_get_account( WP_REST_Request $request ): WP_REST_Response { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
        $account = $this->store->get_account();

        if ( ! $account ) {
            return new WP_REST_Response(
                array(
                    'connected' => false,
                ),
                200
            );
        }

        // Live balance: call /v1/account on each render. Cloud is the source of
        // truth for credits; nothing is cached locally.
        $live = $this->api_client->get_account();

        return new WP_REST_Response(
            array(
                'connected'      => true,
                'email'          => $account->get_email(),
                'plan'           => is_array( $live ) && isset( $live['plan'] ) ? (string) $live['plan'] : $account->get_plan(),
                'credit_balance' => is_array( $live ) && isset( $live['credit_balance'] ) ? (int) $live['credit_balance'] : null,
                'pricing'        => array( 'optimize' => OptimizePricing::from_account( $live ) ),
                'unreachable'    => $this->api_client->is_cloud_unreachable(),
            ),
            200
        );
    }

    /**
     * Push the latest site telemetry up to Statute Cloud on demand.
     *
     * Wires the topbar "Sync" button to the same heartbeat the daily scheduler
     * sends, letting an admin force an immediate sync instead of waiting for the
     * next cron run. Requires an active cloud connection.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Unused; no parameters needed.
     *
     * @return WP_REST_Response Sync result with a `synced` flag.
     */
    public function rest_sync( WP_REST_Request $request ): WP_REST_Response { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
        if ( ! $this->store->is_connected() ) {
            return new WP_REST_Response(
                array(
                    'synced'  => false,
                    'message' => __( 'Connect to Statute Cloud before syncing.', 'statute-seo' ),
                ),
                409
            );
        }

        $hub_client = new HubClient( $this->store, new HubCredentials(), new HubSigner(), $this->oauth );
        $result     = $hub_client->send_heartbeat();

        if ( is_wp_error( $result ) ) {
            return new WP_REST_Response(
                array(
                    'synced'  => false,
                    'message' => $result->get_error_message(),
                ),
                502
            );
        }

        return new WP_REST_Response(
            array(
                'synced'    => true,
                'synced_at' => current_time( 'mysql', true ),
            ),
            200
        );
    }

    /**
     * Detect and process the OAuth callback query parameters in the admin URL.
     *
     * Runs on admin_init. If ?statute_cloud_oauth=1&code=...&state=... is
     * present, completes the token exchange and redirects back to the settings
     * page without the OAuth params.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function maybe_handle_oauth_callback(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            return;
        }

        // phpcs:disable WordPress.Security.NonceVerification.Recommended
        if ( empty( $_GET['statute_cloud_oauth'] ) ) {
            return;
        }

        $code  = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['code'] ) ) : '';
        $state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( (string) $_GET['state'] ) ) : '';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended

        if ( '' === $code || '' === $state ) {
            return;
        }

        $result = $this->oauth->handle_callback( $code, $state );

        // Redirect back to whichever Statute SEO page kicked off the OAuth
        // flow — falls back to the Dashboard for unknown / missing pages.
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only read of the admin page slug.
        $return_page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( (string) $_GET['page'] ) ) : 'statute-seo';
        if ( 0 !== strpos( $return_page, 'statute-seo' ) ) {
            $return_page = 'statute-seo';
        }
        $redirect = admin_url( 'admin.php?page=' . $return_page );

        if ( is_wp_error( $result ) ) {
            $redirect = add_query_arg( 'cloud_error', rawurlencode( $result->get_error_message() ), $redirect );
        } else {
            $redirect = add_query_arg( 'cloud_connected', '1', $redirect );
        }

        wp_safe_redirect( $redirect );
        exit;
    }

    /**
     * Permission callback for admin-only routes.
     *
     * @since 1.0.0
     *
     * @return bool True when the current user has manage_options.
     */
    public function require_manage_options(): bool {
        return current_user_can( 'manage_options' );
    }

    /**
     * Return the ApiClient instance for use by other parts of the plugin.
     *
     * @since 1.0.0
     *
     * @return ApiClient The API client.
     */
    public function get_api_client(): ApiClient {
        return $this->api_client;
    }
}
