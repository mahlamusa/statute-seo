<?php
namespace SeoMaestro\REST;

use SeoMaestro\Settings;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * REST endpoint for plugin settings (nested schema + values).
 */
class SettingsController {

    /**
     * Register GET and POST /settings routes.
     */
    public function register_routes(): void {
        register_rest_route(
            'seo-maestro/v1',
            '/settings',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_settings' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );
        register_rest_route(
            'seo-maestro/v1',
            '/settings',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'update_settings' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => array(
                    'settings' => array(
                        'type'        => 'object',
                        'description' => 'Nested settings by group: { "api": {...}, "audit": {...}, "optimization": {...}',
                    ),
                ),
            )
        );
    }

    /**
     * Return schema and values for the Vue settings app.
     *
     * @param WP_REST_Request $_request Request object (unused).
     * @return WP_REST_Response
     */
    public function get_settings( WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        return new WP_REST_Response( Settings::get_for_app(), 200 );
    }

    /**
     * Update settings from nested payload.
     *
     * @param WP_REST_Request $request Request with optional JSON body settings.
     * @return WP_REST_Response
     */
    public function update_settings( WP_REST_Request $request ) {
        $params = $request->get_json_params();
        if ( ! is_array( $params ) ) {
            $params = $request->get_body_params();
        }
        $nested = isset( $params['settings'] ) && is_array( $params['settings'] ) ? $params['settings'] : array();

        Settings::update_from_nested( $nested );

        return new WP_REST_Response(
            array(
                'success'  => true,
                'settings' => Settings::get_for_app(),
            ),
            200
        );
    }

    /**
     * Permission callback; requires manage_options.
     *
     * @param WP_REST_Request $_request Request object (unused).
     * @return bool
     */
    public function check_permission( WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        return current_user_can( 'manage_options' );
    }
}
