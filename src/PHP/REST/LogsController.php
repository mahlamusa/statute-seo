<?php
namespace SeoMaestro\REST;

use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

use SeoMaestro\Utils\Logger;

/**
 * REST endpoint for plugin operation logs.
 */
class LogsController {

    /**
     * Register GET /logs route.
     */
    public function register_routes(): void {
        register_rest_route(
            'seo-maestro/v1',
            '/logs',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_logs' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => array(
                    'limit' => array(
                        'type'    => 'integer',
                        'default' => 50,
                    ),
                ),
            )
        );
    }

    /**
     * Return recent log entries.
     *
     * @param WP_REST_Request $request Request with optional limit param.
     * @return WP_REST_Response
     */
    public function get_logs( WP_REST_Request $request ) {
        $limit = (int) $request->get_param( 'limit' );
        $limit = min( 100, max( 1, $limit ) );
        $logs  = Logger::get_recent( $limit );
        return new WP_REST_Response( array( 'logs' => $logs ), 200 );
    }

    /**
     * Permission callback; requires manage_options.
     *
     * @param WP_REST_Request $_request Request object (unused).
     * @return bool
     */
    public function check_permission( WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        return current_user_can( 'seo_maestro_status_tools' ) || current_user_can( 'manage_options' );
    }
}
