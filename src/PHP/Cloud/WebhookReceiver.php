<?php
/**
 * Statute Cloud webhook receiver.
 *
 * @package StatuteSeo\Cloud
 * @since   1.0.0
 */

namespace StatuteSeo\Cloud;

use StatuteSeo\Cloud\Jobs\AnalyzeReadabilityHandler;
use StatuteSeo\Cloud\Jobs\AuditJobHandler;
use StatuteSeo\Cloud\Jobs\BulkOptimizeHandler;
use StatuteSeo\Cloud\Jobs\GenerateMetaHandler;
use StatuteSeo\Cloud\Jobs\KeywordResearchHandler;
use StatuteSeo\Cloud\Jobs\OptimizeJobHandler;
use StatuteSeo\Cloud\Jobs\SuggestKeywordsHandler;
use StatuteSeo\Cloud\Hub\ProOfferStore;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Registers and handles POST /wp-json/statute-seo/v1/cloud-callback/{job_id}.
 *
 * Authentication is NOT WP-capability based. The endpoint is accessible by
 * the Statute Cloud server-to-server with no WP user session. Access is granted
 * only when:
 *   1. A connected account exists (statute_seo_cloud_account.connected === true).
 *   2. HMAC-SHA256 signature, timestamp window (±5 min), and nonce replay check
 *      all pass against the stored webhook_secret.
 *
 * @since 1.0.0 Added as part of Phase B cloud connector.
 */
final class WebhookReceiver {

    /**
     * Timestamp tolerance window in seconds (±5 minutes).
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const TIMESTAMP_TOLERANCE = 300;

    /**
     * Transient TTL for replay-protection nonces (10 minutes).
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const NONCE_TTL = 600;

    /**
     * Credential store for connected-account and secret lookup.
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
     * Register the REST route with WordPress.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_routes(): void {
        register_rest_route(
            'statute-seo/v1',
            '/cloud-callback/(?P<job_id>[a-zA-Z0-9_-]+)',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'handle' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );
    }

    /**
     * Permission callback: requires a connected account AND valid HMAC signature.
     *
     * Checks nonce replay first (cheap), then timestamp window, then HMAC.
     * Returns true only when all three pass.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request The incoming REST request.
     *
     * @return bool True when the request is authenticated.
     */
    public function check_permission( WP_REST_Request $request ): bool {
        if ( ! $this->store->is_connected() ) {
            return false;
        }

        $account = $this->store->get_account();
        if ( ! $account ) {
            return false;
        }

        $signature = $request->get_header( 'x-statute-signature' );
        $timestamp = $request->get_header( 'x-statute-timestamp' );
        $nonce     = $request->get_header( 'x-statute-nonce' );

        if ( ! $signature || ! $timestamp || ! $nonce ) {
            return false;
        }

        // Replay protection: reject repeated nonces within the TTL window.
        $nonce_key = 'statute_seo_webhook_nonce_' . sanitize_key( $nonce );
        if ( get_transient( $nonce_key ) ) {
            status_header( 409 );
            return false;
        }

        // Timestamp window check.
        $ts  = (int) $timestamp;
        $now = time();
        if ( abs( $now - $ts ) > self::TIMESTAMP_TOLERANCE ) {
            return false;
        }

        // HMAC verification.
        $body        = $request->get_body();
        $expected    = 'sha256=' . hash_hmac( 'sha256', $timestamp . '.' . $body, $account->get_webhook_secret() );
        $sig_matches = hash_equals( $expected, $signature );

        if ( ! $sig_matches ) {
            return false;
        }

        // Store nonce to prevent replay.
        set_transient( $nonce_key, 1, self::NONCE_TTL );

        return true;
    }

    /**
     * Handle a validated webhook callback from Statute Cloud.
     *
     * Looks up the pending job, dispatches to the appropriate handler, and
     * removes the job from the pending list.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request The validated REST request.
     *
     * @return WP_REST_Response Response sent back to the cloud.
     */
    public function handle( WP_REST_Request $request ): WP_REST_Response {
        $job_id  = sanitize_text_field( $request->get_param( 'job_id' ) );
        $payload = $request->get_json_params();

        if ( ! is_array( $payload ) ) {
            return new WP_REST_Response( array( 'error' => 'Invalid payload' ), 400 );
        }

        $jobs = get_option( ApiClient::PENDING_JOBS_OPTION, array() );
        if ( is_array( $jobs ) && isset( $jobs[ $job_id ] ) ) {
            $job = $jobs[ $job_id ];
            $this->dispatch( $job, $payload );

            // Remove from pending.
            unset( $jobs[ $job_id ] );
            update_option( ApiClient::PENDING_JOBS_OPTION, $jobs, false );

            return new WP_REST_Response( array( 'ok' => true ), 200 );
        }

        // No pending job for this id: it may be a Hub server-initiated event
        // (e.g. a Pro provisioning offer) whose type is declared in the
        // payload rather than tied to a job the plugin started.
        if ( $this->handle_server_event( $payload ) ) {
            return new WP_REST_Response( array( 'ok' => true ), 200 );
        }

        return new WP_REST_Response( array( 'error' => 'Unknown job' ), 404 );
    }

    /**
     * Handle a Hub server-initiated event declared by the payload `type`.
     *
     * These are not jobs the plugin started, so there is no pending record.
     * The foundation handles `provision_pro_offer`; other event types are
     * offered to extensions (e.g. the Pro plugin) via a filter.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $payload The webhook payload.
     *
     * @return bool True when the event was handled.
     */
    private function handle_server_event( array $payload ): bool {
        $type = isset( $payload['type'] ) ? (string) $payload['type'] : '';
        if ( '' === $type ) {
            return false;
        }

        if ( 'provision_pro_offer' === $type ) {
            ( new ProOfferStore() )->save( $payload );
            do_action( 'statute_seo_hub_pro_offer_received', $payload );
            return true;
        }

        /**
         * Filter handling of an unrecognized Hub server event.
         *
         * @since 1.0.0
         *
         * @param bool                 $handled Whether the event was handled.
         * @param string               $type    The event type.
         * @param array<string, mixed> $payload The webhook payload.
         */
        return (bool) apply_filters( 'statute_seo_hub_server_event', false, $type, $payload );
    }

    /**
     * Dispatch a completed job to its handler based on job type.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $job     Pending job record from the option.
     * @param array<string, mixed> $payload Webhook payload from Statute Cloud.
     *
     * @return void
     */
    private function dispatch( array $job, array $payload ): void {
        $type         = $job['type'] ?? '';
        $post_id      = (int) ( $job['post_id'] ?? 0 );
        $content_hash = isset( $job['content_hash'] ) ? (string) $job['content_hash'] : '';

        switch ( $type ) {
            case 'audit':
                AuditJobHandler::handle( $post_id, $payload );
                break;

            case 'optimize':
                OptimizeJobHandler::handle( $post_id, $payload );
                break;

            case 'bulk_optimize':
                BulkOptimizeHandler::handle( $payload );
                break;

            case 'keyword_research':
                $user_id = get_current_user_id();
                KeywordResearchHandler::handle( $user_id > 0 ? $user_id : 1, $payload );
                break;

            case GenerateMetaHandler::TYPE:
                GenerateMetaHandler::handle( $post_id, $payload, $content_hash );
                break;

            case SuggestKeywordsHandler::TYPE:
                SuggestKeywordsHandler::handle( $post_id, $payload, $content_hash );
                break;

            case AnalyzeReadabilityHandler::TYPE:
                AnalyzeReadabilityHandler::handle( $post_id, $payload, $content_hash );
                break;

            default:
                // External audit or unknown type — no handler needed in free plugin.
                do_action( 'statute_seo_cloud_job_received', $type, $post_id, $payload );
                break;
        }
    }
}
