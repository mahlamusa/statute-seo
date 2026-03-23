<?php
namespace SeoMaestro\Services;

/**
 * Detect and migrate data from other SEO plugins (Yoast, Rank Math, All in One SEO).
 */
class MigrationService {

    /**
     * Detect installed SEO plugins that can be migrated.
     *
     * @return array<int, array{name: string, key: string, file: string, active: bool}>
     */
    public static function detect_installed_plugins() {
        if ( ! function_exists( 'get_plugins' ) ) {
            require_once ABSPATH . 'wp-admin/includes/plugin.php';
        }
        $all     = get_plugins();
        $targets = array(
            'wordpress-seo/wp-seo.php'                    => array(
                'name' => 'Yoast SEO',
                'key'  => 'yoast',
                'meta' => array(
                    'title'       => '_yoast_wpseo_title',
                    'description' => '_yoast_wpseo_metadesc',
                    'keywords'    => '_yoast_wpseo_focuskw',
                ),
            ),
            'seo-by-rank-math/rank-math.php'              => array(
                'name' => 'Rank Math',
                'key'  => 'rankmath',
                'meta' => array(
                    'title'       => 'rank_math_title',
                    'description' => 'rank_math_description',
                    'keywords'    => 'rank_math_focus_keyword',
                ),
            ),
            'all-in-one-seo-pack/all_in_one_seo_pack.php' => array(
                'name' => 'All in One SEO',
                'key'  => 'aio',
                'meta' => array(
                    'title'       => '_aio_seo_title',
                    'description' => '_aio_seo_description',
                    'keywords'    => '',
                ),
            ),
        );

        $installed = array();
        foreach ( $targets as $file => $info ) {
            if ( isset( $all[ $file ] ) ) {
                $installed[] = array(
                    'name'   => $info['name'],
                    'key'    => $info['key'],
                    'file'   => $file,
                    'active' => is_plugin_active( $file ),
                );
            }
        }
        return $installed;
    }

    /**
     * Migrate SEO data from another plugin into our meta keys.
     *
     * For rankmath, use RankMathMigrationService (settings first, then content meta) via MigratePluginDataJob.
     *
     * @param string $plugin_key Plugin key (yoast, rankmath, aio).
     * @return int Number of posts migrated.
     */
    public static function migrate_from( $plugin_key ) {
        if ( $plugin_key === 'rankmath' ) {
            return 0;
        }
        $mapping = self::get_meta_mapping( $plugin_key );
        if ( ! $mapping ) {
            return 0;
        }

        global $wpdb;
        $keys = array_values( array_filter( $mapping ) );
        if ( empty( $keys ) ) {
            return 0;
        }

        $in_clause = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
        $query     = "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ($in_clause)";
        $ids       = $wpdb->get_col( $wpdb->prepare( $query, ...$keys ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Dynamic IN.

        $migrated = 0;
        foreach ( (array) $ids as $post_id ) {
            if ( self::migrate_post( (int) $post_id, $plugin_key, $mapping ) ) {
                ++$migrated;
            }
        }

        $history   = get_option( 'seo_maestro_migration_history', array() );
        $history[] = array(
            'plugin_key' => $plugin_key,
            'date'       => current_time( 'mysql' ),
            'count'      => $migrated,
        );
        update_option( 'seo_maestro_migration_history', array_slice( $history, -50 ) );

        return $migrated;
    }

    /**
     * Migrate one post's meta from source plugin to our keys.
     *
     * @param int    $post_id    Post ID.
     * @param string $plugin_key Source plugin key.
     * @param array  $mapping    Meta key mapping.
     * @return bool
     */
    private static function migrate_post( $post_id, $plugin_key, $mapping ) {
        $title = isset( $mapping['title'] ) ? get_post_meta( $post_id, $mapping['title'], true ) : '';
        $desc  = isset( $mapping['description'] ) ? get_post_meta( $post_id, $mapping['description'], true ) : '';
        $kw    = isset( $mapping['keywords'] ) && $mapping['keywords'] ? get_post_meta( $post_id, $mapping['keywords'], true ) : '';

        update_post_meta( $post_id, '_seo_maestro_migrated_from', $plugin_key );
        update_post_meta( $post_id, '_seo_maestro_original_title', $title );
        update_post_meta( $post_id, '_seo_maestro_original_description', $desc );

        if ( $title ) {
            update_post_meta( $post_id, '_seo_maestro_title', $title );
        }
        if ( $desc ) {
            update_post_meta( $post_id, '_seo_maestro_meta_description', $desc );
        }
        if ( $kw ) {
            $arr = is_array( $kw ) ? $kw : array_map( 'trim', explode( ',', $kw ) );
            update_post_meta( $post_id, '_seo_maestro_focus_keywords', array_slice( $arr, 0, 5 ) );
        }

        return true;
    }

    /**
     * Get meta key mapping for a plugin.
     *
     * @param string $plugin_key Plugin key.
     * @return array{title?: string, description?: string, keywords?: string}|null
     */
    private static function get_meta_mapping( $plugin_key ) {
        $map = array(
            'yoast'    => array(
                'title'       => '_yoast_wpseo_title',
                'description' => '_yoast_wpseo_metadesc',
                'keywords'    => '_yoast_wpseo_focuskw',
            ),
            'rankmath' => array(
                'title'       => 'rank_math_title',
                'description' => 'rank_math_description',
                'keywords'    => 'rank_math_focus_keyword',
            ),
            'aio'      => array(
                'title'       => '_aio_seo_title',
                'description' => '_aio_seo_description',
                'keywords'    => '',
            ),
        );
        return $map[ $plugin_key ] ?? null;
    }
}
