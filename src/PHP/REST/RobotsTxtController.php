<?php
namespace StatuteSeo\REST;

use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

use StatuteSeo\Frontend\RobotsTxtEditor;
use StatuteSeo\Services\SiteWideAccess;

defined( 'ABSPATH' ) || exit;

/**
 * REST endpoints for the robots.txt editor.
 *
 * @since 1.0.0
 */
class RobotsTxtController {

    /**
     * Register GET and POST /robots-txt routes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_routes(): void {
        register_rest_route(
            'statute-seo/v1',
            '/robots-txt',
            array(
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'get_status' ),
                    'permission_callback' => array( $this, 'check_permission' ),
                ),
                array(
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => array( $this, 'save_content' ),
                    'permission_callback' => array( $this, 'check_save_permission' ),
                    'args'                => array(
                        'content' => array(
                            'required' => true,
                            'type'     => 'string',
                        ),
                    ),
                ),
            )
        );
    }

    /**
     * Return the full editor state.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $_request Request object (unused).
     *
     * @return WP_REST_Response
     */
    public function get_status( WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        return new WP_REST_Response( RobotsTxtEditor::get_status(), 200 );
    }

    /**
     * Persist new robots.txt content and return the updated state.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with `content` string param.
     *
     * @return WP_REST_Response
     */
    public function save_content( WP_REST_Request $request ) {
        if ( RobotsTxtEditor::physical_file_exists() ) {
            return new WP_REST_Response(
                array(
                    'message' => __( 'A physical robots.txt file exists at the site root. Delete it before editing here.', 'statute-seo' ),
                    'code'    => 'physical_file_exists',
                ),
                409
            );
        }
        RobotsTxtEditor::save_content( (string) $request->get_param( 'content' ) );
        return new WP_REST_Response( RobotsTxtEditor::get_status(), 200 );
    }

    /**
     * Permission callback for reading robots.txt — same gate as the Status & Tools page.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $_request Request object (unused).
     *
     * @return bool True when the current user may read the editor state.
     */
    public function check_permission( WP_REST_Request $_request ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        return current_user_can( 'statute_seo_status_tools' ) || current_user_can( 'manage_options' );
    }

    /**
     * Permission callback for saving robots.txt: manage_options.
     *
     * The robots.txt file tells every crawler what it may visit on the site, so
     * changing it needs more than the Status & Tools capability.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $_request Request object (unused).
     *
     * @return bool True when the current user may save robots.txt.
     */
    public function check_save_permission( WP_REST_Request $_request ): bool { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        return SiteWideAccess::can_manage();
    }
}
