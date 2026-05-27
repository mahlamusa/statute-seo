<?php
/**
 * Statute Cloud connector boot class.
 *
 * @package StatuteSeo\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud;

use StatuteSeo\Cloud\Hub\HubClient;
use StatuteSeo\Cloud\Hub\HubStore;
use StatuteSeo\Cloud\Hub\ProInstaller;
use StatuteSeo\Cloud\Hub\ProOfferStore;
use StatuteSeo\Jobs\HubHeartbeatJob;
use StatuteSeo\Jobs\JobDispatcher;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Orchestrates the Cloud connector boot sequence.
 *
 * Registers:
 *   - The statute_seo_cloud_base_url filter default value.
 *   - The WebhookReceiver REST callback route.
 *   - Admin REST endpoints for connect / disconnect / account status.
 *
 * @since 1.0.0 Added as part of Phase B cloud connector.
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
     * SEO Hub membership state store.
     *
     * @since 1.0.0
     *
     * @var HubStore
     */
    private HubStore $hub_store;

    /**
     * SEO Hub telemetry client.
     *
     * @since 1.0.0
     *
     * @var HubClient
     */
    private HubClient $hub_client;

    /**
     * Pending Pro offer store.
     *
     * @since 1.0.0
     *
     * @var ProOfferStore
     */
    private ProOfferStore $pro_offers;

    /**
     * One-click Pro installer.
     *
     * @since 1.0.0
     *
     * @var ProInstaller
     */
    private ProInstaller $pro_installer;

    /**
     * Constructor; builds the full dependency graph.
     *
     * @since 1.0.0
     */
    public function __construct() {
        $this->store         = new CredentialStore();
        $this->oauth         = new OAuthClient( $this->store );
        $this->api_client    = new ApiClient( $this->store, $this->oauth );
        $this->webhook       = new WebhookReceiver( $this->store );
        $this->hub_store     = new HubStore();
        $this->hub_client    = new HubClient( $this->store, $this->hub_store );
        $this->pro_offers    = new ProOfferStore();
        $this->pro_installer = new ProInstaller( $this->store, $this->pro_offers );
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

        // Pro provisioning offer: admin notice + one-click install handler.
        add_action( 'admin_notices', array( $this, 'maybe_render_pro_offer_notice' ) );
        add_action( 'admin_post_statute_seo_install_pro', array( $this, 'handle_install_pro' ) );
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
            '/cloud/hub',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'rest_hub_status' ),
                'permission_callback' => array( $this, 'require_manage_options' ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/cloud/hub/enable',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'rest_hub_enable' ),
                'permission_callback' => array( $this, 'require_manage_options' ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/cloud/hub/disable',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'rest_hub_disable' ),
                'permission_callback' => array( $this, 'require_manage_options' ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/cloud/pro',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'rest_pro_status' ),
                'permission_callback' => array( $this, 'require_manage_options' ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/cloud/pro/install',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'rest_pro_install' ),
                'permission_callback' => array( $this, 'require_manage_options' ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/cloud/pro/dismiss',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'rest_pro_dismiss' ),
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
            $default_base = defined( 'STATUTE_SEO_OAUTH_BASE_URL' ) ? STATUTE_SEO_OAUTH_BASE_URL : 'https://connect.statuteseo.com';
            $base_url     = apply_filters( 'statute_seo_oauth_base_url', $default_base );
            wp_remote_post(
                rtrim( (string) $base_url, '/' ) . '/oauth/revoke',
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
     * Never returns tokens — only plan, balance, and connection state.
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
                'unreachable'    => $this->api_client->is_cloud_unreachable(),
            ),
            200
        );
    }

    /**
     * Return current SEO Hub membership status for the admin UI.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Unused; no parameters needed.
     *
     * @return WP_REST_Response Hub membership status response.
     */
    public function rest_hub_status( WP_REST_Request $request ): WP_REST_Response { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
        return new WP_REST_Response(
            array(
                'cloud_connected'   => null !== $this->store->get_account(),
                'enabled'           => $this->hub_store->is_enabled(),
                'registered'        => $this->hub_store->is_registered(),
                'site_id'           => $this->hub_store->get_site_id(),
                'last_heartbeat_at' => $this->hub_store->get_last_heartbeat_at(),
            ),
            200
        );
    }

    /**
     * Opt this site into read-only Hub membership.
     *
     * Requires a connected cloud account. Registers with the Hub (exchanging
     * the token for a per-site secret) and sends a first heartbeat so the
     * site appears in the agency dashboard immediately.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Unused; no parameters needed.
     *
     * @return WP_REST_Response|WP_Error Status response or error.
     */
    public function rest_hub_enable( WP_REST_Request $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
        if ( null === $this->store->get_account() ) {
            return new WP_Error(
                'statute_seo_hub_not_connected',
                __( 'Connect a Statute SEO cloud account before joining the Hub.', 'statute-seo' ),
                array( 'status' => 409 )
            );
        }

        $registration = $this->hub_client->register();
        if ( is_wp_error( $registration ) ) {
            return $registration;
        }

        // First heartbeat is best-effort; membership is already active.
        $this->hub_client->heartbeat();

        // Schedule the daily heartbeat immediately (idempotent).
        JobDispatcher::recurring( new HubHeartbeatJob() );

        return $this->rest_hub_status( $request );
    }

    /**
     * Opt this site out of Hub membership and forget all Hub state.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Unused; no parameters needed.
     *
     * @return WP_REST_Response Status response.
     */
    public function rest_hub_disable( WP_REST_Request $request ): WP_REST_Response {
        $this->hub_store->clear();
        JobDispatcher::unschedule( new HubHeartbeatJob() );

        return $this->rest_hub_status( $request );
    }

    /**
     * Return the pending Pro offer status for the admin UI.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Unused; no parameters needed.
     *
     * @return WP_REST_Response Pro offer status response.
     */
    public function rest_pro_status( WP_REST_Request $request ): WP_REST_Response { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
        $offer = $this->pro_offers->get();

        return new WP_REST_Response(
            array(
                'offer_pending' => null !== $offer,
                'version'       => null !== $offer ? (string) $offer['version'] : '',
            ),
            200
        );
    }

    /**
     * Install Pro from the pending offer (one-click).
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Unused; no parameters needed.
     *
     * @return WP_REST_Response|WP_Error Result response or error.
     */
    public function rest_pro_install( WP_REST_Request $request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
        $result = $this->pro_installer->install();
        if ( is_wp_error( $result ) ) {
            return $result;
        }

        return new WP_REST_Response( $result, 200 );
    }

    /**
     * Dismiss the pending Pro offer without installing.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Unused; no parameters needed.
     *
     * @return WP_REST_Response Success response.
     */
    public function rest_pro_dismiss( WP_REST_Request $request ): WP_REST_Response { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
        $this->pro_offers->clear();

        return new WP_REST_Response( array( 'dismissed' => true ), 200 );
    }

    /**
     * Render the admin notice offering a one-click Pro install.
     *
     * Shown only to capable admins when an offer is pending. The install is
     * triggered by an explicit button submit (admin-post + nonce), never
     * automatically.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function maybe_render_pro_offer_notice(): void {
        if ( ! current_user_can( 'manage_options' ) || ! $this->pro_offers->has() ) {
            return;
        }

        $offer   = $this->pro_offers->get();
        $version = null !== $offer ? (string) $offer['version'] : '';
        $action  = admin_url( 'admin-post.php' );

        echo '<div class="notice notice-info"><p>';
        echo esc_html__( 'Your agency has made Statute SEO Pro available for this site.', 'statute-seo' );
        if ( '' !== $version ) {
            echo ' ' . esc_html( sprintf( /* translators: %s: Pro version. */ __( 'Version %s.', 'statute-seo' ), $version ) );
        }
        echo '</p><p>';
        echo '<form method="post" action="' . esc_url( $action ) . '" style="display:inline;">';
        echo '<input type="hidden" name="action" value="statute_seo_install_pro" />';
        wp_nonce_field( 'statute_seo_install_pro' );
        echo '<button type="submit" class="button button-primary">' . esc_html__( 'Install Pro', 'statute-seo' ) . '</button>';
        echo '</form>';
        echo '</p></div>';
    }

    /**
     * Handle the one-click Pro install form submission.
     *
     * Verifies capability + nonce, runs the installer, and redirects back to
     * the dashboard with a status flag.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function handle_install_pro(): void {
        if ( ! current_user_can( 'manage_options' ) ) {
            wp_die( esc_html__( 'You are not allowed to install plugins.', 'statute-seo' ), '', array( 'response' => 403 ) );
        }

        check_admin_referer( 'statute_seo_install_pro' );

        $result   = $this->pro_installer->install();
        $redirect = admin_url( 'admin.php?page=statute-seo' );

        if ( is_wp_error( $result ) ) {
            $redirect = add_query_arg( 'pro_install_error', rawurlencode( $result->get_error_message() ), $redirect );
        } else {
            $redirect = add_query_arg( 'pro_installed', '1', $redirect );
        }

        wp_safe_redirect( $redirect );
        exit;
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
