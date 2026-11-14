<?php
/**
 * Writing REST controller.
 *
 * @package StatuteSeo\REST
 * @since   1.0.0
 */

namespace StatuteSeo\REST;

use StatuteSeo\Cloud\CloudContext;
use StatuteSeo\Cloud\CloudErrorMapper;
use StatuteSeo\Cloud\PendingJobs;
use StatuteSeo\Writing\HistoryRepository;
use StatuteSeo\Writing\RunSanitizer;
use StatuteSeo\Writing\TicketClient;
use StatuteSeo\Writing\WriteJobStatus;
use StatuteSeo\Writing\WritingRunRequest;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * `statute-seo/v1/write`: start a writing run, save it, or run it in the background.
 *
 * - `POST /write/ticket` asks Statute Cloud for a single-use stream ticket
 *   and answers `{ ticket, stream_url, expires_in, run_id, estimate }`. The
 *   browser then streams the text straight from `stream_url`; this plugin
 *   never proxies it.
 * - `POST /write/complete` saves a finished, stopped or failed streamed run
 *   to the current user's history and answers `{ id }`.
 * - `POST /write/job` runs the same request as a background job and answers
 *   202 `{ job_id, status, eta_seconds }`; `GET /write/job?job_id=` answers
 *   `{ status, run? }` until the webhook has saved the result to the history.
 *
 * Every route needs the Content Optimizer capability or `manage_options`,
 * the REST nonce core checks, and, when a post is named, the right to edit
 * it. Cloud errors come back through {@see CloudErrorMapper} so the panel can
 * open the Connect or credits dialog.
 *
 * @since 1.0.0
 */
class WritingController {

    /**
     * Ticket client.
     *
     * @since 1.0.0
     *
     * @var TicketClient
     */
    private TicketClient $tickets;

    /**
     * Run request validator.
     *
     * @since 1.0.0
     *
     * @var WritingRunRequest
     */
    private WritingRunRequest $requests;

    /**
     * Run sanitizer.
     *
     * @since 1.0.0
     *
     * @var RunSanitizer
     */
    private RunSanitizer $sanitizer;

    /**
     * History repository.
     *
     * @since 1.0.0
     *
     * @var HistoryRepository
     */
    private HistoryRepository $history;

    /**
     * Background job status reader.
     *
     * @since 1.0.0
     *
     * @var WriteJobStatus
     */
    private WriteJobStatus $job_status;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param TicketClient      $tickets    Ticket client.
     * @param WritingRunRequest $requests   Run request validator.
     * @param RunSanitizer      $sanitizer  Run sanitizer.
     * @param HistoryRepository $history    History repository.
     * @param WriteJobStatus    $job_status Background job status reader.
     */
    public function __construct( TicketClient $tickets, WritingRunRequest $requests, RunSanitizer $sanitizer, HistoryRepository $history, WriteJobStatus $job_status ) {
        $this->tickets    = $tickets;
        $this->requests   = $requests;
        $this->sanitizer  = $sanitizer;
        $this->history    = $history;
        $this->job_status = $job_status;
    }

    /**
     * Register the routes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_routes(): void {
        register_rest_route(
            'statute-seo/v1',
            '/write/ticket',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'ticket' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/write/complete',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'complete' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/write/job',
            array(
                array(
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => array( $this, 'start_job' ),
                    'permission_callback' => array( $this, 'check_permission' ),
                ),
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'job_status' ),
                    'permission_callback' => array( $this, 'check_permission' ),
                    'args'                => array(
                        'job_id' => array(
                            'type'              => 'string',
                            'required'          => true,
                            'sanitize_callback' => 'sanitize_text_field',
                        ),
                    ),
                ),
            )
        );
    }

    /**
     * Whether the current user may write with AI.
     *
     * Writing spends site credits without a post to check edit rights
     * against, so it needs the Content Optimizer capability or
     * `manage_options`, like keyword research and the content brief.
     *
     * @since 1.0.0
     *
     * @return bool True with the Content Optimizer capability or `manage_options`.
     */
    public function check_permission(): bool {
        return current_user_can( 'statute_seo_optimizer' ) || current_user_can( 'manage_options' );
    }

    /**
     * Ask Statute Cloud for a stream ticket.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with the run: action, tool, tier, language, max_words, post_id, voice_id, input.
     *
     * @return WP_REST_Response 200 with the ticket, or the error.
     */
    public function ticket( WP_REST_Request $request ): WP_REST_Response {
        $run = $this->run( $request );
        if ( is_wp_error( $run ) ) {
            return $this->error( $run );
        }

        $ticket = $this->tickets->create_ticket( $run, get_current_user_id() );

        return is_wp_error( $ticket ) ? $this->error( $ticket ) : new WP_REST_Response( $ticket, 200 );
    }

    /**
     * Run the request in the background.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with the run, as for {@see self::ticket()}.
     *
     * @return WP_REST_Response 202 with the job receipt, or the error.
     */
    public function start_job( WP_REST_Request $request ): WP_REST_Response {
        $run = $this->run( $request );
        if ( is_wp_error( $run ) ) {
            return $this->error( $run );
        }

        $receipt = $this->tickets->submit_job( $run, get_current_user_id() );

        return is_wp_error( $receipt ) ? $this->error( $receipt ) : new WP_REST_Response( $receipt, 202 );
    }

    /**
     * Where a background job stands.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with `job_id`.
     *
     * @return WP_REST_Response 200 with `{ status, run? }`.
     */
    public function job_status( WP_REST_Request $request ): WP_REST_Response {
        return new WP_REST_Response( $this->job_status->for_user( get_current_user_id(), (string) $request->get_param( 'job_id' ) ), 200 );
    }

    /**
     * Save a streamed run to the current user's history.
     *
     * The word and credit counts in the request are shown in the history
     * only; Statute Cloud bills its own count. A run whose ID is a background
     * job still waiting for its result is refused: the webhook is the only
     * writer of a background run, so the browser cannot save text under the
     * job that the result then replaces.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with the run: cloud_run_id, kind, tool, post_id, voice_id, language, tier, input, output, sources, words, credits, status.
     *
     * @return WP_REST_Response 201 with `{ id }`, 409 `run_pending` for a background job still waiting for its result, or the error.
     */
    public function complete( WP_REST_Request $request ): WP_REST_Response {
        $params = (array) $request->get_json_params();
        if ( empty( $params['output'] ) && empty( $params['cloud_run_id'] ) ) {
            return $this->error( new WP_Error( 'invalid_run', __( 'There is no run to save.', 'statute-seo' ), array( 'status' => 400 ) ) );
        }
        $access = $this->check_post_access( isset( $params['post_id'] ) && is_numeric( $params['post_id'] ) ? (int) $params['post_id'] : 0 );
        if ( is_wp_error( $access ) ) {
            return $this->error( $access );
        }

        $run = $this->sanitizer->clean( $params, get_current_user_id() );
        if ( $this->is_pending_job( $run['cloud_run_id'] ) ) {
            return $this->error( new WP_Error( 'run_pending', __( 'This run is still being written in the background. Its result is saved to the history when it arrives.', 'statute-seo' ), array( 'status' => 409 ) ) );
        }

        $id = $this->history->save( $run );
        if ( 0 === $id ) {
            return new WP_REST_Response(
                array(
                    'code'    => 'history_not_saved',
                    'message' => __( 'The run could not be saved to the history.', 'statute-seo' ),
                ),
                500
            );
        }

        // The run settled its credits on Statute Cloud, so the next context read fetches the balance.
        CloudContext::forget();

        return new WP_REST_Response( array( 'id' => $id ), 201 );
    }

    /**
     * Whether a run ID is a background writing job still waiting for its result.
     *
     * @since 1.0.0
     *
     * @param string $cloud_run_id Run ID from the request.
     *
     * @return bool True when a pending writing job has that ID.
     */
    private function is_pending_job( string $cloud_run_id ): bool {
        $job = '' === $cloud_run_id ? null : PendingJobs::get( $cloud_run_id );

        return null !== $job && TicketClient::JOB_TYPE === ( $job['type'] ?? '' );
    }

    /**
     * Validate the run in a request and the user's right to the post it names.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request.
     *
     * @return array<string, mixed>|WP_Error Clean run, or the error.
     */
    private function run( WP_REST_Request $request ) {
        $run = $this->requests->clean( (array) $request->get_json_params() );
        if ( is_wp_error( $run ) ) {
            return $run;
        }

        $access = $this->check_post_access( $run['post_id'] );

        return is_wp_error( $access ) ? $access : $run;
    }

    /**
     * Whether the user may write for a post.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID, or 0 for a run that belongs to no post.
     *
     * @return true|WP_Error True when allowed, or a 403 error.
     */
    private function check_post_access( int $post_id ) {
        if ( $post_id > 0 && ! current_user_can( 'edit_post', $post_id ) ) {
            return new WP_Error( 'rest_forbidden', __( 'You are not allowed to write for this post.', 'statute-seo' ), array( 'status' => 403 ) );
        }

        return true;
    }

    /**
     * An error as a response: cloud errors mapped for the dialogs, others with their own status.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Error.
     *
     * @return WP_REST_Response Response.
     */
    private function error( WP_Error $error ): WP_REST_Response {
        $data   = $error->get_error_data();
        $status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;

        // Errors this controller raised carry no cloud call to a mapped action: answer them as they are.
        if ( in_array( $error->get_error_code(), array( 'invalid_run', 'voice_not_found', 'rest_forbidden', 'invalid_ticket', 'invalid_job', 'run_pending' ), true ) ) {
            return new WP_REST_Response(
                array(
                    'code'    => $error->get_error_code(),
                    'message' => $error->get_error_message(),
                ),
                $status > 0 ? $status : 400
            );
        }

        return CloudErrorMapper::to_rest_response( $error );
    }
}
