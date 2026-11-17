<?php
/**
 * MigrationService — detect competitor SEO plugins and route migrations.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

/**
 * Façade in front of the per-plugin migration services.
 *
 * This class is responsible for two things:
 *
 *   1. Detecting which competitor SEO plugins are installed (and how many of their
 *      meta-bearing posts are present) so the admin UI can list them.
 *   2. Dispatching synchronous migrations for plugins that don't need a phased run.
 *      `MigratePluginDataJob` is the canonical entry point for the asynchronous,
 *      multi-phase flow; this façade is kept for the legacy sync path used by tests
 *      and certain CLI scripts.
 *
 * @since 1.0.0
 */
class MigrationService {

    /**
     * Catalog of supported competitor SEO plugins.
     *
     * The post meta keys here are used purely to count posts for the detection UI;
     * the canonical meta lists live in each per-plugin migration service, named
     * by `service`.
     *
     * @since 1.0.0
     *
     * @var array<string, array{file: string, name: string, key: string, service: string, meta_keys: string[]}>
     */
    private static array $catalog = array(
        'yoast'    => array(
            'file'      => 'wordpress-seo/wp-seo.php',
            'name'      => 'Yoast SEO',
            'key'       => 'yoast',
            'service'   => YoastMigrationService::class,
            'meta_keys' => array( '_yoast_wpseo_title', '_yoast_wpseo_metadesc', '_yoast_wpseo_focuskw' ),
        ),
        'rankmath' => array(
            'file'      => 'seo-by-rank-math/rank-math.php',
            'name'      => 'Rank Math',
            'key'       => 'rankmath',
            'service'   => RankMathMigrationService::class,
            'meta_keys' => array( 'rank_math_title', 'rank_math_description', 'rank_math_focus_keyword' ),
        ),
        'aio'      => array(
            'file'      => 'all-in-one-seo-pack/all_in_one_seo_pack.php',
            'name'      => 'All in One SEO',
            'key'       => 'aio',
            'service'   => AioseoMigrationService::class,
            'meta_keys' => array( '_aioseo_title', '_aioseo_description' ),
        ),
        'surerank' => array(
            'file'      => 'surerank/surerank.php',
            'name'      => 'SureRank',
            'key'       => 'surerank',
            'service'   => SureRankMigrationService::class,
            'meta_keys' => array( 'surerank_settings_general', 'surerank_settings_social' ),
        ),
        'seopress' => array(
            'file'      => 'wp-seopress/seopress.php',
            'name'      => 'SEOPress',
            'key'       => 'seopress',
            'service'   => SEOPressMigrationService::class,
            'meta_keys' => array( '_seopress_titles_title', '_seopress_titles_desc' ),
        ),
    );

    /**
     * Transient key used to cache the detection result between requests.
     *
     * @since 1.0.0
     */
    private const DETECTION_TRANSIENT = 'statute_seo_migration_detection';

    /**
     * Detect installed SEO plugins that can be migrated.
     *
     * Returns one entry per installed plugin (active or not) so the UI can offer
     * "Migrate" even when the source has been deactivated. The `post_count` field
     * carries the number of distinct posts that have at least one of the source
     * plugin's meta keys — used by the onboarding step to show "150 posts detected".
     *
     * For AIOSEO, the count additionally inspects the `wp_aioseo_posts` table so
     * AIOSEO Lite installs (which write to the table, not postmeta) still report
     * accurate numbers.
     *
     * The detection result is cached in a transient (5 minute TTL) because the
     * post-count COUNT(DISTINCT) on `wp_postmeta` is non-trivial on large sites
     * and the Status & Tools page re-loads on every navigation. Pass `$force = true`
     * to bypass the cache (used by the UI's explicit "Rescan" button).
     *
     * Each entry also lists what that plugin's importer brings across
     * (`imports`, translated labels), read from the importer itself so the UI
     * never promises data an importer does not handle. The labels are added
     * after the cache so they follow the current language.
     *
     * @since 1.0.0
     *
     * @param bool $force When true, bypasses the transient and recomputes the result.
     *
     * @return array<int, array{name: string, key: string, file: string, active: bool, post_count: int, imports: string[]}>
     */
    public static function detect_installed_plugins( bool $force = false ): array {
        $cached = $force ? false : get_transient( self::DETECTION_TRANSIENT );
        if ( is_array( $cached ) ) {
            return self::with_imports( $cached );
        }

        if ( ! function_exists( 'get_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $all       = get_plugins();
        $installed = array();
        foreach ( self::$catalog as $info ) {
            if ( ! isset( $all[ $info['file'] ] ) ) {
                continue;
            }
            $installed[] = array(
                'name'       => $info['name'],
                'key'        => $info['key'],
                'file'       => $info['file'],
                'active'     => is_plugin_active( $info['file'] ),
                'post_count' => self::count_posts_for( $info['key'] ),
            );
        }

        set_transient( self::DETECTION_TRANSIENT, $installed, 5 * MINUTE_IN_SECONDS );
        return self::with_imports( $installed );
    }

    /**
     * Add the list of imported data to each detected plugin.
     *
     * Each entry gets the translated labels to show, and the raw data keys so
     * the screen can say which extra records, such as redirects and the 404
     * log, the importer brings across.
     *
     * @since 1.0.0
     *
     * @param array<int, array<string, mixed>> $installed Detected plugins, each with a `key`.
     *
     * @return array<int, array<string, mixed>> The same entries with an `imports` list of labels and an `import_keys` list of data keys.
     */
    private static function with_imports( array $installed ): array {
        foreach ( $installed as $index => $plugin ) {
            $key                                = (string) ( $plugin['key'] ?? '' );
            $installed[ $index ]['imports']     = self::import_labels( $key );
            $installed[ $index ]['import_keys'] = self::import_keys( $key );
        }
        return $installed;
    }

    /**
     * Data keys one plugin's importer brings across, as its imports() lists them.
     *
     * @since 1.0.0
     *
     * @param string $plugin_key Plugin key in {@see $catalog}.
     *
     * @return string[] Data keys such as `titles`, `redirects` or `404_logs`; empty for an unknown key.
     */
    public static function import_keys( string $plugin_key ): array {
        if ( ! isset( self::$catalog[ $plugin_key ] ) ) {
            return array();
        }

        return array_values( self::$catalog[ $plugin_key ]['service']::imports() );
    }

    /**
     * Labels for what one plugin's importer brings across, in a fixed order.
     *
     * @since 1.0.0
     *
     * @param string $plugin_key Plugin key in {@see $catalog}.
     *
     * @return string[] Translated labels; empty for an unknown key.
     */
    public static function import_labels( string $plugin_key ): array {
        if ( ! isset( self::$catalog[ $plugin_key ] ) ) {
            return array();
        }
        $labels = array(
            'titles'            => __( 'SEO titles', 'statute-seo' ),
            'descriptions'      => __( 'Meta descriptions', 'statute-seo' ),
            'focus_keywords'    => __( 'Focus keywords', 'statute-seo' ),
            'canonical'         => __( 'Canonical URLs', 'statute-seo' ),
            'social'            => __( 'Social titles, descriptions and images', 'statute-seo' ),
            'robots'            => __( 'Robots directives', 'statute-seo' ),
            'breadcrumb_titles' => __( 'Breadcrumb titles', 'statute-seo' ),
            'primary_terms'     => __( 'Primary categories', 'statute-seo' ),
            'cornerstone'       => __( 'Cornerstone content', 'statute-seo' ),
            'schema'            => __( 'Schema markup', 'statute-seo' ),
            'redirects'         => __( 'Redirects', 'statute-seo' ),
            '404_logs'          => __( '404 logs', 'statute-seo' ),
            'robots_txt'        => __( 'robots.txt rules', 'statute-seo' ),
            'settings'          => __( 'Plugin settings', 'statute-seo' ),
            'role_capabilities' => __( 'Role capabilities', 'statute-seo' ),
        );

        return array_values( array_intersect_key( $labels, array_flip( self::import_keys( $plugin_key ) ) ) );
    }

    /**
     * Synchronous migration entry point.
     *
     * Provided for tests and for any caller that wants a blocking migration without
     * going through Action Scheduler. Most callers should dispatch
     * {@see \StatuteSeo\Jobs\MigratePluginDataJob} instead.
     *
     * History recording is the responsibility of the dispatching job, not this
     * method — calling this directly will not write to `statute_seo_migration_history`.
     *
     * @since 1.0.0
     *
     * @param string $plugin_key Source plugin key.
     *
     * @return int Number of posts migrated. 0 when the key is unknown.
     */
    public static function migrate_from( string $plugin_key ): int {
        switch ( $plugin_key ) {
            case 'yoast':
                $result = YoastMigrationService::migrate_content_meta();
                return (int) ( $result['migrated'] ?? 0 );
            case 'aio':
                $result = AioseoMigrationService::migrate_content_meta();
                return (int) ( $result['migrated'] ?? 0 );
            case 'seopress':
                $result = SEOPressMigrationService::migrate_content_meta();
                return (int) ( $result['migrated'] ?? 0 );
            case 'rankmath':
            case 'surerank':
                // Phased services — only the job orchestrator can run these correctly.
                return 0;
            default:
                return 0;
        }
    }

    /**
     * Count distinct posts that carry at least one meta key from a plugin's signature set.
     *
     * @since 1.0.0
     *
     * @param string $plugin_key Plugin key in {@see $catalog}.
     *
     * @return int Number of distinct posts with at least one matching meta key.
     */
    private static function count_posts_for( string $plugin_key ): int {
        global $wpdb;

        if ( ! isset( self::$catalog[ $plugin_key ] ) ) {
            return 0;
        }
        $meta_keys = self::$catalog[ $plugin_key ]['meta_keys'];
        if ( empty( $meta_keys ) ) {
            return 0;
        }
        $placeholders = implode( ',', array_fill( 0, count( $meta_keys ), '%s' ) );
        $sql          = "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key IN ($placeholders)"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- $placeholders built locally from %s tokens; $meta_keys are the only replacements.
        $count        = (int) $wpdb->get_var( $wpdb->prepare( $sql, $meta_keys ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Import detection reads another plugin's data once per migration screen check; not worth caching.

        // AIOSEO Lite stores data in its own table and may have no postmeta at all.
        if ( 'aio' === $plugin_key ) {
            $table = $wpdb->prefix . 'aioseo_posts';
            $found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table existence check for import detection; must reflect the live schema.
            if ( is_string( $found ) && $found === $table ) {
                $table_count = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(DISTINCT post_id) FROM %i', $table ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
                if ( $table_count > $count ) {
                    $count = $table_count;
                }
            }
        }

        return $count;
    }
}
