<?php
/**
 * REST endpoints for the 404 Monitor module.
 *
 * @package StatuteSeo\REST
 * @since   1.0.0
 */

namespace StatuteSeo\REST;

use StatuteSeo\Services\Monitor404Access;
use StatuteSeo\Services\Monitor404Service;
use StatuteSeo\Services\SiteWideAccess;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST endpoints for the 404 Monitor module.
 *
 * @since 1.0.0
 */
class Monitor404Controller {

    /**
     * Bulk actions that only change the log, never a redirect.
     *
     * The Status & Tools capability is enough for these, unless an entry is
     * redirected. Any other action, including one the bulk route does not
     * know, needs manage_options.
     *
     * @since 1.0.0
     *
     * @var array<int, string>
     */
    private const LOG_ONLY_BULK_ACTIONS = array( 'ignore', 'delete' );

    /**
     * Register all 404 Monitor routes.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_routes(): void {
        register_rest_route(
            'statute-seo/v1',
            '/404-monitor/logs',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_logs' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => array(
                    'status'   => array(
                        'type'              => 'string',
                        'default'           => '',
                        'sanitize_callback' => 'sanitize_key',
                    ),
                    'search'   => array(
                        'type'              => 'string',
                        'default'           => '',
                        'sanitize_callback' => 'sanitize_text_field',
                    ),
                    'page'     => array(
                        'type'    => 'integer',
                        'default' => 1,
                    ),
                    'per_page' => array(
                        'type'    => 'integer',
                        'default' => 20,
                    ),
                    'orderby'  => array(
                        'type'              => 'string',
                        'default'           => 'hits',
                        'sanitize_callback' => 'sanitize_key',
                    ),
                    'order'    => array(
                        'type'              => 'string',
                        'default'           => 'desc',
                        'sanitize_callback' => 'sanitize_key',
                    ),
                ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/404-monitor/redirect',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'create_redirect' ),
                'permission_callback' => array( $this, 'check_redirect_permission' ),
                'args'                => array(
                    'id'            => array(
                        'type'     => 'integer',
                        'required' => true,
                    ),
                    'redirect_to'   => array(
                        'type'              => 'string',
                        'required'          => true,
                        'sanitize_callback' => 'esc_url_raw',
                    ),
                    'redirect_type' => array(
                        'type'    => 'integer',
                        'default' => 301,
                    ),
                ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/404-monitor/ignore',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'ignore_log' ),
                'permission_callback' => array( $this, 'check_log_write_permission' ),
                'args'                => array(
                    'id' => array(
                        'type'     => 'integer',
                        'required' => true,
                    ),
                ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/404-monitor/logs/(?P<id>\d+)',
            array(
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => array( $this, 'delete_log' ),
                'permission_callback' => array( $this, 'check_log_write_permission' ),
                'args'                => array(
                    'id' => array(
                        'type'     => 'integer',
                        'required' => true,
                    ),
                ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/404-monitor/bulk',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'bulk_action' ),
                'permission_callback' => array( $this, 'check_bulk_permission' ),
                'args'                => array(
                    'action'        => array(
                        'type'              => 'string',
                        'required'          => true,
                        'sanitize_callback' => 'sanitize_key',
                    ),
                    'ids'           => array(
                        'type'     => 'array',
                        'required' => true,
                        'items'    => array( 'type' => 'integer' ),
                    ),
                    'redirect_to'   => array(
                        'type'              => 'string',
                        'sanitize_callback' => 'esc_url_raw',
                    ),
                    'redirect_type' => array(
                        'type'    => 'integer',
                        'default' => 301,
                    ),
                ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/404-monitor/clear-all',
            array(
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => array( $this, 'clear_all' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/404-monitor/stats',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_stats' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );

        register_rest_route(
            'statute-seo/v1',
            '/404-monitor/(?P<id>\d+)/promote-to-redirect',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'promote_to_redirect' ),
                'permission_callback' => array( $this, 'check_redirect_permission' ),
                'args'                => array(
                    'id'          => array(
                        'type'              => 'integer',
                        'required'          => true,
                        'sanitize_callback' => 'absint',
                    ),
                    'target_url'  => array(
                        'type'              => 'string',
                        'required'          => true,
                        'sanitize_callback' => 'esc_url_raw',
                    ),
                    'header_code' => array(
                        'type'    => 'integer',
                        'default' => 301,
                        'enum'    => array( 301, 302, 307, 410, 451 ),
                    ),
                ),
            )
        );
    }

    /**
     * Get paginated 404 logs.
     *
     * Each page is cached until the 404 logs table changes.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request object.
     *
     * @return WP_REST_Response
     */
    public function get_logs( WP_REST_Request $request ): WP_REST_Response {
        return new WP_REST_Response(
            ( new Monitor404Service() )->logs(
                (string) $request->get_param( 'status' ),
                (string) $request->get_param( 'search' ),
                (int) $request->get_param( 'page' ),
                (int) $request->get_param( 'per_page' ),
                (string) $request->get_param( 'orderby' ),
                (string) $request->get_param( 'order' )
            ),
            200
        );
    }

    /**
     * Create a redirect from a log entry.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request object.
     *
     * @return WP_REST_Response
     */
    public function create_redirect( WP_REST_Request $request ): WP_REST_Response {
        $target_error = Monitor404Service::target_error( (string) $request->get_param( 'redirect_to' ) );
        if ( null !== $target_error ) {
            return self::target_error_response( $target_error );
        }

        $saved = ( new Monitor404Service() )->redirect(
            (int) $request->get_param( 'id' ),
            (string) $request->get_param( 'redirect_to' ),
            (int) $request->get_param( 'redirect_type' )
        );

        if ( ! $saved ) {
            return new WP_REST_Response(
                array(
                    'success' => false,
                    'message' => __( 'Failed to create redirect.', 'statute-seo' ),
                ),
                500
            );
        }

        return new WP_REST_Response(
            array(
                'success' => true,
                'message' => __( 'Redirect created successfully.', 'statute-seo' ),
            ),
            200
        );
    }

    /**
     * Mark a log entry as ignored.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request object.
     *
     * @return WP_REST_Response
     */
    public function ignore_log( WP_REST_Request $request ): WP_REST_Response {
        ( new Monitor404Service() )->ignore( (int) $request->get_param( 'id' ) );

        return new WP_REST_Response(
            array(
                'success' => true,
                'message' => __( 'Log entry ignored.', 'statute-seo' ),
            ),
            200
        );
    }

    /**
     * Delete a single log entry.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request object.
     *
     * @return WP_REST_Response
     */
    public function delete_log( WP_REST_Request $request ): WP_REST_Response {
        ( new Monitor404Service() )->delete( (int) $request->get_param( 'id' ) );

        return new WP_REST_Response(
            array(
                'success' => true,
                'message' => __( 'Log entry deleted.', 'statute-seo' ),
            ),
            200
        );
    }

    /**
     * Bulk action on multiple log entries.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request object.
     *
     * @return WP_REST_Response
     */
    public function bulk_action( WP_REST_Request $request ): WP_REST_Response {
        $service     = new Monitor404Service();
        $action      = $request->get_param( 'action' );
        $ids         = array_map( 'intval', (array) $request->get_param( 'ids' ) );
        $redirect_to = $request->get_param( 'redirect_to' );

        if ( empty( $ids ) ) {
            return new WP_REST_Response(
                array(
                    'success' => false,
                    'message' => __( 'No log entries selected.', 'statute-seo' ),
                ),
                400
            );
        }

        switch ( $action ) {
            case 'redirect':
                if ( ! $redirect_to ) {
                    return new WP_REST_Response(
                        array(
                            'success' => false,
                            'message' => __( 'Redirect URL is required.', 'statute-seo' ),
                        ),
                        400
                    );
                }
                $target_error = Monitor404Service::target_error( (string) $redirect_to );
                if ( null !== $target_error ) {
                    return self::target_error_response( $target_error );
                }
                if ( ! $service->bulk_redirect( $ids, (string) $redirect_to, (int) $request->get_param( 'redirect_type' ) ) ) {
                    return new WP_REST_Response(
                        array(
                            'success' => false,
                            'message' => __( 'Failed to create redirects.', 'statute-seo' ),
                        ),
                        500
                    );
                }
                $message = __( 'Redirects created.', 'statute-seo' );
                break;

            case 'ignore':
                $service->bulk_ignore( $ids );
                $message = __( 'Log entries ignored.', 'statute-seo' );
                break;

            case 'delete':
                $service->bulk_delete( $ids );
                $message = __( 'Log entries deleted.', 'statute-seo' );
                break;

            default:
                return new WP_REST_Response(
                    array(
                        'success' => false,
                        'message' => __( 'Invalid bulk action.', 'statute-seo' ),
                    ),
                    400
                );
        }

        return new WP_REST_Response(
            array(
                'success' => true,
                'message' => $message,
            ),
            200
        );
    }

    /**
     * Clear all 404 log entries.
     *
     * A redirected entry is a live redirect, so users who cannot manage
     * redirects clear every other entry and keep the redirected ones.
     *
     * @since 1.0.0
     *
     * @return WP_REST_Response
     */
    public function clear_all(): WP_REST_Response {
        $keep_redirected = ! SiteWideAccess::can_manage();

        ( new Monitor404Service() )->clear( $keep_redirected );

        return new WP_REST_Response(
            array(
                'success' => true,
                'message' => $keep_redirected
                    ? __( '404 logs cleared. Redirected entries were kept, because only administrators can remove redirects.', 'statute-seo' )
                    : __( 'All 404 logs cleared.', 'statute-seo' ),
            ),
            200
        );
    }

    /**
     * Get 404 monitor stats for dashboard widget.
     *
     * The stats are cached until the 404 logs table changes.
     *
     * @since 1.0.0
     *
     * @return WP_REST_Response
     */
    public function get_stats(): WP_REST_Response {
        return new WP_REST_Response( ( new Monitor404Service() )->stats(), 200 );
    }

    /**
     * Promote a 404 log entry to a live redirect in the redirections table.
     *
     * Creates a new redirect via RedirectionService then marks the log row as
     * redirected so the 404 monitor reflects the action immediately.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request REST request containing id, target_url, header_code.
     *
     * @return WP_REST_Response|WP_Error 201 response with redirect_id on success, WP_Error on failure.
     */
    public function promote_to_redirect( WP_REST_Request $request ) {
        $result = ( new Monitor404Service() )->promote(
            (int) $request->get_param( 'id' ),
            (string) $request->get_param( 'target_url' ),
            (int) $request->get_param( 'header_code' )
        );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        return new WP_REST_Response(
            array(
                'success'     => true,
                'redirect_id' => $result,
            ),
            201
        );
    }

    /**
     * Permission check for the log routes: Status & Tools or manage_options.
     *
     * @since 1.0.0
     *
     * @return bool True when the current user may read and tidy the 404 log.
     */
    public function check_permission(): bool {
        return Monitor404Access::can_view();
    }

    /**
     * Permission check for the routes that create redirects.
     *
     * A redirect from the 404 monitor is served to every visitor, so it
     * needs the same permission as the Redirections screen.
     *
     * @since 1.0.0
     *
     * @return bool True when the current user may manage redirects.
     */
    public function check_redirect_permission(): bool {
        return Monitor404Access::can_redirect();
    }

    /**
     * Permission check for the bulk route.
     *
     * Ignoring and deleting log entries need the log permission, and the
     * redirect permission when an entry is redirected. Every other action,
     * the redirect action or one the route does not know, needs the redirect
     * permission, so a new action is closed until it is listed here.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request carrying the `action` param.
     *
     * @return bool True when the current user may run the requested bulk action.
     */
    public function check_bulk_permission( WP_REST_Request $request ): bool {
        $action = sanitize_key( (string) $request->get_param( 'action' ) );
        if ( in_array( $action, self::LOG_ONLY_BULK_ACTIONS, true ) ) {
            return Monitor404Access::can_write_entries( (array) $request->get_param( 'ids' ) );
        }

        return $this->check_redirect_permission();
    }

    /**
     * Permission check for ignoring or deleting one log entry.
     *
     * The log permission is enough unless the entry is redirected: ignoring
     * or deleting it switches its redirect off, which needs the redirect
     * permission.
     *
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request carrying the `id` param.
     *
     * @return bool True when the current user may ignore or delete the entry.
     */
    public function check_log_write_permission( WP_REST_Request $request ): bool {
        return Monitor404Access::can_write_entries( array( $request->get_param( 'id' ) ) );
    }

    /**
     * The 400 response for a target URL too long to store.
     *
     * @since 1.0.0
     *
     * @param WP_Error $error Error from {@see Monitor404Service::target_error()}.
     *
     * @return WP_REST_Response
     */
    private static function target_error_response( WP_Error $error ): WP_REST_Response {
        return new WP_REST_Response(
            array(
                'success' => false,
                'message' => $error->get_error_message(),
            ),
            400
        );
    }
}
