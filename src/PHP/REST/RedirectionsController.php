<?php
/**
 * RedirectionsController — REST endpoints for the redirections feature.
 *
 * @package StatuteSeo\REST
 * @since   1.0.0
 */

namespace StatuteSeo\REST;

use StatuteSeo\Services\RedirectionService;
use StatuteSeo\Services\SiteWideAccess;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST surface for managing redirects (CRUD, bulk, hits, import/export).
 *
 * @since 1.0.0
 */
class RedirectionsController {

    /**
     * REST namespace shared with the rest of the plugin.
     *
     * @since 1.0.0
     */
    const NAMESPACE_V1 = 'statute-seo/v1';

    /**
     * Register all redirection routes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_routes(): void {
        register_rest_route(
            self::NAMESPACE_V1,
            '/redirections',
            array(
                array(
                    'methods'             => WP_REST_Server::READABLE,
                    'callback'            => array( $this, 'list_items' ),
                    'permission_callback' => array( $this, 'check_permission' ),
                    'args'                => array(
                        'page'        => array(
                            'type'              => 'integer',
                            'default'           => 1,
                            'sanitize_callback' => 'absint',
                        ),
                        'per_page'    => array(
                            'type'              => 'integer',
                            'default'           => 20,
                            'sanitize_callback' => 'absint',
                        ),
                        'status'      => array(
                            'type' => 'string',
                            'enum' => array( 'active', 'inactive' ),
                        ),
                        'header_code' => array(
                            'type' => 'integer',
                            'enum' => array( 301, 302, 307, 410, 451 ),
                        ),
                        'search'      => array(
                            'type'              => 'string',
                            'sanitize_callback' => 'sanitize_text_field',
                        ),
                    ),
                ),
                array(
                    'methods'             => WP_REST_Server::CREATABLE,
                    'callback'            => array( $this, 'create_item' ),
                    'permission_callback' => array( $this, 'check_permission' ),
                ),
            )
        );

        register_rest_route(
            self::NAMESPACE_V1,
            '/redirections/(?P<id>\d+)',
            array(
                array(
                    'methods'             => WP_REST_Server::EDITABLE,
                    'callback'            => array( $this, 'update_item' ),
                    'permission_callback' => array( $this, 'check_permission' ),
                    'args'                => array(
                        'id' => array(
                            'type'              => 'integer',
                            'required'          => true,
                            'sanitize_callback' => 'absint',
                        ),
                    ),
                ),
                array(
                    'methods'             => WP_REST_Server::DELETABLE,
                    'callback'            => array( $this, 'delete_item' ),
                    'permission_callback' => array( $this, 'check_permission' ),
                    'args'                => array(
                        'id' => array(
                            'type'              => 'integer',
                            'required'          => true,
                            'sanitize_callback' => 'absint',
                        ),
                    ),
                ),
            )
        );

        register_rest_route(
            self::NAMESPACE_V1,
            '/redirections/bulk',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'bulk' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );

        register_rest_route(
            self::NAMESPACE_V1,
            '/redirections/(?P<id>\d+)/hits',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_hits' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => array(
                    'id'       => array(
                        'type'              => 'integer',
                        'required'          => true,
                        'sanitize_callback' => 'absint',
                    ),
                    'page'     => array(
                        'type'              => 'integer',
                        'default'           => 1,
                        'sanitize_callback' => 'absint',
                    ),
                    'per_page' => array(
                        'type'              => 'integer',
                        'default'           => 20,
                        'sanitize_callback' => 'absint',
                    ),
                ),
            )
        );

        register_rest_route(
            self::NAMESPACE_V1,
            '/redirections/import',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'import_items' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );

        register_rest_route(
            self::NAMESPACE_V1,
            '/redirections/export',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'export_items' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );
    }

    /**
     * Permission check: manage_options required.
     *
     * The rule lives in {@see SiteWideAccess::can_manage()}, which every
     * other route that writes redirects checks too.
     *
     * @since 1.0.0
     *
     * @return bool True when the current user can manage options.
     */
    public function check_permission(): bool {
        return SiteWideAccess::can_manage();
    }

    /**
     * GET /redirections
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request REST request.
     *
     * @return WP_REST_Response
     */
    public function list_items( WP_REST_Request $request ): WP_REST_Response {
        $page     = max( 1, (int) $request->get_param( 'page' ) );
        $per_page = max( 1, (int) $request->get_param( 'per_page' ) );

        $filters = array();
        $status  = $request->get_param( 'status' );
        if ( $status ) {
            $filters['status'] = $status;
        }
        $header_code = $request->get_param( 'header_code' );
        if ( $header_code ) {
            $filters['header_code'] = (int) $header_code;
        }
        $search = $request->get_param( 'search' );
        if ( $search ) {
            $filters['search'] = $search;
        }

        $result = ( new RedirectionService() )->list( $filters, $page, $per_page );

        return new WP_REST_Response( $result, 200 );
    }

    /**
     * POST /redirections
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request REST request.
     *
     * @return WP_REST_Response|WP_Error
     */
    public function create_item( WP_REST_Request $request ) {
        $params  = $request->get_json_params() ?? $request->get_params();
        $service = new RedirectionService();
        $result  = $service->create( $params );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        $row = $service->get( $result );

        return new WP_REST_Response( $row, 201 );
    }

    /**
     * PUT /redirections/{id}
     *
     * Falls back to the request params when the body is not JSON, like
     * create_item(), so a form-encoded update is applied.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request REST request.
     *
     * @return WP_REST_Response|WP_Error
     */
    public function update_item( WP_REST_Request $request ) {
        $id      = (int) $request->get_param( 'id' );
        $data    = $request->get_json_params() ?? $request->get_params();
        $service = new RedirectionService();
        $result  = $service->update( $id, $data );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        return new WP_REST_Response( $service->get( $id ), 200 );
    }

    /**
     * DELETE /redirections/{id}
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request REST request.
     *
     * @return WP_REST_Response|WP_Error
     */
    public function delete_item( WP_REST_Request $request ) {
        $id      = (int) $request->get_param( 'id' );
        $service = new RedirectionService();

        if ( null === $service->get( $id ) ) {
            return new WP_Error( 'not_found', __( 'Redirection not found.', 'statute-seo' ), array( 'status' => 404 ) );
        }

        $service->delete( $id );

        return new WP_REST_Response(
            array(
                'deleted' => true,
                'id'      => $id,
            ),
            200
        );
    }

    /**
     * POST /redirections/bulk
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request REST request.
     *
     * @return WP_REST_Response|WP_Error
     */
    public function bulk( WP_REST_Request $request ) {
        $params = $request->get_json_params() ?? array();
        $action = isset( $params['action'] ) ? (string) $params['action'] : '';
        $ids    = isset( $params['ids'] ) ? (array) $params['ids'] : array();

        if ( ! in_array( $action, array( 'activate', 'deactivate', 'delete' ), true ) ) {
            return new WP_Error( 'invalid_action', __( 'Invalid bulk action.', 'statute-seo' ), array( 'status' => 400 ) );
        }

        if ( empty( $ids ) ) {
            return new WP_Error( 'missing_ids', __( 'No IDs provided.', 'statute-seo' ), array( 'status' => 400 ) );
        }

        $affected = ( new RedirectionService() )->bulk_action( $action, array_map( 'absint', $ids ) );

        return new WP_REST_Response( array( 'affected' => $affected ), 200 );
    }

    /**
     * GET /redirections/{id}/hits
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request REST request.
     *
     * @return WP_REST_Response
     */
    public function get_hits( WP_REST_Request $request ): WP_REST_Response {
        $id       = (int) $request->get_param( 'id' );
        $page     = max( 1, (int) $request->get_param( 'page' ) );
        $per_page = max( 1, (int) $request->get_param( 'per_page' ) );

        $result = ( new RedirectionService() )->get_hits( $id, $page, $per_page );

        return new WP_REST_Response( $result, 200 );
    }

    /**
     * POST /redirections/import
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request REST request.
     *
     * @return WP_REST_Response|WP_Error
     */
    public function import_items( WP_REST_Request $request ) {
        $params = $request->get_json_params() ?? array();
        $rows   = isset( $params['rows'] ) ? (array) $params['rows'] : array();

        if ( empty( $rows ) ) {
            return new WP_Error( 'missing_rows', __( 'No rows provided for import.', 'statute-seo' ), array( 'status' => 400 ) );
        }

        $result = ( new RedirectionService() )->import( $rows );

        return new WP_REST_Response( $result, 200 );
    }

    /**
     * GET /redirections/export
     *
     * @since 1.0.0
     *
     * @return WP_REST_Response
     */
    public function export_items(): WP_REST_Response {
        $redirects = ( new RedirectionService() )->export();

        return new WP_REST_Response(
            array(
                'redirects'   => $redirects,
                'exported_at' => current_time( 'mysql' ),
                'version'     => 1,
            ),
            200
        );
    }
}
