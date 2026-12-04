<?php
/**
 * REST endpoints for the 404 Monitor module.
 *
 * @package StatuteSeo\REST
 * @since   1.0.0
 */

namespace StatuteSeo\REST;

use StatuteSeo\Database;
use StatuteSeo\Frontend\Monitor404;
use StatuteSeo\Services\ModuleRegistry;
use StatuteSeo\Services\RedirectionService;
use StatuteSeo\Services\SiteWideAccess;
use StatuteSeo\Utils\QueryCache;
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

        $offset       = ( $page - 1 ) * $per_page;
        $replacements = array_merge( array( $table ), $values, array( $per_page, $offset ) );

        $cache_key = QueryCache::key( '404_logs_page', array( QueryCache::LOGS_404 ), array( $where, $values, $orderby, $order, $per_page, $offset ) );
        $cached    = wp_cache_get( $cache_key, QueryCache::GROUP );

        if ( false === $cached ) {
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $where only contains literal SQL fragments with %s placeholders for $values; $orderby/$order are whitelisted via in_array() above. Custom table, cached in the object cache.
            $total = (int) $wpdb->get_var(
                $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE {$where}", array_merge( array( $table ), $values ) )
            );

            $logs = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT * FROM %i WHERE {$where} ORDER BY {$orderby} {$order} LIMIT %d OFFSET %d",
                    $replacements
                ),
                ARRAY_A
            );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter

            $cached = array(
                'total' => $total,
                'logs'  => $logs ? $logs : array(),
            );
            wp_cache_set( $cache_key, $cached, QueryCache::GROUP, QueryCache::TTL );
        }

        $total = $cached['total'];
        $logs  = $cached['logs'];

        return new WP_REST_Response(
            array(
                'logs'        => $logs,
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
     * @since 1.0.0
     *
     * @param WP_REST_Request $request Request object.
     *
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

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Write to a custom table; invalidates the cached reads of the table below.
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
                    'message' => __( 'Failed to create redirect.', 'statute-seo' ),
                ),
                500
            );
        }

        QueryCache::invalidate( QueryCache::LOGS_404 );
        Monitor404::clear_redirect_cache();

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
        global $wpdb;

        $table = Database::get_404_logs_table();
        $id    = (int) $request->get_param( 'id' );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Write to a custom table; invalidates the cached reads of the table below.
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

        QueryCache::invalidate( QueryCache::LOGS_404 );
        Monitor404::clear_redirect_cache();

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
        global $wpdb;

        $table = Database::get_404_logs_table();
        $id    = (int) $request->get_param( 'id' );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Write to a custom table; invalidates the cached reads of the table below.
        $wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) );

        QueryCache::invalidate( QueryCache::LOGS_404 );
        Monitor404::clear_redirect_cache();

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
                    'message' => __( 'No log entries selected.', 'statute-seo' ),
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
                            'message' => __( 'Redirect URL is required.', 'statute-seo' ),
                        ),
                        400
                    );
                }
                // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $placeholders is built from array_fill() with literal '%d' strings, $ids are passed through array_map('absint') above. Custom table write; the cached reads of the table are invalidated below.
                $wpdb->query(
                    $wpdb->prepare(
                        "UPDATE %i SET status = 'redirected', redirect_to = %s, redirect_type = %d, updated_at = %s WHERE id IN ({$placeholders})",
                        array_merge( array( $table, $redirect_to, $redirect_type, current_time( 'mysql' ) ), $ids )
                    )
                );
                // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
                $message = __( 'Redirects created.', 'statute-seo' );
                break;

            case 'ignore':
                // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $placeholders is built from array_fill() with literal '%d' strings, $ids validated as integers above. Custom table write; the cached reads of the table are invalidated below.
                $wpdb->query(
                    $wpdb->prepare(
                        "UPDATE %i SET status = 'ignored', updated_at = %s WHERE id IN ({$placeholders})",
                        array_merge( array( $table, current_time( 'mysql' ) ), $ids )
                    )
                );
                // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
                $message = __( 'Log entries ignored.', 'statute-seo' );
                break;

            case 'delete':
                // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $placeholders is built from array_fill() with literal '%d' strings, $ids validated as integers above. Custom table write; the cached reads of the table are invalidated below.
                $wpdb->query(
                    $wpdb->prepare( "DELETE FROM %i WHERE id IN ({$placeholders})", array_merge( array( $table ), $ids ) )
                );
                // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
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

        QueryCache::invalidate( QueryCache::LOGS_404 );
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
     * A redirected entry is a live redirect, so users who cannot manage
     * redirects clear every other entry and keep the redirected ones.
     *
     * @since 1.0.0
     *
     * @return WP_REST_Response
     */
    public function clear_all(): WP_REST_Response {
        global $wpdb;

        $table = Database::get_404_logs_table();

        if ( SiteWideAccess::can_manage() ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table write; the cached reads of the table are invalidated below.
            $wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', $table ) );
            $message = __( 'All 404 logs cleared.', 'statute-seo' );
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table write; the cached reads of the table are invalidated below.
            $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE status != 'redirected'", $table ) );
            $message = __( '404 logs cleared. Redirected entries were kept, because only administrators can remove redirects.', 'statute-seo' );
        }

        QueryCache::invalidate( QueryCache::LOGS_404 );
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
     * Get 404 monitor stats for dashboard widget.
     *
     * The stats are cached until the 404 logs table changes.
     *
     * @since 1.0.0
     *
     * @return WP_REST_Response
     */
    public function get_stats(): WP_REST_Response {
        $cache_key = QueryCache::key( '404_logs_stats', array( QueryCache::LOGS_404 ), array() );
        $cached    = wp_cache_get( $cache_key, QueryCache::GROUP );

        if ( false === $cached ) {
            global $wpdb;

            $table = Database::get_404_logs_table();

            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery -- Custom table, cached in the object cache.
            $row = $wpdb->get_row(
                $wpdb->prepare( "SELECT COUNT(*) as total, SUM(status = 'active') as active, SUM(status = 'redirected') as redirected FROM %i", $table ),
                ARRAY_A
            );

            $top_uris = $wpdb->get_results( $wpdb->prepare( "SELECT uri, hits FROM %i WHERE status = 'active' ORDER BY hits DESC LIMIT 5", $table ), ARRAY_A );
            // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery

            $cached = array(
                'row'      => $row,
                'top_uris' => $top_uris,
            );
            wp_cache_set( $cache_key, $cached, QueryCache::GROUP, QueryCache::TTL );
        }

        $row      = $cached['row'];
        $top_uris = $cached['top_uris'];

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
        if ( ! ModuleRegistry::is_enabled( 'redirections' ) ) {
            return new WP_Error( 'module_disabled', __( 'Redirections module is not enabled.', 'statute-seo' ), array( 'status' => 400 ) );
        }

        global $wpdb;
        $table = Database::get_404_logs_table();
        $id    = (int) $request->get_param( 'id' );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads the row this request is about to change, so it must come from the database.
        $log_row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $id ), ARRAY_A );
        if ( ! $log_row ) {
            return new WP_Error( 'not_found', __( '404 log entry not found.', 'statute-seo' ), array( 'status' => 404 ) );
        }

        $service = new RedirectionService();
        $result  = $service->create(
            array(
                'source_url'  => (string) $log_row['uri'],
                'target_url'  => (string) $request->get_param( 'target_url' ),
                'header_code' => (int) $request->get_param( 'header_code' ),
                'status'      => 'active',
            )
        );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Write to a custom table; invalidates the cached reads of the table below.
        $wpdb->update(
            $table,
            array(
                'status'        => 'redirected',
                'redirect_to'   => (string) $request->get_param( 'target_url' ),
                'redirect_type' => (int) $request->get_param( 'header_code' ),
                'updated_at'    => current_time( 'mysql' ),
            ),
            array( 'id' => $id ),
            array( '%s', '%s', '%d', '%s' ),
            array( '%d' )
        );

        QueryCache::invalidate( QueryCache::LOGS_404 );
        Monitor404::clear_redirect_cache();

        return new WP_REST_Response(
            array(
                'success'     => true,
                'redirect_id' => (int) $result,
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
        return current_user_can( 'statute_seo_status_tools' ) || current_user_can( 'manage_options' );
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
        return SiteWideAccess::can_manage();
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
            return $this->can_write_log_entries( (array) $request->get_param( 'ids' ) );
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
        return $this->can_write_log_entries( array( $request->get_param( 'id' ) ) );
    }

    /**
     * Whether the current user may ignore or delete the given log entries.
     *
     * @since 1.0.0
     *
     * @param array<int, mixed> $ids Log entry IDs.
     *
     * @return bool True for users who can manage redirects, or for log users when no entry is redirected.
     */
    private function can_write_log_entries( array $ids ): bool {
        if ( $this->check_redirect_permission() ) {
            return true;
        }

        if ( ! $this->check_permission() ) {
            return false;
        }

        return ! $this->has_redirected_entries( $ids );
    }

    /**
     * Whether any of the given log entries is redirected.
     *
     * @since 1.0.0
     *
     * @param array<int, mixed> $ids Log entry IDs.
     *
     * @return bool True when at least one entry has the `redirected` status.
     */
    private function has_redirected_entries( array $ids ): bool {
        global $wpdb;

        $ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
        if ( empty( $ids ) ) {
            return false;
        }

        $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $placeholders is built from array_fill() with literal '%d' strings and $ids are absint()ed. A permission check must read the current status, not a cached one.
        $count = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM %i WHERE status = 'redirected' AND id IN ({$placeholders})",
                array_merge( array( Database::get_404_logs_table() ), $ids )
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber

        return $count > 0;
    }
}
