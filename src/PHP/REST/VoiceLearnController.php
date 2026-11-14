<?php
/**
 * Learn from my posts REST controller.
 *
 * @package StatuteSeo\REST
 * @since   1.0.0
 */

namespace StatuteSeo\REST;

use StatuteSeo\Cloud\CloudErrorMapper;
use StatuteSeo\Writing\TicketClient;
use StatuteSeo\Writing\VoiceLearnPosts;
use StatuteSeo\Writing\VoiceLearnRequest;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * `statute-seo/v1/voice-learn`: draft a voice profile from published posts.
 *
 * - `GET /voice-learn/posts?search=` lists the published posts the picker offers.
 * - `POST /voice-learn` with `post_ids` (three to five) asks Statute Cloud for
 *   a `voice.learn` stream ticket and answers like `POST /write/ticket`:
 *   `{ ticket, stream_url, expires_in, run_id, reserved_credits }`. The
 *   browser streams the draft profile and saves the run to the history
 *   through `/write/complete`.
 *
 * Both routes need `manage_options`, or the Manage AI templates and Content
 * Optimizer capabilities together.
 * When Statute Cloud rejects the action itself (it does not offer voice
 * learning yet), the answer is 501 `voice_learn_unavailable`, so the Voices
 * tab can say the feature is not available yet instead of showing an error.
 *
 * @since 1.0.0
 */
class VoiceLearnController {

    /**
     * Error code for a Statute Cloud that does not offer voice learning yet.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const UNAVAILABLE = 'voice_learn_unavailable';

    /**
     * Ticket client.
     *
     * @since 1.0.0
     *
     * @var TicketClient
     */
    private TicketClient $tickets;

    /**
     * Learn request validator.
     *
     * @since 1.0.0
     *
     * @var VoiceLearnRequest
     */
    private VoiceLearnRequest $requests;

    /**
     * Post reader.
     *
     * @since 1.0.0
     *
     * @var VoiceLearnPosts
     */
    private VoiceLearnPosts $posts;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param TicketClient      $tickets  Ticket client.
     * @param VoiceLearnRequest $requests Learn request validator.
     * @param VoiceLearnPosts   $posts    Post reader.
     */
    public function __construct( TicketClient $tickets, VoiceLearnRequest $requests, VoiceLearnPosts $posts ) {
        $this->tickets  = $tickets;
        $this->requests = $requests;
        $this->posts    = $posts;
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
            '/voice-learn',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'ticket' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/voice-learn/posts',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'list_posts' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => array(
                    'search' => array(
                        'type'              => 'string',
                        'default'           => '',
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                ),
            )
        );
    }

    /**
     * Whether the current user may learn a voice profile.
     *
     * Learning makes a voice profile, which needs Manage AI templates, and
     * is a writing run saved to the history, which needs the Content
     * Optimizer capability.
     *
     * @since 1.0.0
     *
     * @return bool True with `manage_options`, or with both the Manage AI templates and Content Optimizer capabilities.
     */
    public function check_permission(): bool {
        return current_user_can( 'manage_options' )
            || ( current_user_can( 'statute_seo_ai_templates' ) && current_user_can( 'statute_seo_optimizer' ) );
    }

    /**
     * List the posts the picker offers.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with `search`.
     *
     * @return WP_REST_Response 200 with `{ posts, min, max }`.
     */
    public function list_posts( WP_REST_Request $request ): WP_REST_Response {
        return new WP_REST_Response(
            array(
                'posts' => $this->posts->search( (string) $request->get_param( 'search' ) ),
                'min'   => VoiceLearnRequest::MIN_POSTS,
                'max'   => VoiceLearnRequest::MAX_POSTS,
            ),
            200
        );
    }

    /**
     * Ask Statute Cloud for a `voice.learn` stream ticket.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with `post_ids`.
     *
     * @return WP_REST_Response 200 with the ticket, or the error.
     */
    public function ticket( WP_REST_Request $request ): WP_REST_Response {
        $run = $this->requests->clean( $request->get_param( 'post_ids' ) );
        if ( is_wp_error( $run ) ) {
            return new WP_REST_Response(
                array(
                    'code'    => $run->get_error_code(),
                    'message' => $run->get_error_message(),
                ),
                400
            );
        }

        $ticket = $this->tickets->create_ticket( $run, get_current_user_id() );
        if ( ! is_wp_error( $ticket ) ) {
            return new WP_REST_Response( $ticket, 200 );
        }

        if ( $this->is_action_rejected( $ticket ) ) {
            return new WP_REST_Response(
                array(
                    'code'    => self::UNAVAILABLE,
                    'message' => __( 'Learn from my posts is not available on Statute Cloud yet. Fill in the profile yourself for now.', 'statute-seo' ),
                ),
                501
            );
        }

        return CloudErrorMapper::to_rest_response( $ticket );
    }

    /**
     * Whether Statute Cloud rejected the action itself, which means it does not offer it yet.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Error from the ticket client.
     *
     * @return bool True for a 422 validation answer that names the `action` field.
     */
    private function is_action_rejected( WP_Error $error ): bool {
        $data = $error->get_error_data();

        return is_array( $data )
            && 422 === ( $data['status'] ?? 0 )
            && in_array( 'action', (array) ( $data['invalid_fields'] ?? array() ), true );
    }
}
