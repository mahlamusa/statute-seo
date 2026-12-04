<?php
namespace StatuteSeo\REST;

use StatuteSeo\RoleManager\CapabilityManager;
use StatuteSeo\RoleManager\RoleManagerHelper;
use StatuteSeo\Services\SiteWideAccess;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST endpoint for Role Manager: get/update role capabilities.
 *
 * @since 1.0.0
 */
class RoleManagerController {

    /**
     * Register GET and POST /role-manager routes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_routes(): void {
        register_rest_route(
            'statute-seo/v1',
            '/role-manager',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_data' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );
        register_rest_route(
            'statute-seo/v1',
            '/role-manager',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'update_data' ),
                'permission_callback' => array( $this, 'check_update_permission' ),
                'args'                => array(
                    'settings' => array(
                        'type'        => 'object',
                        'description' => 'Role slug => array of cap slugs.',
                    ),
                    'isReset'  => array(
                        'type'        => 'boolean',
                        'description' => 'If true, reset to default capabilities.',
                        'default'     => false,
                    ),
                ),
            )
        );
    }

    /**
     * Return roles, capabilities, and current role capabilities.
     *
     * @param WP_REST_Request $_request Unused.
     * @return WP_REST_Response
     */
    public function get_data( WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
        return new WP_REST_Response(
            array(
                'roles'        => RoleManagerHelper::get_roles(),
                'capabilities' => CapabilityManager::get()->get_capabilities(),
                'data'         => RoleManagerHelper::get_roles_capabilities(),
            ),
            200
        );
    }

    /**
     * Update role capabilities or reset to defaults.
     *
     * @param WP_REST_Request $request Request with settings and optional isReset.
     * @return WP_REST_Response
     */
    public function update_data( WP_REST_Request $request ): WP_REST_Response {
        $is_reset = (bool) $request->get_param( 'isReset' );
        if ( $is_reset ) {
            CapabilityManager::get()->reset_capabilities();
        } else {
            $settings = $request->get_param( 'settings' );
            if ( is_array( $settings ) ) {
                RoleManagerHelper::set_capabilities( $settings );
            }
        }
        return new WP_REST_Response(
            array(
                'roles'        => RoleManagerHelper::get_roles(),
                'capabilities' => CapabilityManager::get()->get_capabilities(),
                'data'         => RoleManagerHelper::get_roles_capabilities(),
            ),
            200
        );
    }

    /**
     * Permission callback for reading roles and capabilities: the Role Manager capability or manage_options.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $_request Unused.
     *
     * @return bool True when the current user may see the role capabilities.
     */
    public function check_permission( WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found
        return current_user_can( 'statute_seo_role_manager' ) || current_user_can( 'manage_options' );
    }

    /**
     * Permission callback for changing or resetting role capabilities: manage_options.
     *
     * Saving decides which roles get every Statute SEO capability, so a
     * user with the Role Manager capability could otherwise hand out
     * capabilities they do not have.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $_request Unused.
     *
     * @return bool True when the current user can manage options.
     */
    public function check_update_permission( WP_REST_Request $_request ): bool { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        return SiteWideAccess::can_manage();
    }
}
