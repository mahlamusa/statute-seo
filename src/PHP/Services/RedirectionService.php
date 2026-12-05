<?php
/**
 * Redirection service.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

use StatuteSeo\Database;
use StatuteSeo\Settings;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Handles CRUD, matching, hit-logging, and bulk operations for redirects.
 *
 * Reads/writes the {prefix}statute_seo_redirections and
 * {prefix}statute_seo_redirect_hits tables. The class is stateless; every
 * method works directly via the global $wpdb.
 *
 * @since 1.0.0
 */
class RedirectionService {

    /**
     * Transient key for the cached active-redirect list.
     *
     * @since 1.0.0
     */
    const CACHE_KEY = 'statute_seo_redirections_cache';

    /**
     * Cache TTL in seconds (1 hour).
     *
     * @since 1.0.0
     */
    const CACHE_TTL = HOUR_IN_SECONDS;

    /**
     * Valid HTTP redirect and gone codes.
     *
     * @since 1.0.0
     */
    const VALID_CODES = array( 301, 302, 307, 410, 451 );

    /**
     * Codes that send the visitor to a target URL.
     *
     * @since 1.0.0
     */
    const REDIRECT_CODES = array( 301, 302, 307 );

    /**
     * Whether this build applies the redirect extension filters consumed by
     * Statute SEO Pro: statute_seo_redirect_match (matching) and
     * statute_seo_redirect_pre_process (conditions).
     *
     * Statute SEO Pro feature-detects this constant before wiring its
     * advanced redirection features so it degrades gracefully on older free
     * plugin versions.
     *
     * @since 1.0.0
     */
    const HAS_REDIRECT_EXTENSION_FILTERS = true;

    /**
     * Maximum length of an encoded conditions payload.
     *
     * @since 1.0.0
     */
    const CONDITIONS_MAX_LENGTH = 10000;

    /**
     * Wire request and post lifecycle hooks.
     *
     * The post_updated and before_delete_post hooks are registered by Wave 3A.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_action( 'template_redirect', array( $this, 'process_redirect' ), 1 );
    }

    /**
     * Evaluate the current request URI against stored redirect rules.
     *
     * Runs on every frontend request. Guards against admin context.
     * For 301/302/307 performs wp_safe_redirect() (or wp_redirect() when the
     * target host differs from the site host). For 410/451 sends the status
     * header with no-cache headers.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function process_redirect(): void {
        if ( is_admin() ) {
            return;
        }

        if ( ! (bool) Settings::get( 'redirections', 'enabled', true ) ) {
            return;
        }

        $uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';

        $path = (string) wp_parse_url( $uri, PHP_URL_PATH );
        if ( '' === $path ) {
            return;
        }

        $match = $this->find_match( $path );
        if ( null === $match ) {
            return;
        }

        $code = (int) $match['header_code'];

        $this->increment_hits( (int) $match['id'] );

        if ( (bool) Settings::get( 'redirections', 'log_hits', true ) ) {
            $ip      = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
            $ua      = isset( $_SERVER['HTTP_USER_AGENT'] ) ? sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) : '';
            $referer = isset( $_SERVER['HTTP_REFERER'] ) ? esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ) : '';
            $this->log_hit( (int) $match['id'], $ip, $ua, $referer );
        }

        if ( in_array( $code, self::REDIRECT_CODES, true ) ) {
            $target      = (string) $match['target_url'];
            $target_host = (string) wp_parse_url( $target, PHP_URL_HOST );
            $site_host   = (string) wp_parse_url( home_url(), PHP_URL_HOST );

            if ( '' !== $target_host && $target_host !== $site_host ) {
                // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- External target; wp_safe_redirect blocks external hosts.
                wp_redirect( $target, $code );
            } else {
                wp_safe_redirect( $target, $code );
            }
            exit;
        }

        status_header( $code );
        nocache_headers();
        exit;
    }

    /**
     * Find the first active redirect matching a given URI path.
     *
     * Comparison is case-insensitive on the path portion. Both the stored
     * source_url and the request URI are normalised by stripping and then
     * re-adding a trailing slash so that /foo and /foo/ resolve to the same
     * rule.
     *
     * Exact matches are returned as soon as they pass the
     * statute_seo_redirect_pre_process filter. When no exact rule matched,
     * the statute_seo_redirect_match filter lets extensions (e.g. Statute
     * SEO Pro regex rules) declare a match from the full active redirect
     * list — extensions are responsible for running their candidates
     * through statute_seo_redirect_pre_process so conditional rules are
     * honoured there too.
     *
     * @since 1.0.0
     *
     * @param string $uri Request URI path.
     *
     * @return array|null Redirect row as an associative array, or null when no rule matches.
     */
    public function find_match( string $uri ): ?array {
        $redirects = $this->get_cached_redirects();
        if ( empty( $redirects ) ) {
            return null;
        }

        $without_slash = strtolower( rtrim( $uri, '/' ) );
        $with_slash    = $without_slash . '/';

        $match = null;

        foreach ( $redirects as $row ) {
            $stored = strtolower( rtrim( (string) $row['source_url'], '/' ) );
            if ( $without_slash !== $stored && rtrim( $with_slash, '/' ) !== $stored ) {
                continue;
            }

            $candidate = $this->apply_pre_process_filter( (array) $row, $uri );

            if ( null !== $candidate ) {
                $match = $candidate;
                break;
            }
        }

        /**
         * Filters the redirect row matched for a request URI.
         *
         * Fired after exact matching with the exact-match result (or null).
         * Extensions such as Statute SEO Pro receive the request URI path and
         * the full active redirect list and may return a redirect row array
         * to declare a match (e.g. by testing is_regex source patterns).
         * Return null (or any non-array) to keep the "no match" verdict.
         *
         * @since 1.0.0
         *
         * @param array|null $match     Matched redirect row, or null when nothing matched exactly.
         * @param string     $uri       Request URI path.
         * @param array      $redirects Active redirect rows.
         */
        $match = apply_filters( 'statute_seo_redirect_match', $match, $uri, $redirects );

        return is_array( $match ) && array() !== $match ? $match : null;
    }

    /**
     * Run a candidate redirect row through the pre-process filter.
     *
     * @since 1.0.0
     *
     * @param array  $row Candidate redirect row.
     * @param string $uri Request URI path.
     *
     * @return array|null The filtered row, or null when the candidate was vetoed.
     */
    private function apply_pre_process_filter( array $row, string $uri ): ?array {
        /**
         * Filters a candidate redirect row before it is processed.
         *
         * Return the row (possibly modified) to allow it, or a falsy value to
         * veto the candidate so matching continues with the next rule.
         * Statute SEO Pro uses this to enforce conditional redirects (device
         * type, referrer domain, logged-in status).
         *
         * @since 1.0.0
         *
         * @param array  $row Candidate redirect row.
         * @param string $uri Request URI path.
         */
        $row = apply_filters( 'statute_seo_redirect_pre_process', $row, $uri );

        return is_array( $row ) && array() !== $row ? $row : null;
    }

    /**
     * Return the active redirect list, reading from a transient when caching is on.
     *
     * Runs on every front-end request, so the transient is read before the
     * table existence check: a warm cache costs no database query. When the
     * extension columns are missing (the schema upgrade has not succeeded
     * yet), the base columns are read instead and the result is not cached.
     *
     * @since 1.0.0
     *
     * @return array List of active redirect rows as associative arrays.
     */
    public function get_cached_redirects(): array {
        $use_cache = (bool) Settings::get( 'redirections', 'cache_redirects', true );

        if ( $use_cache ) {
            $cached = get_transient( self::CACHE_KEY );
            if ( is_array( $cached ) ) {
                return $cached;
            }
        }

        $table = Database::get_redirections_table();
        if ( ! Database::table_exists( $table ) ) {
            return array();
        }

        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
        $rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, source_url, target_url, header_code, status, position, is_regex, conditions, group_id FROM %i WHERE status = %s ORDER BY position ASC, id ASC', $table, 'active' ), ARRAY_A );

        if ( '' !== $wpdb->last_error ) {
            // The extension columns are missing until the schema upgrade succeeds; keep plain redirects working.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
            return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, source_url, target_url, header_code, status, position FROM %i WHERE status = %s ORDER BY position ASC, id ASC', $table, 'active' ), ARRAY_A );
        }

        if ( $use_cache ) {
            set_transient( self::CACHE_KEY, $rows, self::CACHE_TTL );
        }

        return $rows;
    }

    /**
     * Delete the active-redirect transient cache.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public static function clear_cache(): void {
        delete_transient( self::CACHE_KEY );
    }

    /**
     * Create a new redirect rule.
     *
     * Required fields: source_url, header_code. target_url is required unless
     * header_code is 410 or 451. source_url must start with '/'. source_hash
     * is computed from source_url and must be unique: a source URL another
     * rule has is refused before the insert, and the unique key on
     * source_hash refuses one a concurrent request added in between.
     *
     * Optional extension fields consumed by Statute SEO Pro: is_regex (bool),
     * conditions (JSON object string or array, stored verbatim after
     * validation; empty means none), group_id (int, 0/null for none).
     *
     * @since 1.0.0
     *
     * @param array $data Redirect data (source_url, target_url, header_code, status, position).
     *
     * @return int|WP_Error Inserted row ID on success, WP_Error on failure.
     */
    public function create( array $data ): int|WP_Error {
        $validation = $this->validate_data( $data, false );
        if ( is_wp_error( $validation ) ) {
            return $validation;
        }

        $source_url  = (string) $data['source_url'];
        $source_hash = sha1( $source_url );
        $target_url  = isset( $data['target_url'] ) ? esc_url_raw( (string) $data['target_url'] ) : '';
        $header_code = (int) $data['header_code'];
        $status      = isset( $data['status'] ) ? sanitize_text_field( (string) $data['status'] ) : 'active';
        $position    = isset( $data['position'] ) ? (int) $data['position'] : 0;
        $is_regex    = isset( $data['is_regex'] ) && wp_validate_boolean( $data['is_regex'] ) ? 1 : 0;
        $conditions  = isset( $data['conditions'] ) ? $this->sanitize_conditions( $data['conditions'] ) : null;
        $group_id    = isset( $data['group_id'] ) && (int) $data['group_id'] > 0 ? (int) $data['group_id'] : null;

        global $wpdb;

        $table = Database::get_redirections_table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; must read the current rows.
        if ( null !== $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE source_hash = %s LIMIT 1', $table, $source_hash ) ) ) {
            return self::duplicate_source_error();
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $wpdb->insert is the higher-level safe wrapper.
        $inserted = $wpdb->insert(
            $table,
            array(
                'source_url'  => $source_url,
                'source_hash' => $source_hash,
                'target_url'  => $target_url,
                'header_code' => $header_code,
                'status'      => $status,
                'position'    => $position,
                'is_regex'    => $is_regex,
                'conditions'  => $conditions,
                'group_id'    => $group_id,
            ),
            array( '%s', '%s', '%s', '%d', '%s', '%d', '%d', '%s', '%d' )
        );

        if ( false === $inserted ) {
            if ( $wpdb->last_error && false !== strpos( $wpdb->last_error, 'Duplicate' ) ) {
                return self::duplicate_source_error();
            }
            return new WP_Error( 'db_error', __( 'Could not insert redirect.', 'statute-seo' ) );
        }

        self::clear_cache();

        return (int) $wpdb->insert_id;
    }

    /**
     * Update an existing redirect rule.
     *
     * Only validates fields actually present in $data. If source_url changes,
     * source_hash is recomputed; a source URL another rule has is refused
     * before the write, and the unique key on source_hash refuses one a
     * concurrent request added in between. updated_at is set from the
     * database clock. A conditions or group_id key sent as null clears the
     * stored value.
     *
     * @since 1.0.0
     *
     * @param int   $id   Row ID.
     * @param array $data Fields to update.
     *
     * @return bool|WP_Error True on success, WP_Error on validation or DB failure.
     */
    public function update( int $id, array $data ): bool|WP_Error {
        if ( $id <= 0 ) {
            return new WP_Error( 'invalid_id', __( 'Invalid redirect ID.', 'statute-seo' ), array( 'status' => 400 ) );
        }

        $validation = $this->validate_data( $data, true );
        if ( is_wp_error( $validation ) ) {
            return $validation;
        }

        $validation = $this->validate_update_target( $id, $data );
        if ( is_wp_error( $validation ) ) {
            return $validation;
        }

        $update = array();
        $format = array();

        if ( isset( $data['source_url'] ) ) {
            $update['source_url']  = (string) $data['source_url'];
            $update['source_hash'] = sha1( $update['source_url'] );
            $format[]              = '%s';
            $format[]              = '%s';
        }

        if ( isset( $data['target_url'] ) ) {
            $update['target_url'] = esc_url_raw( (string) $data['target_url'] );
            $format[]             = '%s';
        }

        if ( isset( $data['header_code'] ) ) {
            $update['header_code'] = (int) $data['header_code'];
            $format[]              = '%d';
        }

        if ( isset( $data['status'] ) ) {
            $update['status'] = sanitize_text_field( (string) $data['status'] );
            $format[]         = '%s';
        }

        if ( isset( $data['position'] ) ) {
            $update['position'] = (int) $data['position'];
            $format[]           = '%d';
        }

        if ( isset( $data['is_regex'] ) ) {
            $update['is_regex'] = wp_validate_boolean( $data['is_regex'] ) ? 1 : 0;
            $format[]           = '%d';
        }

        if ( array_key_exists( 'conditions', $data ) ) {
            $update['conditions'] = $this->sanitize_conditions( $data['conditions'] );
            $format[]             = '%s';
        }

        if ( array_key_exists( 'group_id', $data ) ) {
            $group_id           = (int) $data['group_id'];
            $update['group_id'] = $group_id > 0 ? $group_id : null;
            $format[]           = '%d';
        }

        if ( empty( $update ) ) {
            return true;
        }

        global $wpdb;

        $table = Database::get_redirections_table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table; must read the current rows.
        if ( isset( $update['source_hash'] ) && null !== $wpdb->get_var( $wpdb->prepare( 'SELECT 1 FROM %i WHERE source_hash = %s AND id <> %d LIMIT 1', $table, $update['source_hash'], $id ) ) ) {
            return self::duplicate_source_error();
        }

        // created_at, last_accessed and the hit log are stamped by the database, so updated_at uses its clock too.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Reads the database clock, no table involved.
        $update['updated_at'] = (string) $wpdb->get_var( 'SELECT NOW()' );
        $format[]             = '%s';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $wpdb->update is the higher-level safe wrapper.
        $result = $wpdb->update( $table, $update, array( 'id' => $id ), $format, array( '%d' ) );

        if ( false === $result ) {
            if ( $wpdb->last_error && false !== strpos( $wpdb->last_error, 'Duplicate' ) ) {
                return self::duplicate_source_error();
            }
            return new WP_Error( 'db_error', __( 'Could not update redirect.', 'statute-seo' ) );
        }

        self::clear_cache();

        return true;
    }

    /**
     * Hard-delete a redirect rule and its hit log entries.
     *
     * @since 1.0.0
     *
     * @param int $id Row ID to delete.
     *
     * @return bool True on success, false on failure.
     */
    public function delete( int $id ): bool {
        if ( $id <= 0 ) {
            return false;
        }

        global $wpdb;

        $hits_table = Database::get_redirect_hits_table();
        if ( Database::table_exists( $hits_table ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $wpdb->delete is the higher-level safe wrapper.
            $wpdb->delete( $hits_table, array( 'redirect_id' => $id ), array( '%d' ) );
        }

        $table = Database::get_redirections_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $wpdb->delete is the higher-level safe wrapper.
        $result = (bool) $wpdb->delete( $table, array( 'id' => $id ), array( '%d' ) );

        if ( $result ) {
            self::clear_cache();
        }

        return $result;
    }

    /**
     * Retrieve a single redirect row by ID.
     *
     * @since 1.0.0
     *
     * @param int $id Row ID.
     *
     * @return array|null Row as an associative array, or null when not found.
     */
    public function get( int $id ): ?array {
        if ( $id <= 0 ) {
            return null;
        }

        global $wpdb;

        $table = Database::get_redirections_table();
        if ( ! Database::table_exists( $table ) ) {
            return null;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $id ), ARRAY_A );

        return is_array( $row ) ? self::normalize_row( $row ) : null;
    }

    /**
     * Cast the numeric columns of a redirect row read from the database.
     *
     * MySQL returns every column as a string; the admin screen compares
     * header_code with numbers, so it must be an integer.
     *
     * @since 1.0.0
     *
     * @param array $row Redirect row.
     *
     * @return array Row with header_code as an integer.
     */
    private static function normalize_row( array $row ): array {
        if ( isset( $row['header_code'] ) ) {
            $row['header_code'] = (int) $row['header_code'];
        }

        return $row;
    }

    /**
     * List redirect rules with optional filtering and pagination.
     *
     * Filters: 'status' (string), 'header_code' (int), 'search' (string LIKE
     * against source_url and target_url).
     *
     * @since 1.0.0
     *
     * @param array $filters  Optional filters (status, header_code, search).
     * @param int   $page     1-based page number.
     * @param int   $per_page Rows per page.
     *
     * @return array{rows: array, total: int, page: int, per_page: int}
     */
    public function list( array $filters = array(), int $page = 1, int $per_page = 20 ): array {
        global $wpdb;

        $table = Database::get_redirections_table();
        if ( ! Database::table_exists( $table ) ) {
            return array(
                'rows'     => array(),
                'total'    => 0,
                'page'     => $page,
                'per_page' => $per_page,
            );
        }

        $where = array();
        $args  = array();

        if ( ! empty( $filters['status'] ) ) {
            $where[] = 'status = %s';
            $args[]  = sanitize_text_field( (string) $filters['status'] );
        }

        if ( ! empty( $filters['header_code'] ) ) {
            $where[] = 'header_code = %d';
            $args[]  = (int) $filters['header_code'];
        }

        if ( ! empty( $filters['search'] ) ) {
            $like    = '%' . $wpdb->esc_like( sanitize_text_field( (string) $filters['search'] ) ) . '%';
            $where[] = '(source_url LIKE %s OR target_url LIKE %s)';
            $args[]  = $like;
            $args[]  = $like;
        }

        $where_sql = empty( $where ) ? '' : 'WHERE ' . implode( ' AND ', $where );

        $page     = max( 1, $page );
        $per_page = max( 1, $per_page );
        $offset   = ( $page - 1 ) * $per_page;

        $count_args = array_merge( array( $table ), $args );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table; WHERE clause is fixed column conditions with every value a placeholder.
        $total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i {$where_sql}", $count_args ) );

        $row_args = array_merge( array( $table ), $args, array( $per_page, $offset ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom table; WHERE clause is fixed column conditions with every value a placeholder.
        $rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i {$where_sql} ORDER BY position ASC, id DESC LIMIT %d OFFSET %d", $row_args ), ARRAY_A );

        return array(
            'rows'     => array_map( array( self::class, 'normalize_row' ), $rows ),
            'total'    => $total,
            'page'     => $page,
            'per_page' => $per_page,
        );
    }

    /**
     * Check whether a redirect with the given source URL already exists.
     *
     * @since 1.0.0
     *
     * @param string $source_url Source URL to check.
     *
     * @return bool True when a matching row exists.
     */
    public function exists( string $source_url ): bool {
        global $wpdb;

        $table = Database::get_redirections_table();
        if ( ! Database::table_exists( $table ) ) {
            return false;
        }

        $hash = sha1( $source_url );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
        $count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE source_hash = %s', $table, $hash ) );

        return $count > 0;
    }

    /**
     * Retrieve several redirect rows by ID in one query.
     *
     * @since 1.0.0
     *
     * @param int[] $ids Row IDs.
     *
     * @return array<int, array> Rows that exist, in ID order; missing IDs are left out.
     */
    public function get_many( array $ids ): array {
        $ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
        if ( empty( $ids ) ) {
            return array();
        }

        global $wpdb;

        $table = Database::get_redirections_table();
        if ( ! Database::table_exists( $table ) ) {
            return array();
        }

        $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Custom table; IN placeholders are generated from integer-cast IDs.
        $rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE id IN ({$placeholders}) ORDER BY id ASC", array_merge( array( $table ), $ids ) ), ARRAY_A );

        return array_map( array( self::class, 'normalize_row' ), $rows );
    }

    /**
     * Retrieve the redirect row with a source URL.
     *
     * @since 1.0.0
     *
     * @param string $source_url Source URL, as stored.
     *
     * @return array|null Row as an associative array, or null when there is none.
     */
    public function get_by_source( string $source_url ): ?array {
        global $wpdb;

        $table = Database::get_redirections_table();
        if ( ! Database::table_exists( $table ) ) {
            return null;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
        $row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE source_hash = %s', $table, sha1( $source_url ) ), ARRAY_A );

        return is_array( $row ) ? self::normalize_row( $row ) : null;
    }

    /**
     * Perform a bulk action on multiple redirect rows.
     *
     * Valid actions: activate (set status=active), deactivate (set
     * status=inactive), delete (hard delete + drop hits).
     *
     * @since 1.0.0
     *
     * @param string $action One of activate|deactivate|delete.
     * @param int[]  $ids    Row IDs to act on.
     *
     * @return int Number of rows affected.
     */
    public function bulk_action( string $action, array $ids ): int {
        if ( ! in_array( $action, array( 'activate', 'deactivate', 'delete' ), true ) ) {
            return 0;
        }

        $ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
        if ( empty( $ids ) ) {
            return 0;
        }

        global $wpdb;

        $table        = Database::get_redirections_table();
        $placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );

        if ( 'delete' === $action ) {
            $hits_table = Database::get_redirect_hits_table();
            if ( Database::table_exists( $hits_table ) ) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; IN placeholders are generated dynamically from integer-cast IDs.
                $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE redirect_id IN ({$placeholders})", array_merge( array( $hits_table ), $ids ) ) );
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table; IN placeholders are generated dynamically from integer-cast IDs.
            $affected = (int) $wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id IN ({$placeholders})", array_merge( array( $table ), $ids ) ) );
        } else {
            $new_status = 'activate' === $action ? 'active' : 'inactive';
            $args       = array_merge( array( $table, $new_status ), $ids );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Custom table; placeholders generated from integer-cast IDs, passed with the table and status in one array.
            $affected = (int) $wpdb->query( $wpdb->prepare( "UPDATE %i SET status = %s WHERE id IN ({$placeholders})", $args ) );
        }

        self::clear_cache();

        return $affected;
    }

    /**
     * Increment the hit counter and update last_accessed for a redirect.
     *
     * Does not clear the cache because the cached row does not carry hit counts.
     *
     * @since 1.0.0
     *
     * @param int $id Redirect row ID.
     *
     * @return void
     */
    public function increment_hits( int $id ): void {
        if ( $id <= 0 ) {
            return;
        }

        global $wpdb;

        $table = Database::get_redirections_table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
        $wpdb->query( $wpdb->prepare( 'UPDATE %i SET hits = hits + 1, last_accessed = NOW() WHERE id = %d', $table, $id ) );
    }

    /**
     * Record a single redirect access in the hits table.
     *
     * Gated by the log_hits setting. IP is stored as a wp_hash() digest.
     * user_agent is truncated to 500 chars; referer to 2048 chars.
     *
     * @since 1.0.0
     *
     * @param int    $id      Redirect row ID.
     * @param string $ip      Visitor IP address (stored hashed).
     * @param string $ua      User agent string.
     * @param string $referer HTTP referer header value.
     *
     * @return void
     */
    public function log_hit( int $id, string $ip, string $ua, string $referer ): void {
        if ( ! (bool) Settings::get( 'redirections', 'log_hits', true ) ) {
            return;
        }

        if ( $id <= 0 ) {
            return;
        }

        $hits_table = Database::get_redirect_hits_table();
        if ( ! Database::table_exists( $hits_table ) ) {
            return;
        }

        $ip_hash    = wp_hash( $ip );
        $user_agent = substr( sanitize_text_field( $ua ), 0, 500 );
        $referer    = substr( esc_url_raw( $referer ), 0, 2048 );

        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- $wpdb->insert is the higher-level safe wrapper.
        $wpdb->insert(
            $hits_table,
            array(
                'redirect_id' => $id,
                'ip_hash'     => $ip_hash,
                'user_agent'  => $user_agent,
                'referer'     => $referer,
            ),
            array( '%d', '%s', '%s', '%s' )
        );
    }

    /**
     * Retrieve paginated hit-log entries for a redirect.
     *
     * @since 1.0.0
     *
     * @param int $redirect_id Redirect row ID.
     * @param int $page        1-based page number.
     * @param int $per_page    Rows per page.
     *
     * @return array{rows: array, total: int, page: int, per_page: int}
     */
    public function get_hits( int $redirect_id, int $page = 1, int $per_page = 20 ): array {
        global $wpdb;

        $hits_table = Database::get_redirect_hits_table();
        $empty      = array(
            'rows'     => array(),
            'total'    => 0,
            'page'     => $page,
            'per_page' => $per_page,
        );

        if ( ! Database::table_exists( $hits_table ) ) {
            return $empty;
        }

        $page     = max( 1, $page );
        $per_page = max( 1, $per_page );
        $offset   = ( $page - 1 ) * $per_page;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
        $total = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE redirect_id = %d', $hits_table, $redirect_id ) );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
        $rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE redirect_id = %d ORDER BY created_at DESC LIMIT %d OFFSET %d', $hits_table, $redirect_id, $per_page, $offset ), ARRAY_A );

        return array(
            'rows'     => $rows,
            'total'    => $total,
            'page'     => $page,
            'per_page' => $per_page,
        );
    }

    /**
     * Delete hit-log entries older than the given number of days.
     *
     * @since 1.0.0
     *
     * @param int $days Entries older than this many days are removed. No-op when <= 0.
     *
     * @return int Number of rows deleted.
     */
    public function prune_hits( int $days ): int {
        if ( $days <= 0 ) {
            return 0;
        }

        global $wpdb;

        $hits_table = Database::get_redirect_hits_table();
        if ( ! Database::table_exists( $hits_table ) ) {
            return 0;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
        return (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE created_at < NOW() - INTERVAL %d DAY', $hits_table, $days ) );
    }

    /**
     * Create a 301 redirect when a published post's slug changes.
     *
     * Fires on the post_updated hook. Skips when auto_redirect_slug_changes is
     * off, when the post is not published, or when the slug did not change.
     *
     * @since 1.0.0
     *
     * @param int      $post_id     Post ID.
     * @param \WP_Post $post_after  Post object after the update.
     * @param \WP_Post $post_before Post object before the update.
     *
     * @return void
     */
    public function on_post_updated( int $post_id, $post_after, $post_before ): void {
        if ( ! (bool) Settings::get( 'redirections', 'auto_redirect_slug_changes', true ) ) {
            return;
        }

        if ( 'publish' !== $post_after->post_status ) {
            return;
        }

        if ( $post_before->post_name === $post_after->post_name ) {
            return;
        }

        $old_url = get_permalink( $post_before );
        $new_url = get_permalink( $post_after );

        if ( empty( $old_url ) || empty( $new_url ) || $old_url === $new_url ) {
            return;
        }

        $old_path = (string) wp_parse_url( $old_url, PHP_URL_PATH );
        if ( '' === $old_path || $this->exists( $old_path ) ) {
            return;
        }

        $this->create(
            array(
                'source_url'  => $old_path,
                'target_url'  => $new_url,
                'header_code' => 301,
                'status'      => 'active',
            )
        );
    }

    /**
     * Create a 301 redirect to the homepage when a post is permanently deleted.
     *
     * Fires on the before_delete_post hook. Skipped when auto_redirect_deleted
     * is off, when the post is a revision, or when the post is an auto-draft.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID about to be deleted.
     *
     * @return void
     */
    public function on_before_delete_post( int $post_id ): void {
        if ( ! (bool) Settings::get( 'redirections', 'auto_redirect_deleted', false ) ) {
            return;
        }

        if ( wp_is_post_revision( $post_id ) ) {
            return;
        }

        $post = get_post( $post_id );
        if ( ! $post || 'auto-draft' === $post->post_status ) {
            return;
        }

        $url  = get_permalink( $post_id );
        $path = '' !== (string) $url ? (string) wp_parse_url( $url, PHP_URL_PATH ) : '';

        if ( '' === $path || $this->exists( $path ) ) {
            return;
        }

        $this->create(
            array(
                'source_url'  => $path,
                'target_url'  => '/',
                'header_code' => 301,
                'status'      => 'active',
            )
        );
    }

    /**
     * Bulk-import redirect rows from an array.
     *
     * Each row must have at minimum source_url and header_code (plus
     * target_url unless header_code is 410 or 451). Duplicates are silently
     * skipped and counted. The is_regex, conditions and group_id extension
     * fields are dropped: this route skips the checks Statute SEO Pro runs
     * when those fields are saved, so imported rows stay plain redirects.
     *
     * @since 1.0.0
     *
     * @param array $rows List of redirect data arrays to import.
     *
     * @return array{created: int, skipped: int, errors: array}
     */
    public function import( array $rows ): array {
        $result = array(
            'created' => 0,
            'skipped' => 0,
            'errors'  => array(),
        );

        foreach ( $rows as $index => $row ) {
            $row = (array) $row;
            unset( $row['is_regex'], $row['conditions'], $row['group_id'] );

            $created = $this->create( $row );

            if ( is_wp_error( $created ) ) {
                if ( 'duplicate_source' === $created->get_error_code() ) {
                    ++$result['skipped'];
                } else {
                    $result['errors'][] = array(
                        'row_index' => $index,
                        'message'   => $created->get_error_message(),
                    );
                }
                continue;
            }

            ++$result['created'];
        }

        return $result;
    }

    /**
     * Export all redirect rows as plain arrays suitable for JSON encoding.
     *
     * Includes: source_url, target_url, header_code, status, position.
     * Excludes: id, hits, timestamps.
     *
     * @since 1.0.0
     *
     * @return array List of redirect data arrays.
     */
    public function export(): array {
        global $wpdb;

        $table = Database::get_redirections_table();
        if ( ! Database::table_exists( $table ) ) {
            return array();
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table.
        $rows = (array) $wpdb->get_results( $wpdb->prepare( 'SELECT source_url, target_url, header_code, status, position FROM %i ORDER BY position ASC, id ASC', $table ), ARRAY_A );

        return array_map(
            static function ( $row ) {
                return array(
                    'source_url'  => (string) $row['source_url'],
                    'target_url'  => null === $row['target_url'] ? '' : (string) $row['target_url'],
                    'header_code' => (int) $row['header_code'],
                    'status'      => (string) $row['status'],
                    'position'    => (int) $row['position'],
                );
            },
            $rows
        );
    }

    /**
     * Sanitize a redirect conditions payload for storage.
     *
     * Accepts a JSON string or an array (encoded with wp_json_encode).
     * Statute SEO Pro only evaluates a non-empty key/value object and blocks
     * the redirect for anything else, so an empty payload means no
     * conditions and a list or a payload longer than CONDITIONS_MAX_LENGTH
     * is invalid. validate_data() rejects invalid payloads before storage.
     *
     * @since 1.0.0
     *
     * @param mixed $conditions Conditions payload (JSON string or array).
     *
     * @return string|false|null JSON-encoded conditions, null for no conditions, false when invalid.
     */
    private function sanitize_conditions( $conditions ): string|false|null {
        if ( null === $conditions || '' === $conditions ) {
            return null;
        }

        if ( is_array( $conditions ) ) {
            $conditions = wp_json_encode( $conditions );
        }

        if ( ! is_string( $conditions ) || strlen( $conditions ) > self::CONDITIONS_MAX_LENGTH ) {
            return false;
        }

        $decoded = json_decode( $conditions, true );
        if ( ! is_array( $decoded ) ) {
            return false;
        }

        if ( array() === $decoded ) {
            return null;
        }

        return array_values( $decoded ) === $decoded ? false : $conditions;
    }

    /**
     * Validate redirect data for create or update operations.
     *
     * @since 1.0.0
     *
     * @param array $data      Data to validate.
     * @param bool  $is_update When true, only validates fields present in $data.
     *
     * @return true|WP_Error True when valid, WP_Error otherwise.
     */
    private function validate_data( array $data, bool $is_update ): bool|WP_Error {
        if ( ! $is_update || isset( $data['source_url'] ) ) {
            if ( empty( $data['source_url'] ) ) {
                return new WP_Error( 'invalid_source', __( 'source_url is required.', 'statute-seo' ), array( 'status' => 400 ) );
            }
            if ( '/' !== substr( (string) $data['source_url'], 0, 1 ) ) {
                return new WP_Error( 'invalid_source', __( 'source_url must start with /.', 'statute-seo' ), array( 'status' => 400 ) );
            }
        }

        if ( ! $is_update || isset( $data['header_code'] ) ) {
            if ( empty( $data['header_code'] ) ) {
                return new WP_Error( 'invalid_code', __( 'header_code is required.', 'statute-seo' ), array( 'status' => 400 ) );
            }
            if ( ! in_array( (int) $data['header_code'], self::VALID_CODES, true ) ) {
                return new WP_Error( 'invalid_code', __( 'header_code must be one of 301, 302, 307, 410, 451.', 'statute-seo' ), array( 'status' => 400 ) );
            }
        }

        if ( isset( $data['conditions'] ) && false === $this->sanitize_conditions( $data['conditions'] ) ) {
            return new WP_Error(
                'invalid_conditions',
                sprintf(
                    /* translators: %d: maximum length of the encoded conditions. */
                    __( 'conditions must be a JSON object of at most %d characters.', 'statute-seo' ),
                    self::CONDITIONS_MAX_LENGTH
                ),
                array( 'status' => 400 )
            );
        }

        if ( ! $is_update && self::code_needs_target( (int) $data['header_code'] ) && ! self::has_target( $data['target_url'] ?? '' ) ) {
            return self::missing_target_error();
        }

        return true;
    }

    /**
     * Reject an update that would leave a redirect code without a target URL.
     *
     * Updates are partial, so the code or target missing from $data is read
     * from the stored row. The row is only read when the update empties the
     * target or sets a redirect code without sending a target.
     *
     * @since 1.0.0
     *
     * @param int   $id   Row ID.
     * @param array $data Fields to update.
     *
     * @return true|WP_Error True when the resulting rule is valid, WP_Error otherwise.
     */
    private function validate_update_target( int $id, array $data ): bool|WP_Error {
        $has_code   = isset( $data['header_code'] );
        $has_target = isset( $data['target_url'] );

        if ( ! $has_code && ! $has_target ) {
            return true;
        }

        if ( $has_code && ! self::code_needs_target( (int) $data['header_code'] ) ) {
            return true;
        }

        if ( $has_target && self::has_target( $data['target_url'] ) ) {
            return true;
        }

        if ( $has_code && $has_target ) {
            return self::missing_target_error();
        }

        $stored = $this->get( $id );
        if ( null === $stored ) {
            // No such row: the update writes nothing, so there is no rule to protect.
            return true;
        }

        $code   = $has_code ? (int) $data['header_code'] : (int) $stored['header_code'];
        $target = $has_target ? $data['target_url'] : ( $stored['target_url'] ?? '' );

        if ( self::code_needs_target( $code ) && ! self::has_target( $target ) ) {
            return self::missing_target_error();
        }

        return true;
    }

    /**
     * Whether a header code redirects somewhere and so needs a target URL.
     *
     * @since 1.0.0
     *
     * @param int $code Header code.
     *
     * @return bool False for 410 and 451, true otherwise.
     */
    private static function code_needs_target( int $code ): bool {
        return ! in_array( $code, array( 410, 451 ), true );
    }

    /**
     * Whether a target URL is still non-empty after sanitizing.
     *
     * A URL with a rejected protocol sanitizes to an empty string, which
     * would store a redirect that goes nowhere.
     *
     * @since 1.0.0
     *
     * @param mixed $target_url Target URL as received.
     *
     * @return bool True when the sanitized target is not empty.
     */
    private static function has_target( $target_url ): bool {
        return '' !== esc_url_raw( (string) $target_url );
    }

    /**
     * Build the error for a redirect code saved without a target URL.
     *
     * @since 1.0.0
     *
     * @return WP_Error The invalid_target error with HTTP status 400.
     */
    private static function missing_target_error(): WP_Error {
        return new WP_Error( 'invalid_target', __( 'target_url is required for this header code.', 'statute-seo' ), array( 'status' => 400 ) );
    }

    /**
     * Build the error for a source URL another rule already has.
     *
     * @since 1.0.0
     *
     * @return WP_Error The duplicate_source error with HTTP status 409.
     */
    private static function duplicate_source_error(): WP_Error {
        return new WP_Error( 'duplicate_source', __( 'A redirect with this source URL already exists.', 'statute-seo' ), array( 'status' => 409 ) );
    }
}
