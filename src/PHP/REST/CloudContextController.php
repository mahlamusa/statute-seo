<?php
/**
 * Cloud context REST endpoint.
 *
 * @package StatuteSeo\REST
 * @since   1.0.0
 */

namespace StatuteSeo\REST;

use StatuteSeo\Cloud\CloudContext;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Read-only `GET statute-seo/v1/cloud/context`.
 *
 * Returns the Statute Cloud context (connection, plan, credit balance, action
 * costs and billing links) the AI buttons on the Content AI page, the editor
 * drawer and the AI tools refresh after a page load or after spending credits.
 * Open to anyone who can edit posts, the same audience that sees the AI buttons.
 *
 * @since 1.0.0
 */
class CloudContextController {

    /**
     * Register the route.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_routes(): void {
        register_rest_route(
            'statute-seo/v1',
            '/cloud/context',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_context' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => array(
                    'refresh' => array(
                        'type'    => 'boolean',
                        'default' => false,
                    ),
                    'billing' => array(
                        'type'    => 'boolean',
                        'default' => false,
                    ),
                ),
            )
        );
    }

    /**
     * Whether the current user may read the cloud context.
     *
     * @since 1.0.0
     *
     * @return bool True when the user can edit posts.
     */
    public function check_permission(): bool {
        return current_user_can( 'edit_posts' );
    }

    /**
     * Return the cloud context, fetching from the cloud when not cached.
     *
     * `refresh` skips the cache at most once every few seconds per user;
     * `billing` marks a refresh made when the user comes back from billing,
     * which has its own allowance. See {@see CloudContext::fetch()}.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with optional `refresh` and `billing` flags.
     *
     * @return WP_REST_Response Cloud context.
     */
    public function get_context( WP_REST_Request $request ): WP_REST_Response {
        $context = CloudContext::create()->fetch( (bool) $request->get_param( 'refresh' ), (bool) $request->get_param( 'billing' ) );

        return new WP_REST_Response( $context, 200 );
    }
}
