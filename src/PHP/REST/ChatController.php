<?php
/**
 * Chat conversations REST controller.
 *
 * @package StatuteSeo\REST
 * @since   1.0.0
 */

namespace StatuteSeo\REST;

use StatuteSeo\Writing\ChatExchangeRequest;
use StatuteSeo\Writing\ConversationRepository;
use StatuteSeo\Writing\HistoryRepository;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * `statute-seo/v1/chat`: the current user's chat conversations about a post.
 *
 * - `GET /chat/conversations?post_id=` lists the user's conversations about
 *   a post, the most recent first: `{ conversations }`.
 * - `GET /chat/conversations/{id}` answers `{ conversation, messages }`.
 * - `POST /chat/messages` saves a user message and the AI reply to it,
 *   starting a conversation when `conversation_id` is 0, and answers 201
 *   `{ conversation }`.
 *
 * The reply itself is written by a writing run (`chat` action) through the
 * writing routes; these routes only keep the conversation. Every route needs
 * the Content Optimizer capability or `manage_options`, like the writing
 * routes, and the right to edit the post. A user only reaches their own
 * conversations: another user's conversation answers 404. A saved reply only
 * links to a history run of the same user.
 *
 * @since 1.0.0
 */
class ChatController {

    /**
     * Conversation repository.
     *
     * @since 1.0.0
     *
     * @var ConversationRepository
     */
    private ConversationRepository $conversations;

    /**
     * Exchange validator.
     *
     * @since 1.0.0
     *
     * @var ChatExchangeRequest
     */
    private ChatExchangeRequest $requests;

    /**
     * History repository, to check the run a reply links to.
     *
     * @since 1.0.0
     *
     * @var HistoryRepository
     */
    private HistoryRepository $history;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param ConversationRepository $conversations Conversation repository.
     * @param ChatExchangeRequest    $requests      Exchange validator.
     * @param HistoryRepository      $history       History repository.
     */
    public function __construct( ConversationRepository $conversations, ChatExchangeRequest $requests, HistoryRepository $history ) {
        $this->conversations = $conversations;
        $this->requests      = $requests;
        $this->history       = $history;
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
            '/chat/conversations',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'list_conversations' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => array(
                    'post_id' => array(
                        'type'     => 'integer',
                        'required' => true,
                        'minimum'  => 1,
                    ),
                ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/chat/conversations/(?P<id>\d+)',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_conversation' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/chat/messages',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'save_exchange' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );
    }

    /**
     * Whether the current user may chat with the AI.
     *
     * @since 1.0.0
     *
     * @return bool True with the Content Optimizer capability or `manage_options`.
     */
    public function check_permission(): bool {
        return current_user_can( 'statute_seo_optimizer' ) || current_user_can( 'manage_options' );
    }

    /**
     * List the user's conversations about a post.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with `post_id`.
     *
     * @return WP_REST_Response 200 with `{ conversations }`, or 403.
     */
    public function list_conversations( WP_REST_Request $request ): WP_REST_Response {
        $post_id = (int) $request->get_param( 'post_id' );
        if ( ! current_user_can( 'edit_post', $post_id ) ) {
            return $this->error( $this->forbidden() );
        }

        return new WP_REST_Response( array( 'conversations' => $this->conversations->for_post( get_current_user_id(), $post_id ) ), 200 );
    }

    /**
     * One of the user's conversations with its messages.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with `id`.
     *
     * @return WP_REST_Response 200 with `{ conversation, messages }`, or 403 or 404.
     */
    public function get_conversation( WP_REST_Request $request ): WP_REST_Response {
        $conversation = $this->owned( (int) $request->get_param( 'id' ) );
        if ( is_wp_error( $conversation ) ) {
            return $this->error( $conversation );
        }

        return new WP_REST_Response(
            array(
                'conversation' => $conversation,
                'messages'     => $this->conversations->messages( $conversation['id'] ),
            ),
            200
        );
    }

    /**
     * Save a user message and the AI reply to it.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with conversation_id (0 for a new conversation), post_id, message, reply and run_id.
     *
     * @return WP_REST_Response 201 with `{ conversation }`, or the error.
     */
    public function save_exchange( WP_REST_Request $request ): WP_REST_Response {
        $exchange = $this->requests->clean( (array) $request->get_json_params() );
        if ( is_wp_error( $exchange ) ) {
            return $this->error( $exchange );
        }

        if ( $exchange['conversation_id'] > 0 ) {
            $conversation = $this->owned( $exchange['conversation_id'] );
            if ( is_wp_error( $conversation ) ) {
                return $this->error( $conversation );
            }
            // A conversation stays about one post.
            if ( $exchange['post_id'] > 0 && $exchange['post_id'] !== $conversation['post_id'] ) {
                return $this->error( new WP_Error( 'invalid_chat', __( 'That chat is about another post.', 'statute-seo' ), array( 'status' => 400 ) ) );
            }
        } elseif ( ! current_user_can( 'edit_post', $exchange['post_id'] ) ) {
            return $this->error( $this->forbidden() );
        }

        if ( $exchange['run_id'] > 0 && ! $this->owns_run( $exchange['run_id'] ) ) {
            return $this->error( new WP_Error( 'invalid_chat', __( 'That reply is not from one of your AI runs.', 'statute-seo' ), array( 'status' => 400 ) ) );
        }

        $conversation = $this->conversations->save_exchange( get_current_user_id(), $exchange );
        if ( null === $conversation ) {
            return $this->error( new WP_Error( 'chat_not_saved', __( 'The chat could not be saved.', 'statute-seo' ), array( 'status' => 500 ) ) );
        }

        return new WP_REST_Response( array( 'conversation' => $conversation ), 201 );
    }

    /**
     * A conversation of the current user about a post they may edit.
     *
     * @since 1.0.0
     *
     * @param int $id Conversation ID.
     *
     * @return array<string, mixed>|WP_Error The conversation, or a 404 or 403 error.
     */
    private function owned( int $id ) {
        $conversation = $this->conversations->find( get_current_user_id(), $id );
        if ( null === $conversation ) {
            return new WP_Error( 'chat_not_found', __( 'That chat does not exist.', 'statute-seo' ), array( 'status' => 404 ) );
        }

        return current_user_can( 'edit_post', $conversation['post_id'] ) ? $conversation : $this->forbidden();
    }

    /**
     * Whether a history run belongs to the current user.
     *
     * @since 1.0.0
     *
     * @param int $run_id History run ID.
     *
     * @return bool True when the run exists and the current user wrote it.
     */
    private function owns_run( int $run_id ): bool {
        $run = $this->history->find( $run_id );

        return null !== $run && get_current_user_id() === $run['user_id'];
    }

    /**
     * The error for a post the user may not edit.
     *
     * @since 1.0.0
     *
     * @return WP_Error 403 error.
     */
    private function forbidden(): WP_Error {
        return new WP_Error( 'rest_forbidden', __( 'You are not allowed to chat about this post.', 'statute-seo' ), array( 'status' => 403 ) );
    }

    /**
     * An error as a response.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Error with a status.
     *
     * @return WP_REST_Response Response with `{ code, message }`.
     */
    private function error( WP_Error $error ): WP_REST_Response {
        $data = $error->get_error_data();

        return new WP_REST_Response(
            array(
                'code'    => $error->get_error_code(),
                'message' => $error->get_error_message(),
            ),
            is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 400
        );
    }
}
