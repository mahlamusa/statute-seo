<?php
/**
 * Reads and changes the 404 log.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

use StatuteSeo\Database;
use StatuteSeo\Frontend\Monitor404;
use StatuteSeo\Utils\QueryCache;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * The 404 monitor actions: list the log, read its stats, redirect, ignore
 * or delete entries, clear the log and promote an entry to a redirect rule.
 *
 * Shared by the 404 monitor REST routes and the 404 abilities. Callers check
 * permission first, with {@see Monitor404Access}. Reads are cached until the
 * 404 logs table changes; every write clears that cache and the cached
 * redirect map of the monitor.
 *
 * @since 1.0.0
 */
class Monitor404Service {

    /**
     * Statuses a log entry can have.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public const STATUSES = array( 'active', 'redirected', 'ignored' );

    /**
     * Columns the log can be sorted by.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    public const ORDERBY = array( 'uri', 'hits', 'status', 'created_at', 'updated_at' );

    /**
     * Redirect types a log entry can redirect with.
     *
     * @since 1.0.0
     *
     * @var int[]
     */
    public const REDIRECT_TYPES = array( 301, 302 );

    /**
     * Longest target URL a log entry or a redirect rule stores.
     *
     * Matches the varchar(2048) columns. Longer targets are refused, as the
     * bulk write would otherwise be cut short by the database.
     *
     * @since 1.0.0
     *
     * @var int
     */
    public const MAX_TARGET_LENGTH = 2048;

    /**
     * One page of the log.
     *
     * Each page is cached until the 404 logs table changes.
     *
     * @since 1.0.0
     *
     * @param string $status   Only entries with this status; any other value lists all.
     * @param string $search   Only entries whose URI contains this text.
     * @param int    $page     Page number, from 1.
     * @param int    $per_page Entries per page, 1 to 100.
     * @param string $orderby  Column to sort by, one of {@see self::ORDERBY}; hits otherwise.
     * @param string $order    `asc`, or descending otherwise.
     *
     * @return array{logs: array<int, array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int} Page.
     */
    public function logs( string $status, string $search, int $page, int $per_page, string $orderby, string $order ): array {
        global $wpdb;

        $table    = Database::get_404_logs_table();
        $page     = max( 1, $page );
        $per_page = min( 100, max( 1, $per_page ) );
        $orderby  = in_array( $orderby, self::ORDERBY, true ) ? $orderby : 'hits';
        $order    = 'asc' === strtolower( $order ) ? 'ASC' : 'DESC';

        $where  = '1=1';
        $values = array();

        if ( $status && in_array( $status, self::STATUSES, true ) ) {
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

        return array(
            'logs'        => $cached['logs'],
            'total'       => $total,
            'page'        => $page,
            'per_page'    => $per_page,
            'total_pages' => (int) ceil( $total / $per_page ),
        );
    }

    /**
     * One log entry, read from the database.
     *
     * @since 1.0.0
     *
     * @param int $id Log entry ID.
     *
     * @return array<string, mixed>|null Row, or null when there is none.
     */
    public function find( int $id ): ?array {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads the row a caller is about to change, so it must come from the database.
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Database::get_404_logs_table(), $id ), ARRAY_A );

        return is_array( $row ) ? $row : null;
    }

    /**
     * Redirect one log entry, served by the 404 monitor.
     *
     * @since 1.0.0
     *
     * @param int    $id            Log entry ID.
     * @param string $redirect_to   Sanitized target URL.
     * @param int    $redirect_type 301 or 302; anything else is saved as 301.
     *
     * @return bool False when the target is too long or the database refused the write.
     */
    public function redirect( int $id, string $redirect_to, int $redirect_type ): bool {
        if ( null !== self::target_error( $redirect_to ) || ! self::mark_redirected( $id, $redirect_to, self::redirect_type( $redirect_type ) ) ) {
            return false;
        }

        self::changed();

        return true;
    }

    /**
     * Mark one log entry as ignored.
     *
     * @since 1.0.0
     *
     * @param int $id Log entry ID.
     *
     * @return void
     */
    public function ignore( int $id ): void {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Write to a custom table; invalidates the cached reads of the table below.
        $wpdb->update(
            Database::get_404_logs_table(),
            array(
                'status'     => 'ignored',
                'updated_at' => current_time( 'mysql' ),
            ),
            array( 'id' => $id ),
            array( '%s', '%s' ),
            array( '%d' )
        );

        self::changed();
    }

    /**
     * Delete one log entry.
     *
     * @since 1.0.0
     *
     * @param int $id Log entry ID.
     *
     * @return void
     */
    public function delete( int $id ): void {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Write to a custom table; invalidates the cached reads of the table below.
        $wpdb->delete( Database::get_404_logs_table(), array( 'id' => $id ), array( '%d' ) );

        self::changed();
    }

    /**
     * Redirect several log entries to one target.
     *
     * @since 1.0.0
     *
     * @param int[]  $ids           Log entry IDs. An empty list changes nothing.
     * @param string $redirect_to   Sanitized target URL.
     * @param int    $redirect_type 301 or 302; anything else is saved as 301.
     *
     * @return bool False when the target is too long or the database refused the write.
     */
    public function bulk_redirect( array $ids, string $redirect_to, int $redirect_type ): bool {
        global $wpdb;

        if ( null !== self::target_error( $redirect_to ) ) {
            return false;
        }

        if ( empty( $ids ) ) {
            return true;
        }

        $placeholders = self::id_placeholders( $ids );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $placeholders holds one literal '%d' per ID, $ids are integers. Custom table write; the cached reads of the table are invalidated below.
        $result = $wpdb->query(
            $wpdb->prepare(
                "UPDATE %i SET status = 'redirected', redirect_to = %s, redirect_type = %d, updated_at = %s WHERE id IN ({$placeholders})",
                array_merge( array( Database::get_404_logs_table(), $redirect_to, self::redirect_type( $redirect_type ), current_time( 'mysql' ) ), $ids )
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter

        self::changed();

        return false !== $result;
    }

    /**
     * Mark several log entries as ignored.
     *
     * @since 1.0.0
     *
     * @param int[] $ids Log entry IDs. An empty list changes nothing.
     *
     * @return void
     */
    public function bulk_ignore( array $ids ): void {
        global $wpdb;

        if ( empty( $ids ) ) {
            return;
        }

        $placeholders = self::id_placeholders( $ids );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $placeholders holds one literal '%d' per ID, $ids are integers. Custom table write; the cached reads of the table are invalidated below.
        $wpdb->query(
            $wpdb->prepare(
                "UPDATE %i SET status = 'ignored', updated_at = %s WHERE id IN ({$placeholders})",
                array_merge( array( Database::get_404_logs_table(), current_time( 'mysql' ) ), $ids )
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter

        self::changed();
    }

    /**
     * Delete several log entries.
     *
     * @since 1.0.0
     *
     * @param int[] $ids Log entry IDs. An empty list changes nothing.
     *
     * @return void
     */
    public function bulk_delete( array $ids ): void {
        global $wpdb;

        if ( empty( $ids ) ) {
            return;
        }

        $placeholders = self::id_placeholders( $ids );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- $placeholders holds one literal '%d' per ID, $ids are integers. Custom table write; the cached reads of the table are invalidated below.
        $wpdb->query(
            $wpdb->prepare( "DELETE FROM %i WHERE id IN ({$placeholders})", array_merge( array( Database::get_404_logs_table() ), $ids ) )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

        self::changed();
    }

    /**
     * Clear the log.
     *
     * @since 1.0.0
     *
     * @param bool $keep_redirected Whether to keep the redirected entries, which are live redirects.
     *
     * @return void
     */
    public function clear( bool $keep_redirected ): void {
        global $wpdb;

        $table = Database::get_404_logs_table();

        if ( $keep_redirected ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table write; the cached reads of the table are invalidated below.
            $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE status != 'redirected'", $table ) );
        } else {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table write; the cached reads of the table are invalidated below.
            $wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', $table ) );
        }

        self::changed();
    }

    /**
     * Counts and the most missed URIs, for the dashboard widget.
     *
     * The stats are cached until the 404 logs table changes.
     *
     * @since 1.0.0
     *
     * @return array{total: int, active: int, redirected: int, top_uris: array<int, array<string, mixed>>} Stats.
     */
    public function stats(): array {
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

        $row = $cached['row'];

        return array(
            'total'      => (int) ( $row['total'] ?? 0 ),
            'active'     => (int) ( $row['active'] ?? 0 ),
            'redirected' => (int) ( $row['redirected'] ?? 0 ),
            'top_uris'   => $cached['top_uris'] ? $cached['top_uris'] : array(),
        );
    }

    /**
     * Promote a log entry to a redirect rule of the Redirections module.
     *
     * Creates the rule with {@see RedirectionService}, then marks the entry
     * as redirected so the 404 monitor shows the change at once. When the
     * entry cannot be marked, the new rule is deleted again so no rule is
     * left without its entry.
     *
     * @since 1.0.0
     *
     * @param int    $id          Log entry ID.
     * @param string $target_url  Sanitized target URL.
     * @param int    $header_code HTTP code of the rule, one of {@see RedirectionService::VALID_CODES}.
     *
     * @return int|WP_Error ID of the new rule; `module_disabled` while Redirections is off, `target_too_long` for a target longer than {@see self::MAX_TARGET_LENGTH}, `not_found` without the entry, the error of {@see RedirectionService::create()}, or `db_error` when the entry cannot be marked redirected.
     */
    public function promote( int $id, string $target_url, int $header_code ) {
        if ( ! ModuleRegistry::is_enabled( 'redirections' ) ) {
            return new WP_Error( 'module_disabled', __( 'Redirections module is not enabled.', 'statute-seo' ), array( 'status' => 400 ) );
        }

        $target_error = self::target_error( $target_url );
        if ( null !== $target_error ) {
            return $target_error;
        }

        $log_row = $this->find( $id );
        if ( ! $log_row ) {
            return new WP_Error( 'not_found', __( '404 log entry not found.', 'statute-seo' ), array( 'status' => 404 ) );
        }

        $redirects = new RedirectionService();
        $result    = $redirects->create(
            array(
                'source_url'  => (string) $log_row['uri'],
                'target_url'  => $target_url,
                'header_code' => $header_code,
                'status'      => 'active',
            )
        );

        if ( is_wp_error( $result ) ) {
            return $result;
        }

        if ( ! self::mark_redirected( $id, $target_url, $header_code ) ) {
            $redirects->delete( (int) $result );
            return new WP_Error( 'db_error', __( 'Could not mark the 404 log entry as redirected.', 'statute-seo' ), array( 'status' => 500 ) );
        }

        self::changed();

        return (int) $result;
    }

    /**
     * The error for a target URL too long to store.
     *
     * Counts characters, as the varchar column does.
     *
     * @since 1.0.0
     *
     * @param string $redirect_to Sanitized target URL.
     *
     * @return WP_Error|null `target_too_long` with status 400 when the target is longer than {@see self::MAX_TARGET_LENGTH}, null otherwise.
     */
    public static function target_error( string $redirect_to ): ?WP_Error {
        if ( mb_strlen( $redirect_to ) <= self::MAX_TARGET_LENGTH ) {
            return null;
        }

        return new WP_Error(
            'target_too_long',
            sprintf(
                /* translators: %d: maximum number of characters. */
                __( 'The redirect URL is too long. Use at most %d characters.', 'statute-seo' ),
                self::MAX_TARGET_LENGTH
            ),
            array( 'status' => 400 )
        );
    }

    /**
     * Whether any of the given log entries is redirected.
     *
     * Reads the current status from the database, as permission checks
     * depend on it.
     *
     * @since 1.0.0
     *
     * @param array<int, mixed> $ids Log entry IDs.
     *
     * @return bool True when at least one entry has the `redirected` status.
     */
    public function has_redirected_entries( array $ids ): bool {
        global $wpdb;

        $ids = array_values( array_filter( array_map( 'absint', $ids ) ) );
        if ( empty( $ids ) ) {
            return false;
        }

        $placeholders = self::id_placeholders( $ids );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $placeholders holds one literal '%d' per ID and $ids are absint()ed. A permission check must read the current status, not a cached one.
        $count = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM %i WHERE status = 'redirected' AND id IN ({$placeholders})",
                array_merge( array( Database::get_404_logs_table() ), $ids )
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter

        return $count > 0;
    }

    /**
     * Mark one log entry as redirected.
     *
     * @since 1.0.0
     *
     * @param int    $id            Log entry ID.
     * @param string $redirect_to   Sanitized target URL.
     * @param int    $redirect_type HTTP code, saved as given.
     *
     * @return bool False when the database refused the write.
     */
    private static function mark_redirected( int $id, string $redirect_to, int $redirect_type ): bool {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Write to a custom table; the caller invalidates the cached reads of the table.
        $result = $wpdb->update(
            Database::get_404_logs_table(),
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

        return false !== $result;
    }

    /**
     * Placeholders for a list of IDs in an `IN ()` clause.
     *
     * @since 1.0.0
     *
     * @param int[] $ids IDs.
     *
     * @return string One `%d` per ID, comma separated.
     */
    private static function id_placeholders( array $ids ): string {
        return implode( ',', array_fill( 0, count( $ids ), '%d' ) );
    }

    /**
     * The redirect type a log entry is saved with.
     *
     * @since 1.0.0
     *
     * @param int $redirect_type Requested type.
     *
     * @return int The type when it is 301 or 302, otherwise 301.
     */
    private static function redirect_type( int $redirect_type ): int {
        return in_array( $redirect_type, self::REDIRECT_TYPES, true ) ? $redirect_type : 301;
    }

    /**
     * Clear the cached reads of the log and the cached redirect map.
     *
     * @since 1.0.0
     *
     * @return void
     */
    private static function changed(): void {
        QueryCache::invalidate( QueryCache::LOGS_404 );
        Monitor404::clear_redirect_cache();
    }
}
