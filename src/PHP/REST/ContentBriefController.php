<?php
/**
 * Content brief REST controller.
 *
 * @package StatuteSeo\REST
 * @since   1.0.0
 */

namespace StatuteSeo\REST;

use StatuteSeo\Cloud\CloudErrorMapper;
use StatuteSeo\Cloud\Jobs\UserJobStatus;
use StatuteSeo\Plugin;
use StatuteSeo\Services\ContentBrief\ContentBriefDraftCreator;
use StatuteSeo\Services\ContentBrief\ContentBriefService;
use StatuteSeo\Services\ContentBrief\ContentBriefStore;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * `statute-seo/v1/content-brief`: start a brief, read the current user's latest brief, turn it into a draft.
 *
 * - `POST /content-brief` `{ keyword, country }` starts a brief and returns
 *   202 with the record (status `pending`, or `completed` when the cloud
 *   answered from cache).
 * - `GET /content-brief` returns the record; the content brief panel polls
 *   it until the status is `completed` or `failed`.
 * - `POST /content-brief/draft` creates a draft post from the stored brief
 *   and returns `{ post_id, edit_url }`.
 *
 * Cloud errors come back through {@see CloudErrorMapper} so the panel can
 * open the Connect or credits dialog. A brief spends site credits without a
 * post to check edit rights against, so it needs the Content Optimizer
 * capability or `manage_options`, like keyword research; creating the draft
 * also needs `edit_posts`.
 *
 * @since 1.0.0
 */
class ContentBriefController {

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
            '/content-brief',
            array(
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'get_brief' ),
                    'permission_callback' => array( $this, 'check_permission' ),
                ),
                array(
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => array( $this, 'start' ),
                    'permission_callback' => array( $this, 'check_permission' ),
                    'args'                => array(
                        'keyword' => array(
                            'type'              => 'string',
                            'required'          => true,
                            'sanitize_callback' => 'sanitize_text_field',
                        ),
                        'country' => array(
                            'type'              => 'string',
                            'default'           => ContentBriefService::DEFAULT_COUNTRY,
                            'sanitize_callback' => 'sanitize_text_field',
                        ),
                    ),
                ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/content-brief/draft',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'create_draft' ),
                'permission_callback' => array( $this, 'check_draft_permission' ),
            )
        );
    }

    /**
     * Whether the current user may use the content brief.
     *
     * @since 1.0.0
     *
     * @return bool True when the user has the Content Optimizer capability or can manage options.
     */
    public function check_permission(): bool {
        return current_user_can( 'statute_seo_optimizer' ) || current_user_can( 'manage_options' );
    }

    /**
     * Whether the current user may turn their brief into a draft post.
     *
     * @since 1.0.0
     *
     * @return bool True when the user may use the brief and create posts.
     */
    public function check_draft_permission(): bool {
        return $this->check_permission() && current_user_can( 'edit_posts' );
    }

    /**
     * Return the current user's latest brief.
     *
     * A pending brief whose pending job is gone reads as failed.
     *
     * @since 1.0.0
     *
     * @return WP_REST_Response The record.
     */
    public function get_brief(): WP_REST_Response {
        return new WP_REST_Response( UserJobStatus::present( ContentBriefStore::get( get_current_user_id() ) ), 200 );
    }

    /**
     * Start a brief for the current user.
     *
     * The search results are read in the site language; the brief is written
     * in the language saved on the AI page, or the site language when none is saved.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with `keyword` and `country`.
     *
     * @return WP_REST_Response 202 with the record, or the mapped cloud error.
     */
    public function start( WP_REST_Request $request ): WP_REST_Response {
        $service = new ContentBriefService( Plugin::get_instance()->get_cloud_api() );
        $record  = $service->start(
            get_current_user_id(),
            (string) $request->get_param( 'keyword' ),
            (string) $request->get_param( 'country' ),
            substr( get_locale(), 0, 2 )
        );

        if ( is_wp_error( $record ) ) {
            return CloudErrorMapper::to_rest_response( $record );
        }

        return new WP_REST_Response( $record, 202 );
    }

    /**
     * Create a draft post from the current user's brief.
     *
     * @since 1.0.0
     *
     * @return WP_REST_Response 201 with `{ post_id, edit_url }`, or the error.
     */
    public function create_draft(): WP_REST_Response {
        $draft = ( new ContentBriefDraftCreator() )->create( get_current_user_id() );

        if ( is_wp_error( $draft ) ) {
            $data = $draft->get_error_data();

            return new WP_REST_Response(
                array(
                    'code'    => $draft->get_error_code(),
                    'message' => $draft->get_error_message(),
                ),
                is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 500
            );
        }

        return new WP_REST_Response( $draft, 201 );
    }
}
