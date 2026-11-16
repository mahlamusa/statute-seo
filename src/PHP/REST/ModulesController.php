<?php
namespace StatuteSeo\REST;

use StatuteSeo\Services\IndexNowService;
use StatuteSeo\Services\ModuleRegistry;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST endpoints for module management.
 *
 * @since 1.0.0
 */
class ModulesController {

    /**
     * Register GET /modules and POST /modules/toggle routes.
     */
    public function register_routes(): void {
        register_rest_route(
            'statute-seo/v1',
            '/modules',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_modules' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/modules/toggle',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'toggle_module' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => array(
                    'module'  => array(
                        'type'              => 'string',
                        'required'          => true,
                        'sanitize_callback' => 'sanitize_key',
                    ),
                    'enabled' => array(
                        'type'     => 'boolean',
                        'required' => true,
                    ),
                ),
            )
        );
    }

    /**
     * Return all modules with their enabled state.
     *
     * @param WP_REST_Request $_request Request object.
     * @return WP_REST_Response
     */
    public function get_modules( WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        return new WP_REST_Response( array_values( ModuleRegistry::get_all() ), 200 );
    }

    /**
     * Toggle a module on or off.
     *
     * Switching Instant Indexing on creates the IndexNow key, which its key
     * file serves once the rewrite rules are flushed on the next request.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with module and enabled params.
     *
     * @return WP_REST_Response
     */
    public function toggle_module( WP_REST_Request $request ) {
        $slug    = $request->get_param( 'module' );
        $enabled = (bool) $request->get_param( 'enabled' );

        $toggled = ModuleRegistry::toggle( $slug, $enabled );

        if ( ! $toggled ) {
            return new WP_REST_Response(
                array(
                    'success' => false,
                    'message' => __( 'Invalid module slug.', 'statute-seo' ),
                ),
                400
            );
        }

        if ( $enabled && 'instant-indexing' === $slug ) {
            ( new IndexNowService() )->get_api_key();
        }

        return new WP_REST_Response(
            array(
                'success' => true,
                'modules' => array_values( ModuleRegistry::get_all() ),
            ),
            200
        );
    }

    /**
     * Permission callback; requires manage_options.
     *
     * @param WP_REST_Request $_request Request object.
     * @return bool
     */
    public function check_permission( WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        return current_user_can( 'statute_seo_settings' ) || current_user_can( 'manage_options' );
    }
}
