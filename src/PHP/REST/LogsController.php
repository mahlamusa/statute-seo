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
     * Register GET and DELETE /logs routes.
     *
     * @since 1.0.0 Added DELETE /logs for clear/purge.
     */
    public function register_routes(): void {
        register_rest_route(
            'seo-maestro/v1',
            '/logs',
            array(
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
                ),
                array(
                    'methods'             => WP_REST_Server::DELETABLE,
                    'callback'            => array( $this, 'delete_logs' ),
                    'permission_callback' => array( $this, 'check_permission' ),
                    'args'                => array(
                        'older_than' => array(
                            'type'        => 'integer',
                            'required'    => false,
                            'description' => 'If set, only entries older than this many days are removed. Omit to wipe all entries.',
                            'minimum'     => 1,
                            'maximum'     => 3650,
                        ),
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
     * Clear all logs, or purge entries older than `older_than` days.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with optional `older_than` int param.
     *
     * @return WP_REST_Response { removed: int, older_than?: int }.
     */
    public function delete_logs( WP_REST_Request $request ) {
        $older_than = $request->get_param( 'older_than' );
        if ( null !== $older_than && '' !== $older_than ) {
            $days    = (int) $older_than;
            $removed = Logger::purge_older_than( $days );
            return new WP_REST_Response(
                array(
                    'removed'    => $removed,
                    'older_than' => $days,
                ),
                200
            );
        }
        return new WP_REST_Response( array( 'removed' => Logger::clear() ), 200 );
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
