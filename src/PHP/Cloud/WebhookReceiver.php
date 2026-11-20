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
use StatuteSeo\Cloud\Jobs\BulkMetaHandler;
use StatuteSeo\Cloud\Jobs\CloudAuditHandler;
use StatuteSeo\Cloud\Jobs\ContentBriefHandler;
use StatuteSeo\Cloud\Jobs\FaqJobHandler;
use StatuteSeo\Cloud\Jobs\GenerateMetaHandler;
use StatuteSeo\Cloud\Jobs\ImageAltHandler;
use StatuteSeo\Cloud\Jobs\InternalLinksHandler;
use StatuteSeo\Cloud\Jobs\KeywordResearchHandler;
use StatuteSeo\Cloud\Jobs\OgImageJobHandler;
use StatuteSeo\Cloud\Jobs\OptimizeJobHandler;
use StatuteSeo\Cloud\Jobs\SuggestKeywordsHandler;
use StatuteSeo\Cloud\OgImage\OgImageService;
use StatuteSeo\Optimize\BulkProgress;
use StatuteSeo\Optimize\OptimizeStatus;
use StatuteSeo\Utils\Logger;
use StatuteSeo\Writing\TicketClient;
use StatuteSeo\Writing\WriteJobHandler;
use Throwable;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WP_Error;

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
 * @since 1.0.0
 */
final class WebhookReceiver {

    /**
     * REST namespace of the callback route.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ROUTE_NAMESPACE = 'statute-seo/v1';

    /**
     * Callback route pattern within the namespace.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const ROUTE = '/cloud-callback/(?P<job_id>[a-zA-Z0-9_-]+)';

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
            self::ROUTE_NAMESPACE,
            self::ROUTE,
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
     * Returns true only when all three pass; returns a WP_Error with status 409
     * on a nonce replay (so the REST framework sends the correct HTTP status);
     * returns false for all other failures.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request The incoming REST request.
     *
     * @return bool|WP_Error True when the request is authenticated; WP_Error on replay; false otherwise.
     */
    public function check_permission( WP_REST_Request $request ): bool|WP_Error {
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
        // A WP_Error must be returned (not false) to emit a custom HTTP status;
        // returning false causes the REST framework to overwrite the status with 401.
        $nonce_key = 'statute_seo_webhook_nonce_' . sanitize_key( $nonce );
        if ( get_transient( $nonce_key ) ) {
            return new WP_Error(
                'replay_detected',
                __( 'Webhook nonce already used.', 'statute-seo' ),
                array( 'status' => 409 )
            );
        }

        // Timestamp window check.
        $ts  = (int) $timestamp;
        $now = time();
        if ( abs( $now - $ts ) > self::TIMESTAMP_TOLERANCE ) {
            return false;
        }

        // HMAC verification. Fail closed on an empty secret: an empty HMAC key
        // makes the signature trivially forgeable, so a connected account with
        // no webhook secret must never accept callbacks.
        $secret = $account->get_webhook_secret();
        if ( '' === $secret ) {
            return false;
        }

        $body        = $request->get_body();
        $expected    = 'sha256=' . hash_hmac( 'sha256', $timestamp . '.' . $nonce . '.' . $body, $secret );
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
     * Claims the job (see {@see JobClaim}), looks up the pending job,
     * dispatches to the appropriate handler, records bulk optimize and bulk
     * titles and descriptions progress, then forgets the job and releases the
     * claim. The cached cloud context is forgotten so the next read shows the
     * balance after the job. A delivery that finds the job claimed gets 429 so
     * Connect retries it later. A handler that fails or throws is recorded as a failed job,
     * and the cloud still gets 200 so it does not retry into the replay guard.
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

        if ( isset( $payload['job_id'] ) && (string) $payload['job_id'] !== $job_id ) {
            return new WP_REST_Response( array( 'error' => 'Payload job_id mismatch' ), 400 );
        }

        // A retry that lands while another delivery applies this job is told to come back, so it changes nothing now
        // and can still apply the result if that delivery died. Connect retries a 429 and treats most other 4xx as final.
        $claim = JobClaim::claim( $job_id );
        if ( null === $claim ) {
            return new WP_REST_Response( array( 'error' => 'Job is being applied' ), 429, array( 'Retry-After' => (string) JobClaim::STALE_AFTER ) );
        }

        $job = PendingJobs::get( $job_id );
        if ( null === $job ) {
            JobClaim::release( $job_id, $claim );
            return new WP_REST_Response( array( 'error' => 'Unknown job' ), 404 );
        }

        $failed = isset( $payload['error'] );
        if ( $failed ) {
            if ( ! is_array( $payload['error'] ) ) {
                $payload['error'] = array(
                    'code'    => 'unknown_error',
                    'message' => sanitize_text_field( (string) $payload['error'] ),
                );
            } else {
                $payload['error'] = array(
                    'code'    => isset( $payload['error']['code'] ) ? sanitize_key( $payload['error']['code'] ) : 'unknown_error',
                    'message' => isset( $payload['error']['message'] ) ? sanitize_text_field( (string) $payload['error']['message'] ) : '',
                );
            }

            /**
             * Fires when Connect delivers a job-failure webhook.
             *
             * @since 1.0.0
             *
             * @param string               $job_id  The job that failed.
             * @param array<string, mixed> $job     Pending job details.
             * @param array<string, mixed> $payload Error payload.
             */
            do_action( 'statute_seo_cloud_job_failed', $job_id, $job, $payload );
            $this->notify_optimize_failure( $job, (string) $payload['error']['message'] );
        } else {
            $failed = ! $this->dispatch_safely( $job_id, $job, $payload );
        }

        // A bulk optimize or bulk titles and descriptions post counts towards its batch whether it succeeded or failed.
        ( new BulkProgress() )->record( $job, $this->bulk_outcome( $job, $failed ) );

        // The job spent or refunded credits, so the next context read fetches the balance from the cloud.
        CloudContext::forget();

        // Forgotten only now, so status reads see the job queued until its result is stored.
        PendingJobs::delete( $job_id );
        JobClaim::release( $job_id, $claim );

        // Always 200 once the job is known: a retry would only hit the replay guard.
        return new WP_REST_Response( array( 'ok' => true ), 200 );
    }

    /**
     * A bulk post's outcome for its batch progress.
     *
     * An optimize that completed with a message kept the post content, because
     * the post changed while the AI worked, so it does not count as fully optimized.
     * A titles and descriptions result that left suggestions for a field that
     * already had a value waits for the user's review, so it is not counted as saved.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $job    Pending job record.
     * @param bool                 $failed Whether the job failed.
     *
     * @return string A {@see BulkProgress} post outcome.
     */
    private function bulk_outcome( array $job, bool $failed ): string {
        if ( $failed ) {
            return BulkProgress::FAILED;
        }
        if ( BulkMetaHandler::TYPE === ( $job['type'] ?? '' ) && BulkMetaHandler::awaits_review( (int) ( $job['post_id'] ?? 0 ), $job ) ) {
            return BulkProgress::REVIEW;
        }
        if ( 'optimize' === ( $job['type'] ?? '' ) ) {
            $status = OptimizeStatus::get( (int) ( $job['post_id'] ?? 0 ) );
            if ( null !== $status && OptimizeStatus::COMPLETED === $status['status'] && '' !== $status['message'] ) {
                return BulkProgress::CONTENT_KEPT;
            }
        }
        return BulkProgress::COMPLETED;
    }

    /**
     * Dispatch a completed job, turning a handler crash into a recorded job failure.
     *
     * @since 1.0.0
     *
     * @param string               $job_id  Job ID.
     * @param array<string, mixed> $job     Pending job record.
     * @param array<string, mixed> $payload Webhook payload.
     *
     * @return bool False when the handler failed or threw.
     */
    private function dispatch_safely( string $job_id, array $job, array $payload ): bool {
        try {
            return $this->dispatch( $job_id, $job, $payload );
        } catch ( Throwable $e ) {
            Logger::log(
                'cloud_job',
                'error',
                array(
                    'job_id'  => $job_id,
                    'type'    => (string) ( $job['type'] ?? '' ),
                    'post_id' => (int) ( $job['post_id'] ?? 0 ),
                    'message' => $e->getMessage(),
                )
            );

            /** This action is documented in WebhookReceiver::handle(). */
            do_action(
                'statute_seo_cloud_job_failed',
                $job_id,
                $job,
                array(
                    'error' => array(
                        'code'    => 'handler_exception',
                        'message' => $e->getMessage(),
                    ),
                )
            );
            $this->notify_optimize_failure( $job, __( 'The optimization result could not be applied.', 'statute-seo' ) );
            return false;
        }
    }

    /**
     * Tell the user who started an optimize job that it failed.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $job     Pending job record.
     * @param string               $message Failure message.
     *
     * @return void
     */
    private function notify_optimize_failure( array $job, string $message ): void {
        if ( 'optimize' === ( $job['type'] ?? '' ) ) {
            OptimizeJobHandler::failed( $job, '' !== $message ? $message : __( 'The optimization failed.', 'statute-seo' ) );
        }
    }

    /**
     * Dispatch a completed job to its handler based on job type.
     *
     * @since 1.0.0
     *
     * @param string               $job_id  Job ID.
     * @param array<string, mixed> $job     Pending job record from the option.
     * @param array<string, mixed> $payload Webhook payload from Statute Cloud.
     *
     * @return bool False when the handler reports a failure.
     */
    private function dispatch( string $job_id, array $job, array $payload ): bool {
        $type         = $job['type'] ?? '';
        $post_id      = (int) ( $job['post_id'] ?? 0 );
        $content_hash = isset( $job['content_hash'] ) ? (string) $job['content_hash'] : '';

        // The AI handlers below read their fields directly, so unwrap Connect's
        // `result` envelope here. The cloud_audit and default arms keep the full
        // payload: CloudAuditHandler stores it verbatim.
        $result = $this->unwrap_result( $payload );

        switch ( $type ) {
            case 'audit':
                AuditJobHandler::handle( $post_id, $result );
                break;

            case 'optimize':
                return OptimizeJobHandler::handle( $job_id, $post_id, $result, $job );

            case 'keyword_research':
            case 'dataforseo_keyword_ideas':
                // The pending job carries the user who started the run; a cached
                // cloud result may echo another user's ID in the payload.
                return KeywordResearchHandler::handle( $job, $result );

            case BulkMetaHandler::TYPE:
                return BulkMetaHandler::handle( $post_id, $result, $job );

            case ContentBriefHandler::TYPE:
                // Like keyword research: stored for the user on the pending job.
                return ContentBriefHandler::handle( $job, $result );

            case GenerateMetaHandler::TYPE:
                GenerateMetaHandler::handle( $post_id, $result, $content_hash );
                break;

            case ImageAltHandler::TYPE:
                return ImageAltHandler::handle( $post_id, $result, $job );

            case SuggestKeywordsHandler::TYPE:
                SuggestKeywordsHandler::handle( $post_id, $result, $content_hash );
                break;

            case AnalyzeReadabilityHandler::TYPE:
                AnalyzeReadabilityHandler::handle( $post_id, $result, $content_hash );
                break;

            case InternalLinksHandler::TYPE:
                InternalLinksHandler::handle( $post_id, $result, $content_hash );
                break;

            case FaqJobHandler::TYPE:
                return FaqJobHandler::handle( $post_id, $result );

            case OgImageService::JOB_TYPE:
                return OgImageJobHandler::handle( $job_id, $post_id, $result );

            case TicketClient::JOB_TYPE:
                // Saved to the history of the user on the pending job, like a content brief.
                return WriteJobHandler::handle( $job, $result );

            case 'cloud_audit':
                // CloudAuditHandler stores the full Connect envelope verbatim, so
                // pass $payload (the raw body) not $result (the unwrapped inner value).
                // This is an intentional divergence from the AI handler arms above,
                // which all read from $result.
                CloudAuditHandler::handle( $payload );
                break;

            default:
                // External audit or unknown type — no handler needed in free plugin.
                do_action( 'statute_seo_cloud_job_received', $type, $post_id, $payload );
                break;
        }

        return true;
    }

    /**
     * Unwrap Statute Connect's AI-result envelope.
     *
     * Connect nests every AI-job result under a top-level `result` key
     * alongside job_id/type/post_id/content_hash (see the cloud's
     * WebhookDispatcher::dispatchAiResult). Returns the inner result when
     * present; otherwise returns the payload unchanged so flat shapes and
     * direct unit-test payloads keep working.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $payload Decoded webhook body.
     *
     * @return array<string, mixed> The unwrapped result, or the payload unchanged.
     */
    private function unwrap_result( array $payload ): array {
        return ( isset( $payload['result'] ) && is_array( $payload['result'] ) ) ? $payload['result'] : $payload;
    }
}
