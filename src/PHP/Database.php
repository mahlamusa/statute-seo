<?php
namespace SeoMaestro;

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
        $current_version = get_option( 'seo_maestro_db_version', '0' );

        if ( version_compare( $current_version, self::SCHEMA_VERSION, '<' ) ) {
            self::create_404_logs_table();
            update_option( 'seo_maestro_db_version', self::SCHEMA_VERSION );
        }
    }

    /**
     * Create the 404 logs table.
     */
    private static function create_404_logs_table(): void {
        global $wpdb;

        $table_name      = $wpdb->prefix . 'seo_maestro_404_logs';
        $charset_collate = $wpdb->get_charset_collate();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query(
            "CREATE TABLE $table_name (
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
                KEY status (status)
            ) $charset_collate;"
        );
    }

    /**
     * Get the 404 logs table name.
     *
     * @return string
     */
    public static function get_404_logs_table(): string {
        global $wpdb;
        return $wpdb->prefix . 'seo_maestro_404_logs';
    }
}
