<?php
namespace SeoMaestro\Services;

use SeoMaestro\RoleManager\CapabilityManager;
use SeoMaestro\RoleManager\RoleManagerHelper;
use SeoMaestro\Settings;
use RankMath\Helper;

/**
 * Two-phase migration from Rank Math: settings first, then content meta.
 *
 * Rank Math structure (audit):
 * - Options: rank-math-options-titles, rank-math-options-general, rank-math-options-sitemap, rank_math_modules
 * - Post/term/user meta: rank_math_title, rank_math_description, rank_math_focus_keyword (no leading underscore)
 */
class RankMathMigrationService {

    const BATCH_SIZE = 200;

    const IMPORTED_OPTIONS_KEY = 'seo_maestro_imported_rank_math_options';

    /**
     * Phase 1: Migrate all Rank Math settings into SEO Maestro (and backup).
     *
     * Reads options without loading Rank Math. Writes into nested seo_maestro_settings groups.
     *
     * @return bool True if any settings were migrated.
     */
    public static function migrate_settings(): bool {
        $titles           = get_option( 'rank-math-options-titles', array() );
        $general          = get_option( 'rank-math-options-general', array() );
        $sitemap          = get_option( 'rank-math-options-sitemap', array() );
        $instant_indexing = get_option( 'rank-math-options-instant-indexing', array() );
        $modules          = get_option( 'rank_math_modules', array() );

        if ( ! is_array( $titles ) ) {
            $titles = array();
        }
        if ( ! is_array( $general ) ) {
            $general = array();
        }
        if ( ! is_array( $sitemap ) ) {
            $sitemap = array();
        }
        if ( ! is_array( $instant_indexing ) ) {
            $instant_indexing = array();
        }
        if ( ! is_array( $modules ) ) {
            $modules = array();
        }

        $backup = array(
            'titles'           => $titles,
            'general'          => $general,
            'sitemap'          => $sitemap,
            'instant_indexing' => $instant_indexing,
            'modules'          => $modules,
        );
        update_option( self::IMPORTED_OPTIONS_KEY, $backup );

        $current                     = Settings::get_all();
        $current['titles']           = $titles;
        $current['general']          = $general;
        $current['sitemap']          = $sitemap;
        $current['instant_indexing'] = $instant_indexing;
        $current['modules']          = array( 'enabled' => array_values( $modules ) );

        $post_types = self::extract_post_types_from_rank_math( $titles, $general );
        if ( ! empty( $post_types ) ) {
            $current['optimization']['post_types'] = $post_types;
        }

        update_option( Settings::OPTION_KEY, $current );

        return true;
    }

    /**
     * Extract list of post types Rank Math was configured for (pt_* keys in titles/general).
     *
     * @param array $titles  rank-math-options-titles.
     * @param array $general rank-math-options-general.
     * @return array<string> Post type slugs.
     */
    private static function extract_post_types_from_rank_math( array $titles, array $general ): array {
        $post_types = array();
        $public     = get_post_types( array( 'public' => true ), 'names' );
        foreach ( array( $titles, $general ) as $opts ) {
            foreach ( $opts as $key => $value ) {
                if ( strpos( $key, 'pt_' ) === 0 ) {
                    $pt = substr( $key, 3 );
                    if ( strpos( $pt, '_' ) !== false ) {
                        $pt = strtok( $pt, '_' );
                    }
                    if ( $pt && in_array( $pt, $public, true ) && ! in_array( $pt, $post_types, true ) ) {
                        $post_types[] = $pt;
                    }
                }
            }
        }
        return ! empty( $post_types ) ? $post_types : array( 'post', 'page' );
    }

    /**
     * Map Rank Math role capabilities to SEO Maestro capabilities (optional phase).
     * Only runs if Rank Math Helper is available (plugin active).
     *
     * @return bool True if migration ran.
     */
    public static function migrate_role_capabilities(): bool {
        if ( ! class_exists( 'RankMath\Helper' ) || ! method_exists( 'RankMath\Helper', 'get_roles_capabilities' ) ) {
            return false;
        }
        $rm_data = Helper::get_roles_capabilities();
        if ( ! is_array( $rm_data ) ) {
            return false;
        }
        $cap_map  = array(
            'rank_math_titles'          => 'seo_maestro_settings',
            'rank_math_general'         => 'seo_maestro_settings',
            'rank_math_sitemap'         => 'seo_maestro_settings',
            'rank_math_404_monitor'     => 'seo_maestro_status_tools',
            'rank_math_link_builder'    => 'seo_maestro_status_tools',
            'rank_math_redirections'    => 'seo_maestro_status_tools',
            'rank_math_role_manager'    => 'seo_maestro_role_manager',
            'rank_math_analytics'       => 'seo_maestro_dashboard',
            'rank_math_site_analysis'   => 'seo_maestro_dashboard',
            'rank_math_admin_bar'       => 'seo_maestro_dashboard',
            'rank_math_onpage_analysis' => 'seo_maestro_optimizer',
            'rank_math_onpage_general'  => 'seo_maestro_optimizer',
            'rank_math_onpage_advanced' => 'seo_maestro_optimizer',
            'rank_math_onpage_snippet'  => 'seo_maestro_optimizer',
            'rank_math_onpage_social'   => 'seo_maestro_optimizer',
            'rank_math_content_ai'      => 'seo_maestro_optimizer',
        );
        $our_caps = array_keys( CapabilityManager::get()->get_capabilities( true ) );
        $current  = RoleManagerHelper::get_roles_capabilities();
        $mapped   = array();
        foreach ( $rm_data as $role_slug => $caps ) {
            $mapped[ $role_slug ] = array();
            if ( ! is_array( $caps ) ) {
                continue;
            }
            foreach ( $caps as $rm_cap ) {
                if ( isset( $cap_map[ $rm_cap ] ) ) {
                    $our = $cap_map[ $rm_cap ];
                    if ( in_array( $our, $our_caps, true ) && ! in_array( $our, $mapped[ $role_slug ], true ) ) {
                        $mapped[ $role_slug ][] = $our;
                    }
                }
            }
        }
        $merged = array();
        foreach ( array_keys( RoleManagerHelper::get_roles() ) as $role_slug ) {
            $merged[ $role_slug ] = isset( $mapped[ $role_slug ] ) ? $mapped[ $role_slug ] : ( isset( $current[ $role_slug ] ) ? $current[ $role_slug ] : array() );
        }
        RoleManagerHelper::set_capabilities( $merged );
        return true;
    }

    /**
     * Rank Math post meta key => SEO Maestro post meta key.
     *
     * @var array<string, string>
     */
    private static $post_meta_map = array(
        'rank_math_title'                => '_seo_maestro_title',
        'rank_math_description'          => '_seo_maestro_meta_description',
        'rank_math_focus_keyword'        => '_seo_maestro_focus_keywords',
        'rank_math_canonical_url'        => '_seo_maestro_canonical_url',
        'rank_math_robots'               => '_seo_maestro_robots',
        'rank_math_advanced_robots'      => '_seo_maestro_advanced_robots',
        'rank_math_facebook_title'       => '_seo_maestro_facebook_title',
        'rank_math_facebook_description' => '_seo_maestro_facebook_description',
        'rank_math_facebook_image'       => '_seo_maestro_facebook_image',
        'rank_math_facebook_image_id'    => '_seo_maestro_facebook_image_id',
        'rank_math_twitter_title'        => '_seo_maestro_twitter_title',
        'rank_math_twitter_description'  => '_seo_maestro_twitter_description',
        'rank_math_twitter_image'        => '_seo_maestro_twitter_image',
        'rank_math_twitter_image_id'     => '_seo_maestro_twitter_image_id',
        'rank_math_twitter_use_facebook' => '_seo_maestro_twitter_use_facebook',
        'rank_math_breadcrumb_title'     => '_seo_maestro_breadcrumb_title',
    );

    /**
     * Phase 2: Migrate SEO meta for posts. Uses rank_math_* meta keys (no leading underscore).
     *
     * @return array{ migrated: int, total: int }
     */
    public static function migrate_content_meta(): array {
        global $wpdb;

        $rm_keys      = array_keys( self::$post_meta_map );
        $placeholders = implode( ',', array_fill( 0, count( $rm_keys ), '%s' ) );
        $query        = "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ($placeholders) ORDER BY post_id ASC";
        $ids          = $wpdb->get_col( $wpdb->prepare( $query, $rm_keys ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        $ids          = array_map( 'intval', array_filter( (array) $ids ) );
        $total        = count( $ids );
        $migrated     = 0;
        foreach ( $ids as $post_id ) {
            if ( self::migrate_single_post( $post_id ) ) {
                ++$migrated;
            }
        }
        return array(
            'migrated' => $migrated,
            'total'    => $total,
        );
    }

    /**
     * Migrate one post's Rank Math meta to SEO Maestro meta.
     *
     * @param int $post_id Post ID.
     * @return bool
     */
    private static function migrate_single_post( int $post_id ): bool {
        update_post_meta( $post_id, '_seo_maestro_migrated_from', 'rankmath' );
        $title = get_post_meta( $post_id, 'rank_math_title', true );
        $desc  = get_post_meta( $post_id, 'rank_math_description', true );
        update_post_meta( $post_id, '_seo_maestro_original_title', is_string( $title ) ? $title : '' );
        update_post_meta( $post_id, '_seo_maestro_original_description', is_string( $desc ) ? $desc : '' );

        foreach ( self::$post_meta_map as $rm_key => $our_key ) {
            $value = get_post_meta( $post_id, $rm_key, true );
            if ( $value === '' || $value === null ) {
                continue;
            }
            if ( $rm_key === 'rank_math_focus_keyword' ) {
                $arr = is_array( $value ) ? $value : array_map( 'trim', explode( ',', (string) $value ) );
                update_post_meta( $post_id, $our_key, array_slice( array_filter( $arr ), 0, 5 ) );
                continue;
            }
            if ( in_array( $rm_key, array( 'rank_math_robots', 'rank_math_advanced_robots' ), true ) && ! is_array( $value ) ) {
                $value = is_string( $value ) ? array_filter( array_map( 'trim', explode( ',', $value ) ) ) : array();
            }
            update_post_meta( $post_id, $our_key, $value );
        }
        return true;
    }

    /**
     * Phase 2 (terms): Migrate term meta from Rank Math to SEO Maestro.
     *
     * @return array{ migrated: int, total: int }
     */
    public static function migrate_term_meta(): array {
        global $wpdb;

        $rm_keys      = array(
            'rank_math_title',
            'rank_math_description',
            'rank_math_focus_keyword',
            'rank_math_canonical_url',
            'rank_math_robots',
            'rank_math_advanced_robots',
            'rank_math_facebook_title',
            'rank_math_facebook_description',
            'rank_math_facebook_image',
            'rank_math_twitter_title',
            'rank_math_twitter_description',
            'rank_math_twitter_image',
            'rank_math_breadcrumb_title',
        );
        $our_keys     = array(
            '_seo_maestro_title',
            '_seo_maestro_meta_description',
            '_seo_maestro_focus_keywords',
            '_seo_maestro_canonical_url',
            '_seo_maestro_robots',
            '_seo_maestro_advanced_robots',
            '_seo_maestro_facebook_title',
            '_seo_maestro_facebook_description',
            '_seo_maestro_facebook_image',
            '_seo_maestro_twitter_title',
            '_seo_maestro_twitter_description',
            '_seo_maestro_twitter_image',
            '_seo_maestro_breadcrumb_title',
        );
        $placeholders = implode( ',', array_fill( 0, count( $rm_keys ), '%s' ) );
        $query        = "SELECT term_id, meta_key, meta_value FROM {$wpdb->termmeta} WHERE meta_key IN ($placeholders)";
        $rows         = $wpdb->get_results( $wpdb->prepare( $query, $rm_keys ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        if ( ! is_array( $rows ) ) {
            return array(
                'migrated' => 0,
                'total'    => 0,
            );
        }
        $by_term = array();
        foreach ( $rows as $row ) {
            $tid = (int) $row['term_id'];
            if ( ! isset( $by_term[ $tid ] ) ) {
                $by_term[ $tid ] = array();
            }
            $by_term[ $tid ][ $row['meta_key'] ] = $row['meta_value'];
        }
        $total    = count( $by_term );
        $migrated = 0;
        foreach ( $by_term as $term_id => $meta ) {
            $did = false;
            foreach ( $rm_keys as $i => $rm_key ) {
                if ( ! array_key_exists( $rm_key, $meta ) ) {
                    continue;
                }
                $value = $meta[ $rm_key ];
                if ( $value === '' || $value === null ) {
                    continue;
                }
                $our_key = $our_keys[ $i ];
                if ( $rm_key === 'rank_math_focus_keyword' ) {
                    $arr = is_array( $value ) ? $value : array_map( 'trim', explode( ',', (string) $value ) );
                    update_term_meta( $term_id, $our_key, array_slice( array_filter( $arr ), 0, 5 ) );
                } else {
                    update_term_meta( $term_id, $our_key, $value );
                }
                $did = true;
            }
            if ( $did ) {
                ++$migrated;
            }
        }
        return array(
            'migrated' => $migrated,
            'total'    => $total,
        );
    }

    /**
     * Phase 2 (users): Migrate user meta from Rank Math to SEO Maestro (author archives).
     *
     * @return array{ migrated: int, total: int }
     */
    public static function migrate_user_meta(): array {
        global $wpdb;

        $rm_keys      = array( 'rank_math_title', 'rank_math_description', 'rank_math_robots' );
        $our_keys     = array( '_seo_maestro_title', '_seo_maestro_meta_description', '_seo_maestro_robots' );
        $placeholders = implode( ',', array_fill( 0, count( $rm_keys ), '%s' ) );
        $query        = "SELECT user_id, meta_key, meta_value FROM {$wpdb->usermeta} WHERE meta_key IN ($placeholders)";
        $rows         = $wpdb->get_results( $wpdb->prepare( $query, $rm_keys ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        if ( ! is_array( $rows ) ) {
            return array(
                'migrated' => 0,
                'total'    => 0,
            );
        }
        $by_user = array();
        foreach ( $rows as $row ) {
            $uid = (int) $row['user_id'];
            if ( ! isset( $by_user[ $uid ] ) ) {
                $by_user[ $uid ] = array();
            }
            $by_user[ $uid ][ $row['meta_key'] ] = $row['meta_value'];
        }
        $total    = count( $by_user );
        $migrated = 0;
        foreach ( $by_user as $user_id => $meta ) {
            $did = false;
            foreach ( $rm_keys as $i => $rm_key ) {
                if ( ! array_key_exists( $rm_key, $meta ) ) {
                    continue;
                }
                $value = $meta[ $rm_key ];
                if ( $value === '' || $value === null ) {
                    continue;
                }
                update_user_meta( $user_id, $our_keys[ $i ], $value );
                $did = true;
            }
            if ( $did ) {
                ++$migrated;
            }
        }
        return array(
            'migrated' => $migrated,
            'total'    => $total,
        );
    }
}
