<?php
/**
 * BrokenLinksController — REST endpoints for the broken-link detection feature.
 *
 * @package StatuteSeo\REST
 * @since   1.0.0
 */

namespace StatuteSeo\REST;

use StatuteSeo\Jobs\BrokenLinkCheckPostJob;
use StatuteSeo\Jobs\JobDispatcher;
use StatuteSeo\Services\BrokenLinkService;
use StatuteSeo\Settings;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST surface for the editor "Links" tab and the SiteAuditor widget.
 *
 * @since 1.0.0
 */
class BrokenLinksController {

    /**
     * REST namespace shared with the rest of the plugin.
     *
     * @since 1.0.0
     */
    const NAMESPACE_V1 = 'statute-seo/v1';

    /**
     * Register all broken-link routes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_routes(): void {
        register_rest_route(
            self::NAMESPACE_V1,
            '/broken-links/post/(?P<post_id>\d+)',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_for_post' ),
                'permission_callback' => array( $this, 'check_post_permission' ),
                'args'                => array(
                    'post_id' => array(
                        'type'              => 'integer',
                        'required'          => true,
                        'sanitize_callback' => 'absint',
                    ),
                ),
            )
        );

        register_rest_route(
            self::NAMESPACE_V1,
            '/broken-links/post/(?P<post_id>\d+)/check',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'enqueue_check' ),
                'permission_callback' => array( $this, 'check_post_permission' ),
                'args'                => array(
                    'post_id' => array(
                        'type'              => 'integer',
                        'required'          => true,
                        'sanitize_callback' => 'absint',
                    ),
                ),
            )
        );

        register_rest_route(
            self::NAMESPACE_V1,
            '/broken-links/(?P<link_id>\d+)/recheck',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'recheck_link' ),
                'permission_callback' => array( $this, 'check_link_permission' ),
                'args'                => array(
                    'link_id' => array(
                        'type'              => 'integer',
                        'required'          => true,
                        'sanitize_callback' => 'absint',
                    ),
                ),
            )
        );

        register_rest_route(
            self::NAMESPACE_V1,
            '/broken-links/dashboard',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_dashboard' ),
                'permission_callback' => array( $this, 'check_dashboard_permission' ),
                'args'                => array(
                    'limit' => array(
                        'type'              => 'integer',
                        'required'          => false,
                        'default'           => 10,
                        'sanitize_callback' => 'absint',
                    ),
                ),
            )
        );
    }

    /**
     * Permission: caller must be able to edit the referenced post.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request REST request.
     *
     * @return bool
     */
    public function check_post_permission( WP_REST_Request $request ): bool {
        $post_id = (int) $request->get_param( 'post_id' );
        if ( $post_id <= 0 ) {
            return false;
        }
        return current_user_can( 'edit_post', $post_id );
    }

    /**
     * Permission: caller must be able to edit the post the row belongs to.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request REST request.
     *
     * @return bool
     */
    public function check_link_permission( WP_REST_Request $request ): bool {
        $link_id = (int) $request->get_param( 'link_id' );
        $post_id = ( new BrokenLinkService() )->get_post_id_for_link( $link_id );
        if ( $post_id <= 0 ) {
            return false;
        }
        return current_user_can( 'edit_post', $post_id );
    }

    /**
     * Permission: the cross-site widget on the Site Auditor page.
     *
     * Users who can open the Site Auditor see the widget, as do users with
     * the settings capability or manage_options.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $_request REST request (unused).
     *
     * @return bool
     */
    public function check_dashboard_permission( WP_REST_Request $_request ): bool { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        return current_user_can( 'statute_seo_site_auditor' ) || current_user_can( 'statute_seo_settings' ) || current_user_can( 'manage_options' );
    }

    /**
     * GET /broken-links/post/{post_id}
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request REST request.
     *
     * @return WP_REST_Response
     */
    public function get_for_post( WP_REST_Request $request ): WP_REST_Response {
        $post_id = (int) $request->get_param( 'post_id' );
        $links   = ( new BrokenLinkService() )->get_broken_links( $post_id );

        return new WP_REST_Response(
            array(
                'enabled' => (bool) Settings::get( 'broken_links', 'enabled', true ),
                'post_id' => $post_id,
                'links'   => $links,
            ),
            200
        );
    }

    /**
     * POST /broken-links/post/{post_id}/check
     *
     * Enqueues an async per-post recheck and returns immediately.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request REST request.
     *
     * @return WP_REST_Response
     */
    public function enqueue_check( WP_REST_Request $request ): WP_REST_Response {
        $post_id = (int) $request->get_param( 'post_id' );

        if ( ! (bool) Settings::get( 'broken_links', 'enabled', true ) ) {
            return new WP_REST_Response(
                array(
                    'success' => false,
                    'message' => __( 'Broken link detection is disabled in Settings.', 'statute-seo' ),
                ),
                400
            );
        }

        JobDispatcher::async_unchecked( new BrokenLinkCheckPostJob( $post_id ) );

        return new WP_REST_Response(
            array(
                'success' => true,
                'queued'  => true,
                'post_id' => $post_id,
            ),
            202
        );
    }

    /**
     * POST /broken-links/{link_id}/recheck
     *
     * Synchronously rechecks a single row, force-refreshing the URL cache.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request REST request.
     *
     * @return WP_REST_Response
     */
    public function recheck_link( WP_REST_Request $request ): WP_REST_Response {
        $link_id = (int) $request->get_param( 'link_id' );
        $result  = ( new BrokenLinkService() )->recheck_link( $link_id );

        if ( null === $result ) {
            return new WP_REST_Response(
                array(
                    'success' => false,
                    'message' => __( 'Broken link entry not found.', 'statute-seo' ),
                ),
                404
            );
        }

        return new WP_REST_Response(
            array(
                'success' => true,
                'result'  => $result,
            ),
            200
        );
    }

    /**
     * GET /broken-links/dashboard
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request REST request.
     *
     * @return WP_REST_Response
     */
    public function get_dashboard( WP_REST_Request $request ): WP_REST_Response {
        $limit = (int) $request->get_param( 'limit' );
        if ( $limit <= 0 ) {
            $limit = 10;
        }

        $service = new BrokenLinkService();

        return new WP_REST_Response(
            array(
                'enabled' => (bool) Settings::get( 'broken_links', 'enabled', true ),
                'limit'   => $limit,
                'pages'   => $service->get_pages_with_broken_links( $limit ),
            ),
            200
        );
    }
}
