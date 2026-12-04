<?php
/**
 * Google Search Console REST controller.
 *
 * @package StatuteSeo\REST
 * @since   1.0.0
 */

namespace StatuteSeo\REST;

use StatuteSeo\Admin\GscOAuthReturn;
use StatuteSeo\Plugin;
use StatuteSeo\Services\GscService;
use StatuteSeo\Services\SearchConsoleAccess;
use StatuteSeo\Services\SiteWideAccess;
use StatuteSeo\Settings;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST surface exposed to the Vue admin page for Google Search Console.
 *
 * All routes are namespaced under `statute-seo/v1`. Reading needs either
 * the granular `statute_seo_settings` capability or `manage_options`;
 * connecting, disconnecting, choosing the property and refreshing need
 * `manage_options`. The controller itself is thin — all the work lives in
 * {@see GscService}.
 *
 * @since 1.0.0
 */
class GscController {

    /**
     * REST namespace shared with every other Statute SEO controller.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private const NAMESPACE_V1 = 'statute-seo/v1';

    /**
     * Register every /gsc/* route.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_routes(): void {
        register_rest_route(
            self::NAMESPACE_V1,
            '/gsc/status',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_status' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );

        register_rest_route(
            self::NAMESPACE_V1,
            '/gsc/connect',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'connect' ),
                'permission_callback' => array( $this, 'check_write_permission' ),
            )
        );

        register_rest_route(
            self::NAMESPACE_V1,
            '/gsc/property',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'select_property' ),
                'permission_callback' => array( $this, 'check_write_permission' ),
                'args'                => array(
                    'site_url' => array(
                        'type'              => 'string',
                        'required'          => true,
                        'sanitize_callback' => 'esc_url_raw',
                    ),
                ),
            )
        );

        register_rest_route(
            self::NAMESPACE_V1,
            '/gsc/properties/refresh',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'refresh_properties' ),
                'permission_callback' => array( $this, 'check_write_permission' ),
            )
        );

        register_rest_route(
            self::NAMESPACE_V1,
            '/gsc/disconnect',
            array(
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => array( $this, 'disconnect' ),
                'permission_callback' => array( $this, 'check_write_permission' ),
            )
        );

        register_rest_route(
            self::NAMESPACE_V1,
            '/gsc/performance',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_performance' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => array(
                    'start_date' => array(
                        'type'              => 'string',
                        'required'          => true,
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                    'end_date'   => array(
                        'type'              => 'string',
                        'required'          => true,
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                    'dimension'  => array(
                        'type'              => 'string',
                        'required'          => false,
                        'default'           => 'query',
                        'enum'              => array( 'query', 'page', 'date', 'totals' ),
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                    'row_limit'  => array(
                        'type'              => 'integer',
                        'required'          => false,
                        'default'           => 10,
                        'sanitize_callback' => 'absint',
                    ),
                ),
            )
        );

        register_rest_route(
            self::NAMESPACE_V1,
            '/gsc/coverage',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_coverage' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );

        register_rest_route(
            self::NAMESPACE_V1,
            '/gsc/refresh',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'refresh_cache' ),
                'permission_callback' => array( $this, 'check_write_permission' ),
            )
        );
    }

    /**
     * Permission callback for the read routes.
     *
     * Allows the dedicated `statute_seo_settings` capability or
     * `manage_options` for super-admins ({@see SearchConsoleAccess}).
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $_request REST request (unused).
     *
     * @return bool True when the current user may read Search Console data.
     */
    public function check_permission( WP_REST_Request $_request ): bool { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        return SearchConsoleAccess::can_read();
    }

    /**
     * Permission callback for the routes that change the connection: manage_options.
     *
     * Connecting, disconnecting, choosing the property and refreshing are
     * done from the Search Console page, which is for administrators only.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $_request REST request (unused).
     *
     * @return bool True when the current user can manage options.
     */
    public function check_write_permission( WP_REST_Request $_request ): bool { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        return SiteWideAccess::can_manage();
    }

    /**
     * GET /gsc/status — surface connection state for the Vue page.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $_request REST request (unused).
     *
     * @return WP_REST_Response
     */
    public function get_status( WP_REST_Request $_request ): WP_REST_Response { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        $service    = $this->service();
        $connection = $service->get_connection();

        return new WP_REST_Response(
            array(
                'connected'      => $service->is_connected(),
                'account_email'  => $connection['account_email'] ?? null,
                'property'       => $connection['property'] ?? null,
                'properties'     => $connection['properties'] ?? array(),
                'connected_at'   => $connection['connected_at'] ?? null,
                'last_synced_at' => $connection['last_synced_at'] ?? null,
                'site_url'       => home_url( '/' ),
                'google_verify'  => (string) Settings::get( 'general', 'google_verify', '' ),
            ),
            200
        );
    }

    /**
     * POST /gsc/connect — start the OAuth flow.
     *
     * Returns an `authorize_url` the browser should be redirected to. The
     * return URL carries a nonce the return handler checks before it
     * finishes connecting.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $_request REST request (unused).
     *
     * @return WP_REST_Response
     */
    public function connect( WP_REST_Request $_request ): WP_REST_Response { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        $result = $this->service()->start_oauth( GscOAuthReturn::return_url() );

        if ( is_wp_error( $result ) ) {
            return $this->error_response( $result );
        }

        return new WP_REST_Response(
            array(
                'success'       => true,
                'authorize_url' => $result,
            ),
            200
        );
    }

    /**
     * POST /gsc/property — switch the selected GSC property.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request REST request.
     *
     * @return WP_REST_Response
     */
    public function select_property( WP_REST_Request $request ): WP_REST_Response {
        $site_url = (string) $request->get_param( 'site_url' );
        $result   = $this->service()->select_property( $site_url );

        if ( is_wp_error( $result ) ) {
            return $this->error_response( $result );
        }

        return new WP_REST_Response(
            array(
                'success'  => true,
                'site_url' => $site_url,
            ),
            200
        );
    }

    /**
     * POST /gsc/properties/refresh — list the Google account's properties again.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $_request REST request (unused).
     *
     * @return WP_REST_Response
     */
    public function refresh_properties( WP_REST_Request $_request ): WP_REST_Response { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        $result = $this->service()->refresh_properties();

        if ( is_wp_error( $result ) ) {
            return $this->error_response( $result );
        }

        return new WP_REST_Response( array( 'properties' => $result ), 200 );
    }

    /**
     * DELETE /gsc/disconnect — revoke the connection and clear local state.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $_request REST request (unused).
     *
     * @return WP_REST_Response
     */
    public function disconnect( WP_REST_Request $_request ): WP_REST_Response { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        $result = $this->service()->disconnect();

        if ( is_wp_error( $result ) ) {
            return $this->error_response( $result );
        }

        return new WP_REST_Response( array( 'success' => true ), 200 );
    }

    /**
     * GET /gsc/performance — return Search Analytics rows for a date range.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request REST request.
     *
     * @return WP_REST_Response
     */
    public function get_performance( WP_REST_Request $request ): WP_REST_Response {
        $start_date = (string) $request->get_param( 'start_date' );
        $end_date   = (string) $request->get_param( 'end_date' );
        $dimension  = (string) $request->get_param( 'dimension' );
        $row_limit  = (int) $request->get_param( 'row_limit' );

        $result = $this->service()->get_search_performance( $start_date, $end_date, $dimension, $row_limit );

        if ( is_wp_error( $result ) ) {
            return $this->error_response( $result );
        }

        return new WP_REST_Response(
            array(
                'success'    => true,
                'start_date' => $start_date,
                'end_date'   => $end_date,
                'dimension'  => $dimension,
                'rows'       => isset( $result['rows'] ) && is_array( $result['rows'] ) ? $result['rows'] : array(),
            ),
            200
        );
    }

    /**
     * GET /gsc/coverage — return the cached coverage summary.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $_request REST request (unused).
     *
     * @return WP_REST_Response
     */
    public function get_coverage( WP_REST_Request $_request ): WP_REST_Response { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        $result = $this->service()->get_index_coverage();

        if ( is_wp_error( $result ) ) {
            return $this->error_response( $result );
        }

        return new WP_REST_Response(
            array(
                'success'  => true,
                'coverage' => $result,
            ),
            200
        );
    }

    /**
     * POST /gsc/refresh — bypass cache and refetch performance data.
     *
     * Clears every row in the GSC cache table. The next /gsc/performance
     * call will go to Connect and repopulate.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $_request REST request (unused).
     *
     * @return WP_REST_Response
     */
    public function refresh_cache( WP_REST_Request $_request ): WP_REST_Response { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- REST API signature.
        $cleared = $this->service()->clear_cache();
        return new WP_REST_Response(
            array(
                'success' => true,
                'cleared' => $cleared,
            ),
            200
        );
    }

    /**
     * Build the Search Console service with the plugin's Statute Cloud client.
     *
     * @since 1.0.0
     *
     * @return GscService The service.
     */
    private function service(): GscService {
        return new GscService( Plugin::get_instance()->get_cloud_api() );
    }

    /**
     * Turn a service error into the REST error body the Search Console page reads.
     *
     * The code is Connect's own code when the error carries one, so the page
     * can tell a refused property from any other failure.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error The error.
     *
     * @return WP_REST_Response The error response.
     */
    private function error_response( WP_Error $error ): WP_REST_Response {
        return new WP_REST_Response(
            array(
                'success' => false,
                'code'    => GscService::error_code( $error ),
                'message' => $error->get_error_message(),
            ),
            $this->wp_error_status( $error )
        );
    }

    /**
     * Map a WP_Error to a sensible HTTP status code.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error The error.
     *
     * @return int
     */
    private function wp_error_status( WP_Error $error ): int {
        $data = $error->get_error_data();
        if ( is_array( $data ) && isset( $data['status'] ) ) {
            return (int) $data['status'];
        }
        $code = $error->get_error_code();
        if ( 'not_connected' === $code || 'unknown_property' === $code ) {
            return 400;
        }
        if ( 'cloud_unreachable' === $code ) {
            return 503;
        }
        return 500;
    }
}
