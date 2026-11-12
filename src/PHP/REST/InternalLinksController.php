<?php
/**
 * Internal link suggestions REST controller.
 *
 * @package StatuteSeo\REST
 * @since   1.0.0
 */

namespace StatuteSeo\REST;

use StatuteSeo\Cloud\CloudErrorMapper;
use StatuteSeo\Cloud\Jobs\InternalLinksHandler;
use StatuteSeo\InternalLinks\InternalLinkInserter;
use StatuteSeo\InternalLinks\InternalLinkRemover;
use StatuteSeo\InternalLinks\InternalLinksService;
use StatuteSeo\Optimize\SitePostsProvider;
use StatuteSeo\Plugin;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST routes for internal link suggestions the user approves.
 *
 * - `POST ai/internal-links` asks Statute Cloud for suggestions (or returns cached ones).
 * - `GET ai/internal-links` polls a queued job by hash; without one it reports the job requested last while it runs, otherwise the latest suggestions.
 *   Every status also lists the inserted links that can still be undone.
 * - `POST ai/internal-links/insert` adds one approved suggestion to the post.
 * - `POST ai/internal-links/undo` removes one inserted link again.
 * - `POST ai/internal-links/dismiss` drops one suggestion without touching the post.
 *
 * Only inserting and undoing change post content. Every route needs the user to be able
 * to edit the post, and inserting also needs read access to the target.
 * Errors use the shared cloud error body so the browser can open the
 * Connect or credits dialog.
 *
 * @since 1.0.0
 */
final class InternalLinksController {

    /**
     * REST namespace.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const NAMESPACE_V1 = 'statute-seo/v1';

    /**
     * Route base.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const BASE = '/ai/internal-links';

    /**
     * Register the routes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_routes(): void {
        $post_id = array(
            'type'              => 'integer',
            'required'          => true,
            'sanitize_callback' => 'absint',
        );
        $target  = array(
            'post_id'        => $post_id,
            'target_post_id' => $post_id,
        );

        register_rest_route(
            self::NAMESPACE_V1,
            self::BASE,
            array(
                array(
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => array( $this, 'request' ),
                    'permission_callback' => array( $this, 'check_permission' ),
                    'args'                => array(
                        'post_id' => $post_id,
                        'force'   => array(
                            'type'              => 'boolean',
                            'required'          => false,
                            'sanitize_callback' => 'rest_sanitize_boolean',
                        ),
                    ),
                ),
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'status' ),
                    'permission_callback' => array( $this, 'check_permission' ),
                    'args'                => array(
                        'post_id' => $post_id,
                        'hash'    => array(
                            'type'              => 'string',
                            'required'          => false,
                            'sanitize_callback' => array( $this, 'sanitize_hash' ),
                        ),
                    ),
                ),
            )
        );

        register_rest_route(
            self::NAMESPACE_V1,
            self::BASE . '/insert',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'insert' ),
                'permission_callback' => array( $this, 'check_insert_permission' ),
                'args'                => $target,
            )
        );

        register_rest_route(
            self::NAMESPACE_V1,
            self::BASE . '/undo',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'undo' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => $target,
            )
        );

        register_rest_route(
            self::NAMESPACE_V1,
            self::BASE . '/dismiss',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'dismiss' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => $target,
            )
        );
    }

    /**
     * Permission callback: the user must be able to edit the post.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request.
     *
     * @return bool True when allowed.
     */
    public function check_permission( WP_REST_Request $request ): bool {
        $post_id = (int) $request->get_param( 'post_id' );
        return $post_id > 0 && current_user_can( 'edit_post', $post_id );
    }

    /**
     * Permission callback for inserting: the user must be able to edit the post and read the target.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request.
     *
     * @return bool True when allowed.
     */
    public function check_insert_permission( WP_REST_Request $request ): bool {
        $target_post_id = (int) $request->get_param( 'target_post_id' );
        return $this->check_permission( $request ) && $target_post_id > 0 && current_user_can( 'read_post', $target_post_id );
    }

    /**
     * POST ai/internal-links: cached suggestions (200) or a queued job (202).
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request.
     *
     * @return WP_REST_Response Response.
     */
    public function request( WP_REST_Request $request ): WP_REST_Response {
        $result = $this->service()->request( (int) $request->get_param( 'post_id' ), (bool) $request->get_param( 'force' ) );
        if ( is_wp_error( $result ) ) {
            return CloudErrorMapper::to_rest_response( $result );
        }
        return new WP_REST_Response( $result, InternalLinksService::PENDING === $result['status'] ? 202 : 200 );
    }

    /**
     * GET ai/internal-links: job status by hash; without one, the running job or the latest suggestions.
     *
     * Always 200, including while the job is pending, so pollers keep polling.
     * `inserted` lists the inserted links that can still be undone.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request.
     *
     * @return WP_REST_Response Response.
     */
    public function status( WP_REST_Request $request ): WP_REST_Response {
        $post_id = (int) $request->get_param( 'post_id' );
        $status  = $this->service()->status( $post_id, (string) $request->get_param( 'hash' ) );

        $status['inserted'] = ( new InternalLinkRemover() )->undoable( $post_id );
        return new WP_REST_Response( $status, 200 );
    }

    /**
     * POST ai/internal-links/insert: add one approved suggestion to the post.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request.
     *
     * @return WP_REST_Response Response.
     */
    public function insert( WP_REST_Request $request ): WP_REST_Response {
        $result = ( new InternalLinkInserter() )->insert( (int) $request->get_param( 'post_id' ), (int) $request->get_param( 'target_post_id' ) );
        if ( is_wp_error( $result ) ) {
            return CloudErrorMapper::to_rest_response( $result );
        }
        return new WP_REST_Response( array( 'inserted' => true ) + $result, 200 );
    }

    /**
     * POST ai/internal-links/undo: remove one inserted link, keeping its anchor text.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request.
     *
     * @return WP_REST_Response Response.
     */
    public function undo( WP_REST_Request $request ): WP_REST_Response {
        $result = ( new InternalLinkRemover() )->remove( (int) $request->get_param( 'post_id' ), (int) $request->get_param( 'target_post_id' ) );
        if ( is_wp_error( $result ) ) {
            return CloudErrorMapper::to_rest_response( $result );
        }
        return new WP_REST_Response( array( 'undone' => true ), 200 );
    }

    /**
     * POST ai/internal-links/dismiss: drop one suggestion; the post is not changed.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request.
     *
     * @return WP_REST_Response Response.
     */
    public function dismiss( WP_REST_Request $request ): WP_REST_Response {
        InternalLinksHandler::forget( (int) $request->get_param( 'post_id' ), (int) $request->get_param( 'target_post_id' ) );
        return new WP_REST_Response( array( 'dismissed' => true ), 200 );
    }

    /**
     * Keep only the hex characters of a content hash.
     *
     * @since 1.0.0
     *
     * @param mixed $hash Raw hash.
     *
     * @return string Hash.
     */
    public function sanitize_hash( $hash ): string {
        return (string) preg_replace( '/[^a-f0-9]/', '', strtolower( (string) $hash ) );
    }

    /**
     * Suggestions service.
     *
     * @since 1.0.0
     *
     * @return InternalLinksService Service.
     */
    private function service(): InternalLinksService {
        return new InternalLinksService( Plugin::get_instance()->get_cloud_api(), new SitePostsProvider() );
    }
}
