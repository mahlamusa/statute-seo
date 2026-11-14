<?php
namespace StatuteSeo\Services;

use StatuteSeo\Database;
use StatuteSeo\Frontend\Monitor404;
use StatuteSeo\RoleManager\CapabilityManager;
use StatuteSeo\RoleManager\RoleManagerHelper;
use StatuteSeo\Settings;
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

    const IMPORTED_OPTIONS_KEY = 'statute_seo_imported_rank_math_options';

    /**
     * Phase 1: Migrate all Rank Math settings into Statute SEO (and backup).
     *
     * Reads options without loading Rank Math. Writes into nested statute_seo_settings groups.
     * Only the enabled module list is replaced, so the modules a user switched
     * off stay remembered.
     *
     * @since 1.0.0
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

        $current                       = Settings::get_all();
        $current['titles']             = $titles;
        $current['general']            = $general;
        $current['sitemap']            = $sitemap;
        $current['instant_indexing']   = $instant_indexing;
        $current['modules']['enabled'] = array_values( $modules );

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
     * Map Rank Math role capabilities to Statute SEO capabilities (optional phase).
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
            'rank_math_titles'          => 'statute_seo_settings',
            'rank_math_general'         => 'statute_seo_settings',
            'rank_math_sitemap'         => 'statute_seo_settings',
            'rank_math_404_monitor'     => 'statute_seo_status_tools',
            'rank_math_link_builder'    => 'statute_seo_status_tools',
            'rank_math_redirections'    => 'statute_seo_status_tools',
            'rank_math_role_manager'    => 'statute_seo_role_manager',
            'rank_math_analytics'       => 'statute_seo_dashboard',
            'rank_math_site_analysis'   => 'statute_seo_dashboard',
            'rank_math_admin_bar'       => 'statute_seo_dashboard',
            'rank_math_onpage_analysis' => 'statute_seo_optimizer',
            'rank_math_onpage_general'  => 'statute_seo_optimizer',
            'rank_math_onpage_advanced' => 'statute_seo_optimizer',
            'rank_math_onpage_snippet'  => 'statute_seo_optimizer',
            'rank_math_onpage_social'   => 'statute_seo_optimizer',
            'rank_math_content_ai'      => 'statute_seo_optimizer',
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
     * Rank Math post meta key => Statute SEO post meta key.
     *
     * @var array<string, string>
     */
    private static $post_meta_map = array(
        'rank_math_title'                => '_statute_seo_title',
        'rank_math_description'          => '_statute_seo_meta_description',
        'rank_math_focus_keyword'        => '_statute_seo_focus_keywords',
        'rank_math_canonical_url'        => '_statute_seo_canonical_url',
        'rank_math_robots'               => '_statute_seo_robots',
        'rank_math_advanced_robots'      => '_statute_seo_advanced_robots',
        'rank_math_facebook_title'       => '_statute_seo_facebook_title',
        'rank_math_facebook_description' => '_statute_seo_facebook_description',
        'rank_math_facebook_image'       => '_statute_seo_facebook_image',
        'rank_math_facebook_image_id'    => '_statute_seo_facebook_image_id',
        'rank_math_twitter_title'        => '_statute_seo_twitter_title',
        'rank_math_twitter_description'  => '_statute_seo_twitter_description',
        'rank_math_twitter_image'        => '_statute_seo_twitter_image',
        'rank_math_twitter_image_id'     => '_statute_seo_twitter_image_id',
        'rank_math_twitter_use_facebook' => '_statute_seo_twitter_use_facebook',
        'rank_math_breadcrumb_title'     => '_statute_seo_breadcrumb_title',
        'rank_math_exclude_sitemap'      => '_statute_seo_exclude_sitemap',
        'rank_math_lock_modified_date'   => '_statute_seo_lock_modified_date',
        'rank_math_pillar_content'       => '_statute_seo_pillar_content',
    );

    /**
     * Phase 2: Migrate SEO meta for posts. Uses rank_math_* meta keys (no leading underscore).
     *
     * @return array{ migrated: int, total: int }
     */
    public static function migrate_content_meta(): array {
        global $wpdb;

        // Posts with any of the singular mapped keys, plus posts that only
        // have dynamic `rank_math_schema_*` or `rank_math_primary_*` meta.
        $rm_keys      = array_keys( self::$post_meta_map );
        $placeholders = implode( ',', array_fill( 0, count( $rm_keys ), '%s' ) );
        $query        = "SELECT DISTINCT post_id FROM {$wpdb->postmeta}
            WHERE meta_key IN ($placeholders)
               OR meta_key LIKE 'rank_math_schema_%'
               OR meta_key LIKE 'rank_math_primary_%'
            ORDER BY post_id ASC";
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
     * Migrate one post's Rank Math meta to Statute SEO meta.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return bool Whether any meta was written.
     */
    private static function migrate_single_post( int $post_id ): bool {
        update_post_meta( $post_id, '_statute_seo_migrated_from', 'rankmath' );
        $title = get_post_meta( $post_id, 'rank_math_title', true );
        $desc  = get_post_meta( $post_id, 'rank_math_description', true );
        update_post_meta( $post_id, '_statute_seo_original_title', wp_slash( is_string( $title ) ? $title : '' ) );
        update_post_meta( $post_id, '_statute_seo_original_description', wp_slash( is_string( $desc ) ? $desc : '' ) );

        foreach ( self::$post_meta_map as $rm_key => $our_key ) {
            $value = get_post_meta( $post_id, $rm_key, true );
            if ( '' === $value || null === $value ) {
                continue;
            }
            if ( 'rank_math_focus_keyword' === $rm_key ) {
                $arr = is_array( $value ) ? $value : array_map( 'trim', explode( ',', (string) $value ) );
                update_post_meta( $post_id, $our_key, wp_slash( array_slice( array_filter( $arr ), 0, 5 ) ) );
                continue;
            }
            // Rank Math saves the pillar toggle as on or off, and off must not become pillar content.
            if ( 'rank_math_pillar_content' === $rm_key ) {
                if ( 'on' === $value ) {
                    update_post_meta( $post_id, $our_key, true );
                }
                continue;
            }
            if ( in_array( $rm_key, array( 'rank_math_robots', 'rank_math_advanced_robots' ), true ) && ! is_array( $value ) ) {
                $value = is_string( $value ) ? array_filter( array_map( 'trim', explode( ',', $value ) ) ) : array();
            }
            update_post_meta( $post_id, $our_key, wp_slash( $value ) );
        }

        self::migrate_per_type_schemas( $post_id );
        self::migrate_primary_terms( $post_id );

        return true;
    }

    /**
     * Aggregate `rank_math_schema_{Type}` meta into a single `_statute_seo_schema_data`
     * JSON array. Sets `_statute_seo_schema_type` to the first type encountered if not
     * already populated by `rank_math_rich_snippet` from the main mapping loop.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return void
     */
    private static function migrate_per_type_schemas( int $post_id ): void {
        global $wpdb;
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key LIKE %s",
                $post_id,
                'rank_math_schema\\_%'
            ),
            ARRAY_A
        );
        if ( empty( $rows ) ) {
            return;
        }
        $collected = array();
        foreach ( $rows as $row ) {
            $value = maybe_unserialize( $row['meta_value'] );
            if ( is_array( $value ) && ! empty( $value ) ) {
                $collected[] = $value;
            }
        }
        if ( empty( $collected ) ) {
            return;
        }
        update_post_meta( $post_id, '_statute_seo_schema_data', wp_slash( wp_json_encode( $collected ) ) );
        if ( '' === (string) get_post_meta( $post_id, '_statute_seo_schema_type', true ) ) {
            $first = $collected[0];
            if ( isset( $first['@type'] ) ) {
                update_post_meta( $post_id, '_statute_seo_schema_type', (string) $first['@type'] );
            }
        }
    }

    /**
     * Copy every `rank_math_primary_{taxonomy}` value to `_statute_seo_primary_term_{taxonomy}`.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return void
     */
    private static function migrate_primary_terms( int $post_id ): void {
        global $wpdb;
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key LIKE %s",
                $post_id,
                'rank_math_primary\\_%'
            ),
            ARRAY_A
        );
        if ( empty( $rows ) ) {
            return;
        }
        foreach ( $rows as $row ) {
            $taxonomy = substr( $row['meta_key'], strlen( 'rank_math_primary_' ) );
            if ( '' === $taxonomy ) {
                continue;
            }
            $term_id = (int) $row['meta_value'];
            if ( $term_id > 0 ) {
                update_post_meta( $post_id, '_statute_seo_primary_term_' . $taxonomy, $term_id );
            }
        }
    }

    /**
     * Phase 2 (terms): Migrate term meta from Rank Math to Statute SEO.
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
            '_statute_seo_title',
            '_statute_seo_meta_description',
            '_statute_seo_focus_keywords',
            '_statute_seo_canonical_url',
            '_statute_seo_robots',
            '_statute_seo_advanced_robots',
            '_statute_seo_facebook_title',
            '_statute_seo_facebook_description',
            '_statute_seo_facebook_image',
            '_statute_seo_twitter_title',
            '_statute_seo_twitter_description',
            '_statute_seo_twitter_image',
            '_statute_seo_breadcrumb_title',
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
                if ( '' === $value || null === $value ) {
                    continue;
                }
                $our_key = $our_keys[ $i ];
                if ( 'rank_math_focus_keyword' === $rm_key ) {
                    $arr = is_array( $value ) ? $value : array_map( 'trim', explode( ',', (string) $value ) );
                    update_term_meta( $term_id, $our_key, wp_slash( array_slice( array_filter( $arr ), 0, 5 ) ) );
                } else {
                    update_term_meta( $term_id, $our_key, wp_slash( $value ) );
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
     * Phase 3: Import Rank Math redirections + 404 logs into the Statute SEO 404 table.
     *
     * Both Rank Math sources are mapped into `wp_statute_seo_404_logs`:
     * - `wp_rank_math_redirections` → rows with `status='redirected'` and `redirect_to`.
     * - `wp_rank_math_404_logs`     → rows with `status='active'` and the original hit count.
     *
     * Existing URIs in the Statute SEO table are not overwritten.
     *
     * @since 1.0.0
     *
     * @return array{ migrated: int, total: int }
     */
    public static function migrate_redirections_and_404s(): array {
        global $wpdb;
        $target   = Database::get_404_logs_table();
        $total    = 0;
        $migrated = 0;

        $rm_redirects = $wpdb->prefix . 'rank_math_redirections';
        if ( Database::table_exists( $rm_redirects ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table comes from $wpdb prefix.
            $rows = $wpdb->get_results( "SELECT sources, url_to, header_code FROM {$rm_redirects} WHERE status = 'active'", ARRAY_A );
            if ( is_array( $rows ) ) {
                foreach ( $rows as $row ) {
                    ++$total;
                    $sources = maybe_unserialize( $row['sources'] );
                    if ( ! is_array( $sources ) || empty( $sources ) ) {
                        continue;
                    }
                    $first = $sources[0];
                    $uri   = is_array( $first ) ? ( $first['pattern'] ?? '' ) : (string) $first;
                    if ( '' === $uri || empty( $row['url_to'] ) ) {
                        continue;
                    }
                    if ( Database::logs_404_uri_exists( $uri ) ) {
                        continue;
                    }
                    $wpdb->insert(
                        $target,
                        array(
                            'uri'           => $uri,
                            'status'        => 'redirected',
                            'redirect_to'   => (string) $row['url_to'],
                            'redirect_type' => (int) $row['header_code'],
                            'hits'          => 0,
                        ),
                        array( '%s', '%s', '%s', '%d', '%d' )
                    );
                    ++$migrated;
                }
            }
        }

        $redirects_migrated = $migrated;

        $rm_404s = $wpdb->prefix . 'rank_math_404_logs';
        if ( Database::table_exists( $rm_404s ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table comes from $wpdb prefix.
            $rows = $wpdb->get_results( "SELECT uri, times_accessed, referer, user_agent FROM {$rm_404s}", ARRAY_A );
            if ( is_array( $rows ) ) {
                foreach ( $rows as $row ) {
                    ++$total;
                    $uri = (string) $row['uri'];
                    if ( '' === $uri || Database::logs_404_uri_exists( $uri ) ) {
                        continue;
                    }
                    $wpdb->insert(
                        $target,
                        array(
                            'uri'        => $uri,
                            'status'     => 'active',
                            'hits'       => (int) $row['times_accessed'],
                            'referer'    => isset( $row['referer'] ) ? (string) $row['referer'] : null,
                            'user_agent' => isset( $row['user_agent'] ) ? (string) $row['user_agent'] : null,
                        ),
                        array( '%s', '%s', '%d', '%s', '%s' )
                    );
                    ++$migrated;
                }
            }
        }

        if ( $redirects_migrated > 0 ) {
            Monitor404::clear_redirect_cache();
        }

        return array(
            'migrated' => $migrated,
            'total'    => $total,
        );
    }

    /**
     * Phase 2 (users): Migrate user meta from Rank Math to Statute SEO (author archives).
     *
     * @return array{ migrated: int, total: int }
     */
    public static function migrate_user_meta(): array {
        global $wpdb;

        $rm_keys      = array( 'rank_math_title', 'rank_math_description', 'rank_math_robots' );
        $our_keys     = array( '_statute_seo_title', '_statute_seo_meta_description', '_statute_seo_robots' );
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
                if ( '' === $value || null === $value ) {
                    continue;
                }
                update_user_meta( $user_id, $our_keys[ $i ], wp_slash( $value ) );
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
