<?php
namespace StatuteSeo\REST;

use StatuteSeo\Jobs\EmailReportJob;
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
        register_rest_route(
            'statute-seo/v1',
            '/settings/test-email',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'test_email' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => array(
                    'email' => array(
                        'type'              => 'string',
                        'required'          => false,
                        'sanitize_callback' => 'sanitize_email',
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
     * Send the periodic email report immediately to a single address.
     *
     * Uses the current logged-in user's email when no `email` parameter is
     * provided. Falls back to the site's admin_email if the user has no
     * address recorded. Does not consult `email_reports.enabled` — it is a
     * preview action driven by the settings UI.
     *
     * @since 1.0.0 Added for spec 044.
     *
     * @param WP_REST_Request $request Request with optional `email` param.
     *
     * @return WP_REST_Response
     */
    public function test_email( WP_REST_Request $request ) {
        $email = sanitize_email( (string) $request->get_param( 'email' ) );
        if ( '' === $email ) {
            $user  = wp_get_current_user();
            $email = isset( $user->user_email ) ? sanitize_email( (string) $user->user_email ) : '';
        }
        if ( '' === $email ) {
            $email = sanitize_email( (string) get_option( 'admin_email' ) );
        }

        if ( '' === $email || ! is_email( $email ) ) {
            return new WP_REST_Response(
                array(
                    'success' => false,
                    'message' => __( 'No valid email address available.', 'statute-seo' ),
                ),
                400
            );
        }

        // Capture the underlying PHPMailer / SMTP error so the UI can show a
        // useful reason ("SMTP host unreachable") instead of a generic
        // failure message that forces the user to dig through logs.
        // try/finally guarantees the hook is removed even if send_now()
        // throws, so a later mail in the same request doesn't trip the
        // dangling closure.
        $captured_error = '';
        $capture        = static function ( $wp_error ) use ( &$captured_error ) {
            if ( $wp_error instanceof \WP_Error ) {
                $captured_error = (string) $wp_error->get_error_message();
            }
        };
        add_action( 'wp_mail_failed', $capture );

        try {
            $job = new EmailReportJob();
            $ok  = $job->send_now( $email );
        } finally {
            remove_action( 'wp_mail_failed', $capture );
        }

        if ( $ok ) {
            return new WP_REST_Response(
                array(
                    'success' => true,
                    'email'   => $email,
                    'message' => __( 'Test email sent.', 'statute-seo' ),
                ),
                200
            );
        }

        $message = '' !== $captured_error
            ? sprintf(
                /* translators: %s: underlying mail-server error message. */
                __( 'We could not send the test email. Your mail server reported: %s', 'statute-seo' ),
                $captured_error
            )
            : __( 'We could not send the test email. Please check your site\'s email configuration and try again.', 'statute-seo' );

        return new WP_REST_Response(
            array(
                'success' => false,
                'email'   => $email,
                'message' => $message,
                'error'   => $captured_error,
            ),
            500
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
