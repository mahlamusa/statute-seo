<?php
namespace StatuteSeo\REST;

use StatuteSeo\Jobs\EmailReportJob;
use StatuteSeo\Services\SiteWideAccess;
use StatuteSeo\Settings;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST endpoint for plugin settings (nested schema + values).
 *
 * @since 1.0.0
 */
class SettingsController {

    /**
     * Register the /settings routes.
     *
     * @since 1.0.0
     *
     * @return void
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
                'permission_callback' => array( $this, 'check_update_permission' ),
                'args'                => array(
                    'settings' => array(
                        'type'        => 'object',
                        'description' => 'Nested settings by group: { "titles": {...}, "optimization": {...} }',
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
                'permission_callback' => array( $this, 'check_site_wide_permission' ),
            )
        );
        register_rest_route(
            'statute-seo/v1',
            '/settings/test-email',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'test_email' ),
                'permission_callback' => array( $this, 'check_site_wide_permission' ),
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
     * The modules group is ignored: modules are only toggled through the
     * modules endpoint.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with optional JSON body settings.
     *
     * @return WP_REST_Response
     */
    public function update_settings( WP_REST_Request $request ) {
        $nested = $this->posted_settings( $request );

        // Modules are toggled on the Modules page; a stale copy posted with the
        // other settings must not overwrite them.
        unset( $nested['modules'] );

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
     * The nested settings a save request carries, by group.
     *
     * The save and its permission check both read the groups from here, so
     * the check sees exactly the groups the save writes.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with optional JSON body settings.
     *
     * @return array<mixed, mixed> Settings by group, or an empty array.
     */
    private function posted_settings( WP_REST_Request $request ): array {
        $params = $request->get_json_params();
        if ( ! is_array( $params ) ) {
            $params = $request->get_body_params();
        }

        return isset( $params['settings'] ) && is_array( $params['settings'] ) ? $params['settings'] : array();
    }

    /**
     * Mark the onboarding wizard as complete.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $_request Request object (unused).
     *
     * @return WP_REST_Response
     */
    public function mark_onboarding_complete( WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        update_option( 'statute_seo_onboarding_complete', true );
        return new WP_REST_Response( array( 'success' => true ), 200 );
    }

    /**
     * Send the periodic email report immediately to a single address.
     *
     * Uses the current logged-in user's email when no `email` parameter is
     * provided. Falls back to the site's admin_email if the user has no
     * address recorded. Does not consult `email_reports.enabled` — it is a
     * preview action driven by the settings UI.
     *
     * @since 1.0.0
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
     * Permission callback for reading settings: the Settings capability or manage_options.
     *
     * The AI page reads the settings of its groups through it.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $_request Request object (unused).
     *
     * @return bool True when the current user may read settings.
     */
    public function check_permission( WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        return current_user_can( 'statute_seo_settings' ) || current_user_can( 'manage_options' );
    }

    /**
     * Permission callback for saving settings.
     *
     * Users with manage_options may save every group. Users with the
     * Settings capability may save only the groups of the AI page
     * ({@see SiteWideAccess::DELEGATED_SETTINGS_GROUPS}), without their
     * admin-only fields ({@see SiteWideAccess::ADMIN_ONLY_SETTINGS_FIELDS}).
     * A save that names any other group or admin-only field, or no group,
     * is refused.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request carrying the `settings` param.
     *
     * @return bool True when the current user may save the posted settings.
     */
    public function check_update_permission( WP_REST_Request $request ): bool {
        if ( SiteWideAccess::can_manage() ) {
            return true;
        }

        if ( ! $this->check_permission( $request ) ) {
            return false;
        }

        $nested = $this->posted_settings( $request );
        if ( array() === $nested ) {
            return false;
        }

        foreach ( $nested as $group => $values ) {
            if ( ! is_array( $values ) || ! SiteWideAccess::can_write_settings_group( (string) $group ) ) {
                return false;
            }
            foreach ( array_keys( $values ) as $field ) {
                if ( ! SiteWideAccess::can_write_settings_field( (string) $group, (string) $field ) ) {
                    return false;
                }
            }
        }

        return true;
    }

    /**
     * Permission callback for the onboarding and test email routes: manage_options.
     *
     * Both belong to admin-only screens: the setup wizard and the Settings page.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $_request Request object (unused).
     *
     * @return bool True when the current user can manage options.
     */
    public function check_site_wide_permission( WP_REST_Request $_request ): bool { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        return SiteWideAccess::can_manage();
    }
}
