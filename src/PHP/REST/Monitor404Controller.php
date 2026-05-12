<?php
namespace SeoMaestro\REST;

use SeoMaestro\Database;
use SeoMaestro\Frontend\Monitor404;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

/**
 * REST endpoints for the 404 Monitor module.
 */
class Monitor404Controller {

    /**
     * Register all 404 Monitor routes.
     */
    public function register_routes(): void {
        register_rest_route(
            'seo-maestro/v1',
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
            'seo-maestro/v1',
            '/404-monitor/redirect',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'create_redirect' ),
                'permission_callback' => array( $this, 'check_permission' ),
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
            'seo-maestro/v1',
            '/404-monitor/ignore',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'ignore_log' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => array(
                    'id' => array(
                        'type'     => 'integer',
                        'required' => true,
                    ),
                ),
            )
        );

        register_rest_route(
            'seo-maestro/v1',
            '/404-monitor/logs/(?P<id>\d+)',
            array(
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => array( $this, 'delete_log' ),
                'permission_callback' => array( $this, 'check_permission' ),
                'args'                => array(
                    'id' => array(
                        'type'     => 'integer',
                        'required' => true,
                    ),
                ),
            )
        );

        register_rest_route(
            'seo-maestro/v1',
            '/404-monitor/bulk',
            array(
                'methods'             => WP_REST_Server::CREATABLE,
                'callback'            => array( $this, 'bulk_action' ),
                'permission_callback' => array( $this, 'check_permission' ),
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
            'seo-maestro/v1',
            '/404-monitor/clear-all',
            array(
                'methods'             => WP_REST_Server::DELETABLE,
                'callback'            => array( $this, 'clear_all' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );

        register_rest_route(
            'seo-maestro/v1',
            '/404-monitor/stats',
            array(
                'methods'             => WP_REST_Server::READABLE,
                'callback'            => array( $this, 'get_stats' ),
                'permission_callback' => array( $this, 'check_permission' ),
            )
        );
    }

    /**
     * Get paginated 404 logs.
     *
     * @param WP_REST_Request $request Request object.
     * @return WP_REST_Response
     */
    public function get_logs( WP_REST_Request $request ): WP_REST_Response {
        global $wpdb;

        $table    = Database::get_404_logs_table();
        $status   = $request->get_param( 'status' );
        $search   = $request->get_param( 'search' );
        $page     = max( 1, (int) $request->get_param( 'page' ) );
        $per_page = min( 100, max( 1, (int) $request->get_param( 'per_page' ) ) );
        $orderby  = in_array( $request->get_param( 'orderby' ), array( 'uri', 'hits', 'status', 'created_at', 'updated_at' ), true ) ? $request->get_param( 'orderby' ) : 'hits';
        $order    = 'asc' === strtolower( $request->get_param( 'order' ) ) ? 'ASC' : 'DESC';

        $where  = '1=1';
        $values = array();

        if ( $status && in_array( $status, array( 'active', 'redirected', 'ignored' ), true ) ) {
            $where   .= ' AND status = %s';
            $values[] = $status;
        }

        if ( $search ) {
            $like     = '%' . $wpdb->esc_like( $search ) . '%';
            $where   .= ' AND uri LIKE %s';
            $values[] = $like;
        }

        $offset = ( $page - 1 ) * $per_page;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $total = (int) $wpdb->get_var(
            empty( $values )
                ? "SELECT COUNT(*) FROM {$table} WHERE {$where}"
                : $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE {$where}", $values )
        );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $logs = $wpdb->get_results(
            empty( $values )
                ? $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d", $per_page, $offset )
                : $wpdb->prepare( "SELECT * FROM {$table} WHERE {$where} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d", array_merge( $values, array( $per_page, $offset ) ) ),
            ARRAY_A
        );

        return new WP_REST_Response(
            array(
                'logs'        => $logs ? $logs : array(),
                'total'       => $total,
                'page'        => $page,
                'per_page'    => $per_page,
                'total_pages' => (int) ceil( $total / $per_page ),
            ),
            200
        );
    }

    /**
     * Create a redirect from a log entry.
     *
     * @param WP_REST_Request $request Request object.
     * @return WP_REST_Response
     */
    public function create_redirect( WP_REST_Request $request ): WP_REST_Response {
        global $wpdb;

        $table         = Database::get_404_logs_table();
        $id            = (int) $request->get_param( 'id' );
        $redirect_to   = $request->get_param( 'redirect_to' );
        $redirect_type = (int) $request->get_param( 'redirect_type' );
        if ( ! in_array( $redirect_type, array( 301, 302 ), true ) ) {
            $redirect_type = 301;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $result = $wpdb->update(
            $table,
            array(
                'status'        => 'redirected',
                'redirect_to'   => $redirect_to,
                'redirect_type' => $redirect_type,
                'updated_at'    => current_time( 'mysql' ),
            ),
            array( 'id' => $id ),
            array( '%s', '%s', '%d', '%s' ),
            array( '%d' )
        );

        if ( false === $result ) {
            return new WP_REST_Response(
                array(
                    'success' => false,
                    'message' => __( 'Failed to create redirect.', 'seo-maestro' ),
                ),
                500
            );
        }

        Monitor404::clear_redirect_cache();

        return new WP_REST_Response(
            array(
                'success' => true,
                'message' => __( 'Redirect created successfully.', 'seo-maestro' ),
            ),
            200
        );
    }

    /**
     * Mark a log entry as ignored.
     *
     * @param WP_REST_Request $request Request object.
     * @return WP_REST_Response
     */
    public function ignore_log( WP_REST_Request $request ): WP_REST_Response {
        global $wpdb;

        $table = Database::get_404_logs_table();
        $id    = (int) $request->get_param( 'id' );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->update(
            $table,
            array(
                'status'     => 'ignored',
                'updated_at' => current_time( 'mysql' ),
            ),
            array( 'id' => $id ),
            array( '%s', '%s' ),
            array( '%d' )
        );

        Monitor404::clear_redirect_cache();

        return new WP_REST_Response(
            array(
                'success' => true,
                'message' => __( 'Log entry ignored.', 'seo-maestro' ),
            ),
            200
        );
    }

    /**
     * Delete a single log entry.
     *
     * @param WP_REST_Request $request Request object.
     * @return WP_REST_Response
     */
    public function delete_log( WP_REST_Request $request ): WP_REST_Response {
        global $wpdb;

        $table = Database::get_404_logs_table();
        $id    = (int) $request->get_param( 'id' );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) );

        Monitor404::clear_redirect_cache();

        return new WP_REST_Response(
            array(
                'success' => true,
                'message' => __( 'Log entry deleted.', 'seo-maestro' ),
            ),
            200
        );
    }

    /**
     * Bulk action on multiple log entries.
     *
     * @param WP_REST_Request $request Request object.
     * @return WP_REST_Response
     */
    public function bulk_action( WP_REST_Request $request ): WP_REST_Response {
        global $wpdb;

        $table         = Database::get_404_logs_table();
        $action        = $request->get_param( 'action' );
        $ids           = array_map( 'intval', (array) $request->get_param( 'ids' ) );
        $redirect_to   = $request->get_param( 'redirect_to' );
        $redirect_type = (int) $request->get_param( 'redirect_type' );
        if ( ! in_array( $redirect_type, array( 301, 302 ), true ) ) {
            $redirect_type = 301;
        }

        if ( empty( $ids ) ) {
            return new WP_REST_Response(
                array(
                    'success' => false,
                    'message' => __( 'No log entries selected.', 'seo-maestro' ),
                ),
                400
            );
        }

        $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

        switch ( $action ) {
            case 'redirect':
                if ( ! $redirect_to ) {
                    return new WP_REST_Response(
                        array(
                            'success' => false,
                            'message' => __( 'Redirect URL is required.', 'seo-maestro' ),
                        ),
                        400
                    );
                }
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $wpdb->query(
                    $wpdb->prepare(
                        "UPDATE {$table} SET status = 'redirected', redirect_to = %s, redirect_type = %d, updated_at = %s WHERE id IN ({$placeholders})",
                        array_merge( array( $redirect_to, $redirect_type, current_time( 'mysql' ) ), $ids )
                    )
                );
                $message = __( 'Redirects created.', 'seo-maestro' );
                break;

            case 'ignore':
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $wpdb->query(
                    $wpdb->prepare(
                        "UPDATE {$table} SET status = 'ignored', updated_at = %s WHERE id IN ({$placeholders})",
                        array_merge( array( current_time( 'mysql' ) ), $ids )
                    )
                );
                $message = __( 'Log entries ignored.', 'seo-maestro' );
                break;

            case 'delete':
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $wpdb->query(
                    $wpdb->prepare( "DELETE FROM {$table} WHERE id IN ({$placeholders})", $ids )
                );
                $message = __( 'Log entries deleted.', 'seo-maestro' );
                break;

            default:
                return new WP_REST_Response(
                    array(
                        'success' => false,
                        'message' => __( 'Invalid bulk action.', 'seo-maestro' ),
                    ),
                    400
                );
        }

        Monitor404::clear_redirect_cache();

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
     * @return WP_REST_Response
     */
    public function clear_all(): WP_REST_Response {
        global $wpdb;

        $table = Database::get_404_logs_table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query( "TRUNCATE TABLE {$table}" );

        Monitor404::clear_redirect_cache();

        return new WP_REST_Response(
            array(
                'success' => true,
                'message' => __( 'All 404 logs cleared.', 'seo-maestro' ),
            ),
            200
        );
    }

    /**
     * Get 404 monitor stats for dashboard widget.
     *
     * @return WP_REST_Response
     */
    public function get_stats(): WP_REST_Response {
        global $wpdb;

        $table = Database::get_404_logs_table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $row = $wpdb->get_row(
            "SELECT COUNT(*) as total, SUM(status = 'active') as active, SUM(status = 'redirected') as redirected FROM {$table}",
            ARRAY_A
        );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $top_uris = $wpdb->get_results( "SELECT uri, hits FROM {$table} WHERE status = 'active' ORDER BY hits DESC LIMIT 5", ARRAY_A );

        return new WP_REST_Response(
            array(
                'total'      => (int) ( $row['total'] ?? 0 ),
                'active'     => (int) ( $row['active'] ?? 0 ),
                'redirected' => (int) ( $row['redirected'] ?? 0 ),
                'top_uris'   => $top_uris ? $top_uris : array(),
            ),
            200
        );
    }

    /**
     * Permission check: manage_options required.
     *
     * @return bool
     */
    public function check_permission(): bool {
        return current_user_can( 'seo_maestro_status_tools' ) || current_user_can( 'manage_options' );
    }
}
