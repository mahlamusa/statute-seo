<?php
namespace StatuteSeo\REST;

use StatuteSeo\Services\ModuleRegistry;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * REST endpoints for module management.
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
     * Return all grid-managed modules with their enabled state.
     *
     * @since 1.0.0 Excludes content-ai, which is managed on the Connections page.
     *
     * @param WP_REST_Request $_request Request object.
     *
     * @return WP_REST_Response
     */
    public function get_modules( WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        return new WP_REST_Response( $this->grid_modules(), 200 );
    }

    /**
     * Modules shown in the Modules grid.
     *
     * Content AI is a Statute Cloud capability surfaced on the Connections
     * page rather than the Modules grid, so it is removed from the list. The
     * module itself is untouched — it stays toggleable by slug and
     * ModuleRegistry::is_enabled( 'content-ai' ) is unaffected.
     *
     * @since 1.0.0
     *
     * @return array<int, array<string, mixed>>
     */
    private function grid_modules(): array {
        $modules = ModuleRegistry::get_all();
        unset( $modules['content-ai'] );

        return array_values( $modules );
    }

    /**
     * Toggle a module on or off.
     *
     * @since 1.0.0 Returns the grid module list (content-ai excluded).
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

        return new WP_REST_Response(
            array(
                'success' => true,
                'modules' => $this->grid_modules(),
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
