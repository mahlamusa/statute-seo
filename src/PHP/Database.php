<?php
namespace StatuteSeo;

/**
 * Handles custom database table creation and management.
 */
class Database {

    /**
     * Current database schema version.
     */
    const SCHEMA_VERSION = '1.0';

    /**
     * Create custom tables and run migrations.
     */
    public static function install(): void {
        $current_version = get_option( 'statute_seo_db_version', '0' );

        if ( version_compare( $current_version, self::SCHEMA_VERSION, '<' ) ) {
            self::create_404_logs_table();
            update_option( 'statute_seo_db_version', self::SCHEMA_VERSION );
        }
    }

    /**
     * Create or upgrade the 404 logs table.
     *
     * Runs through dbDelta() so additive schema changes (new columns or
     * indexes) are applied idempotently on activation. Required for the
     * (status, created_at) composite index added in schema version 1.1 to
     * support EmailReportJob::count_404s_since() at scale.
     *
     * @since 1.0.0
     * @since 1.0.0 Switched from raw CREATE TABLE to dbDelta() for idempotent upgrades.
     *
     * @return void
     */
    private static function create_404_logs_table(): void {
        global $wpdb;

        $table_name      = $wpdb->prefix . 'statute_seo_404_logs';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table_name (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            uri varchar(255) NOT NULL,
            hits int(10) unsigned NOT NULL DEFAULT 1,
            status varchar(20) NOT NULL DEFAULT 'active',
            redirect_to varchar(255) DEFAULT NULL,
            redirect_type int(3) unsigned DEFAULT NULL,
            referer varchar(255) DEFAULT NULL,
            user_agent varchar(255) DEFAULT NULL,
            created_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY  (id),
            KEY uri (uri),
            KEY status (status),
            KEY status_created (status, created_at)
        ) $charset_collate;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );
    }

    /**
     * Get the 404 logs table name.
     *
     * @return string
     */
    public static function get_404_logs_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'statute_seo_404_logs';
    }

    /**
     * Check whether a given table exists in the WordPress database.
     *
     * @since 1.0.0
     *
     * @param string $name Fully-qualified table name (with the `$wpdb->prefix`).
     *
     * @return bool
     */
    public static function table_exists( string $name ): bool {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-shot existence check.
        return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $name ) ) === $name;
    }

    /**
     * Check whether a URI already has a row in the 404 logs table.
     *
     * Used by migrators to skip rows that would collide with an existing entry.
     *
     * @since 1.0.0
     *
     * @param string $uri URI to look up.
     *
     * @return bool
     */
    public static function logs_404_uri_exists( string $uri ): bool {
        global $wpdb;
        $table = self::get_404_logs_table();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table from internal helper.
        return (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE uri = %s", $uri ) ) > 0;
    }

    /**
     * Count active 404 entries created after a given unix timestamp.
     *
     * Powered by the (status, created_at) composite index. Returns 0 when
     * the table is missing (404 monitor never installed) so the caller does
     * not need its own existence guard.
     *
     * @since 1.0.0
     *
     * @param int $since_ts Unix timestamp; rows with created_at > this are counted. Pass 0 to count everything.
     *
     * @return int
     */
    public static function count_404s_since( int $since_ts ): int {
        global $wpdb;
        $table = self::get_404_logs_table();
        if ( ! self::table_exists( $table ) ) {
            return 0;
        }
        $since_sql = $since_ts > 0 ? gmdate( 'Y-m-d H:i:s', $since_ts ) : '1970-01-01 00:00:00';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table from internal helper; $since_sql is prepared.
        return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE status = 'active' AND created_at > %s", $since_sql ) );
    }
}
