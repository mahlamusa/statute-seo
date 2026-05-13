<?php
namespace StatuteSeo\REST;

use StatuteSeo\Settings;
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
            'statute-seo/v1',
            '/settings',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_settings' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );
        register_rest_route(
            'statute-seo/v1',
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
        register_rest_route(
            'statute-seo/v1',
            '/settings/onboarding-complete',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'mark_onboarding_complete' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );
        register_rest_route(
            'statute-seo/v1',
            '/settings/test-api-key',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'test_api_key' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => array(
                    'api_key' => array(
                        'type'     => 'string',
                        'required' => true,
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
     * Mark the onboarding wizard as complete.
     *
     * @param WP_REST_Request $_request Request object (unused).
     * @return WP_REST_Response
     */
    public function mark_onboarding_complete( WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        update_option( 'statute_seo_onboarding_complete', true );
        return new WP_REST_Response( array( 'success' => true ), 200 );
    }

    /**
     * Test an OpenAI API key by calling the models endpoint.
     *
     * @param WP_REST_Request $request Request with api_key in body.
     * @return WP_REST_Response
     */
    public function test_api_key( WP_REST_Request $request ) {
        $api_key = sanitize_text_field( $request->get_param( 'api_key' ) );
        if ( empty( $api_key ) ) {
            return new WP_REST_Response(
                array(
                    'success' => false,
                    'message' => __( 'API key is required.', 'statute-seo' ),
                ),
                400
            );
        }

        $response = wp_remote_get(
            'https://api.openai.com/v1/models',
            array(
                'headers' => array(
                    'Authorization' => 'Bearer ' . $api_key,
                ),
                'timeout' => 15,
            )
        );

        if ( is_wp_error( $response ) ) {
            return new WP_REST_Response(
                array(
                    'success' => false,
                    'message' => __( 'Connection failed. Please check your network.', 'statute-seo' ),
                ),
                200
            );
        }

        $code = wp_remote_retrieve_response_code( $response );
        if ( 200 === $code ) {
            return new WP_REST_Response( array( 'success' => true ), 200 );
        }

        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => __( 'Invalid API key. Please check and try again.', 'statute-seo' ),
            ),
            200
        );
    }

    /**
     * Permission callback; allows the granular Statute SEO cap or manage_options.
     *
     * @param WP_REST_Request $_request Request object (unused).
     * @return bool
     */
    public function check_permission( WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        return current_user_can( 'statute_seo_settings' ) || current_user_can( 'manage_options' );
    }
}
