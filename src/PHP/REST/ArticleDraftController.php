<?php
/**
 * Article wizard draft REST controller.
 *
 * @package StatuteSeo\REST
 * @since   1.0.0
 */

namespace StatuteSeo\REST;

use StatuteSeo\Writing\ArticleDrafts;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * `statute-seo/v1/write/article/draft/<id>`: read and save the article wizard's draft.
 *
 * - `GET` answers `{ id, title, content, status }`, so the editor can take
 *   back content that changed on the server (internal links are inserted
 *   into the saved post).
 * - `POST` with `title`, `content` and `slug` saves them to the draft and
 *   answers the same shape. A post that is not a draft is refused with 409
 *   `not_a_draft`, content for a post type without the editor with 409
 *   `no_editor`, and a post another user has open with 423 `post_locked`.
 *
 * Both need the Content Optimizer capability or `manage_options`, like the
 * other writing routes, the right to edit the post, and the REST nonce core
 * checks.
 *
 * @since 1.0.0
 */
class ArticleDraftController {

    /**
     * Draft service.
     *
     * @since 1.0.0
     *
     * @var ArticleDrafts
     */
    private ArticleDrafts $drafts;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param ArticleDrafts $drafts Draft service.
     */
    public function __construct( ArticleDrafts $drafts ) {
        $this->drafts = $drafts;
    }

    /**
     * Register the routes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_routes(): void {
        $id = array(
            'type'              => 'integer',
            'required'          => true,
            'sanitize_callback' => 'absint',
        );

        register_rest_route(
            'statute-seo/v1',
            '/write/article/draft/(?P<id>\d+)',
            array(
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'show' ),
                    'permission_callback' => array( $this, 'check_permission' ),
                    'args'                => array( 'id' => $id ),
                ),
                array(
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => array( $this, 'save' ),
                    'permission_callback' => array( $this, 'check_permission' ),
                    'args'                => array( 'id' => $id ),
                ),
            )
        );
    }

    /**
     * Whether the current user may write this post with the wizard.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with the post `id`.
     *
     * @return bool True with the Content Optimizer capability or `manage_options`, and the right to edit the post.
     */
    public function check_permission( WP_REST_Request $request ): bool {
        $post_id = (int) $request->get_param( 'id' );

        return ( current_user_can( 'statute_seo_optimizer' ) || current_user_can( 'manage_options' ) )
            && $post_id > 0
            && current_user_can( 'edit_post', $post_id );
    }

    /**
     * The draft.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with the post `id`.
     *
     * @return WP_REST_Response 200 with the draft, or the error.
     */
    public function show( WP_REST_Request $request ): WP_REST_Response {
        return $this->respond( $this->drafts->get( (int) $request->get_param( 'id' ) ) );
    }

    /**
     * Save the draft.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with the post `id` and a JSON body of `title`, `content` and `slug`.
     *
     * @return WP_REST_Response 200 with the saved draft, or the error.
     */
    public function save( WP_REST_Request $request ): WP_REST_Response {
        return $this->respond( $this->drafts->save( (int) $request->get_param( 'id' ), (array) $request->get_json_params() ) );
    }

    /**
     * A draft or an error as a response.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed>|WP_Error $result Draft, or the error.
     *
     * @return WP_REST_Response Response.
     */
    private function respond( $result ): WP_REST_Response {
        if ( ! is_wp_error( $result ) ) {
            return new WP_REST_Response( $result, 200 );
        }

        $data = $result->get_error_data();

        return new WP_REST_Response(
            array(
                'code'    => $result->get_error_code(),
                'message' => $result->get_error_message(),
            ),
            is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 500
        );
    }
}
