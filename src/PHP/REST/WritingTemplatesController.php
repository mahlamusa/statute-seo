<?php
/**
 * Custom writing templates REST controller.
 *
 * @package StatuteSeo\REST
 * @since   1.0.0
 */

namespace StatuteSeo\REST;

use StatuteSeo\Writing\CustomTemplates;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * `statute-seo/v1/write/templates`: manage the site's custom writing templates.
 *
 * `GET /write/templates` lists every template with its instructions,
 * `POST /write/templates` creates one, `PUT /write/templates/{id}` updates
 * one and `DELETE /write/templates/{id}` deletes one. Every route needs the
 * Manage AI templates capability (administrators by default) or
 * `manage_options`. The tools library lists templates for writers through
 * `GET /write/tools`, without the instructions.
 *
 * @since 1.0.0
 */
class WritingTemplatesController {

    /**
     * Custom template store.
     *
     * @since 1.0.0
     *
     * @var CustomTemplates
     */
    private CustomTemplates $templates;

    /**
     * Constructor.
     *
     * @since 1.0.0
     *
     * @param CustomTemplates $templates Custom template store.
     */
    public function __construct( CustomTemplates $templates ) {
        $this->templates = $templates;
    }

    /**
     * Register the routes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_routes(): void {
        register_rest_route(
            'statute-seo/v1',
            '/write/templates',
            array(
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'list_templates' ),
                    'permission_callback' => array( $this, 'check_permission' ),
                ),
                array(
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => array( $this, 'create' ),
                    'permission_callback' => array( $this, 'check_permission' ),
                ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/write/templates/(?P<id>\d+)',
            array(
                array(
                    'methods'             => WP_REST_Server::EDITABLE,
                    'callback'            => array( $this, 'update' ),
                    'permission_callback' => array( $this, 'check_permission' ),
                ),
                array(
                    'methods'             => WP_REST_Server::DELETABLE,
                    'callback'            => array( $this, 'delete' ),
                    'permission_callback' => array( $this, 'check_permission' ),
                ),
            )
        );
    }

    /**
     * Whether the current user may manage custom templates.
     *
     * @since 1.0.0
     *
     * @return bool True with the Manage AI templates capability or `manage_options`.
     */
    public function check_permission(): bool {
        return current_user_can( 'statute_seo_ai_templates' ) || current_user_can( 'manage_options' );
    }

    /**
     * List the templates.
     *
     * @since 1.0.0
     *
     * @return WP_REST_Response `{ templates, max }`.
     */
    public function list_templates(): WP_REST_Response {
        return new WP_REST_Response(
            array(
                'templates' => $this->templates->all(),
                'max'       => CustomTemplates::MAX_TEMPLATES,
            ),
            200
        );
    }

    /**
     * Create a template.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with the template fields.
     *
     * @return WP_REST_Response 201 with the template, or the error.
     */
    public function create( WP_REST_Request $request ): WP_REST_Response {
        $template = $this->templates->create( (array) $request->get_json_params() );

        return is_wp_error( $template ) ? $this->error( $template ) : new WP_REST_Response( $template, 201 );
    }

    /**
     * Update a template.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with `id` and the template fields.
     *
     * @return WP_REST_Response 200 with the template, or the error.
     */
    public function update( WP_REST_Request $request ): WP_REST_Response {
        $template = $this->templates->update( (int) $request->get_param( 'id' ), (array) $request->get_json_params() );

        return is_wp_error( $template ) ? $this->error( $template ) : new WP_REST_Response( $template, 200 );
    }

    /**
     * Delete a template.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request with `id`.
     *
     * @return WP_REST_Response 200 with `{ deleted: true }`, or the error.
     */
    public function delete( WP_REST_Request $request ): WP_REST_Response {
        $deleted = $this->templates->delete( (int) $request->get_param( 'id' ) );

        return is_wp_error( $deleted ) ? $this->error( $deleted ) : new WP_REST_Response( array( 'deleted' => true ), 200 );
    }

    /**
     * A store error as a response.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Error with a `status` in its data.
     *
     * @return WP_REST_Response Response with `code` and `message`.
     */
    private function error( WP_Error $error ): WP_REST_Response {
        $data = $error->get_error_data();

        return new WP_REST_Response(
            array(
                'code'    => $error->get_error_code(),
                'message' => $error->get_error_message(),
            ),
            is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 400
        );
    }
}
