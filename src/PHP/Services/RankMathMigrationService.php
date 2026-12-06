<?php
/**
 * RankMathMigrationService — import data from Rank Math into Statute SEO.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

use StatuteSeo\Database;
use StatuteSeo\RoleManager\CapabilityManager;
use StatuteSeo\RoleManager\RoleManagerHelper;
use StatuteSeo\Settings;
use StatuteSeo\TrackedPostTypes;
use StatuteSeo\Utils\QueryCache;
use RankMath\Helper;

defined( 'ABSPATH' ) || exit;

/**
 * Multi-phase migration from Rank Math: settings first, then content meta,
 * redirects and 404 logs.
 *
 * Rank Math structure:
 * - Options: rank-math-options-titles, rank-math-options-general, rank-math-options-sitemap,
 *   rank-math-options-instant-indexing.
 * - Post/term/user meta: rank_math_title, rank_math_description, rank_math_focus_keyword (no leading underscore).
 * - Tables: rank_math_redirections, rank_math_404_logs.
 *
 * Like every importer, it only fills Statute SEO settings and meta that are
 * still empty and never changes which modules are enabled.
 *
 * @since 1.0.0
 */
class RankMathMigrationService {

    /**
     * Option holding a copy of the Rank Math settings read by the last import.
     *
     * @since 1.0.0
     *
     * @var string
     */
    const IMPORTED_OPTIONS_KEY = 'statute_seo_imported_rank_math_options';

    /**
     * Statute SEO settings groups whose field keys match Rank Math option keys.
     *
     * Statute SEO named these fields after Rank Math's options, so a field is
     * filled from the Rank Math option of the same name.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    private static array $same_key_groups = array(
        'titles'  => 'rank-math-options-titles',
        'general' => 'rank-math-options-general',
        'sitemap' => 'rank-math-options-sitemap',
    );

    /**
     * Fields that share a key with Rank Math but not its meaning or format.
     *
     * Rank Math stores `breadcrumbs_home` as an on/off toggle, while Statute
     * SEO stores a URL under that key, so it is not imported. `robots_global` is not imported either:
     * Rank Math usually holds `index` there, and Statute SEO adds the global
     * value to every page, next to a page's own `noindex`. The other keys hold
     * values in a different format and are mapped one by one in
     * {@see migrate_settings()}.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private static array $different_meaning_keys = array( 'breadcrumbs_home', 'knowledgegraph_type', 'twitter_card_type', 'robots_global', 'advanced_robots_global', 'homepage_advanced_robots' );

    /**
     * Rank Math post meta saved as a toggle, imported as a boolean.
     *
     * Rank Math saves these as `on` / `off` (or `1` / empty), so only an `on`
     * or truthy value is imported; `off` leaves the Statute SEO value unset.
     *
     * @since 1.0.0
     *
     * @var string[]
     */
    private static array $flag_meta_keys = array( 'rank_math_pillar_content', 'rank_math_twitter_use_facebook', 'rank_math_exclude_sitemap', 'rank_math_lock_modified_date' );

    /**
     * Rank Math knowledge graph type => Statute SEO knowledge graph type.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    private static array $knowledge_graph_types = array(
        'company' => 'Organization',
        'person'  => 'Person',
    );

    /**
     * What this importer brings across, as keys understood by MigrationService.
     *
     * @since 1.0.0
     *
     * @return array<int, string>
     */
    public static function imports(): array {
        return array( 'titles', 'descriptions', 'focus_keywords', 'canonical', 'social', 'robots', 'breadcrumb_titles', 'primary_terms', 'cornerstone', 'schema', 'redirects', '404_logs', 'settings', 'role_capabilities' );
    }

    /**
     * Phase 1: Migrate Rank Math settings into empty Statute SEO settings.
     *
     * Reads options without loading Rank Math. Fields whose key matches the
     * Rank Math option key are filled directly, the rest are mapped one by one.
     * Everything goes through {@see SettingsMigrator}, so settings that already
     * have a value and the enabled-modules list are left alone.
     *
     * @since 1.0.0
     *
     * @return int Number of settings written.
     */
    public static function migrate_settings(): int {
        $options = array();
        foreach ( array( 'rank-math-options-titles', 'rank-math-options-general', 'rank-math-options-sitemap', 'rank-math-options-instant-indexing' ) as $name ) {
            $value            = get_option( $name, array() );
            $options[ $name ] = is_array( $value ) ? $value : array();
        }
        $titles           = $options['rank-math-options-titles'];
        $general          = $options['rank-math-options-general'];
        $instant_indexing = $options['rank-math-options-instant-indexing'];

        update_option(
            self::IMPORTED_OPTIONS_KEY,
            array(
                'titles'           => $titles,
                'general'          => $general,
                'sitemap'          => $options['rank-math-options-sitemap'],
                'instant_indexing' => $instant_indexing,
            ),
            false
        );

        $schema  = Settings::get_schema();
        $entries = array();
        foreach ( self::$same_key_groups as $group => $option_name ) {
            foreach ( $schema[ $group ]['fields'] ?? array() as $key => $field ) {
                if ( array_key_exists( $key, $options[ $option_name ] ) && ! in_array( $key, self::$different_meaning_keys, true ) ) {
                    $entries[] = self::same_key_entry( $group, $key, $field, $options[ $option_name ][ $key ] );
                }
            }
        }

        $card_type = $titles['twitter_card_type'] ?? '';
        $entries[] = SettingsMigrator::entry( 'titles', 'knowledgegraph_type', self::$knowledge_graph_types[ $titles['knowledgegraph_type'] ?? '' ] ?? null );
        $entries[] = SettingsMigrator::entry( 'titles', 'twitter_card_type', 'summary_card' === $card_type ? 'summary' : $card_type );
        $entries[] = SettingsMigrator::entry( 'titles', 'advanced_robots_global', self::advanced_robots_list( $titles['advanced_robots_global'] ?? null ) );
        $entries[] = SettingsMigrator::entry( 'titles', 'homepage_advanced_robots', self::advanced_robots_list( $titles['homepage_advanced_robots'] ?? null ) );

        $entries[] = SettingsMigrator::entry( 'titles', 'post_title_template', $titles['pt_post_title'] ?? '', true );
        $entries[] = SettingsMigrator::entry( 'titles', 'post_description_template', $titles['pt_post_description'] ?? '', true );
        $entries[] = SettingsMigrator::entry( 'titles', 'page_title_template', $titles['pt_page_title'] ?? '', true );
        $entries[] = SettingsMigrator::entry( 'titles', 'page_description_template', $titles['pt_page_description'] ?? '', true );

        $entries[] = SettingsMigrator::entry( 'social', 'default_og_image', $titles['open_graph_image'] ?? '' );
        $entries[] = SettingsMigrator::entry( 'social', 'homepage_og_title', $titles['homepage_facebook_title'] ?? '', true );
        $entries[] = SettingsMigrator::entry( 'social', 'homepage_og_description', $titles['homepage_facebook_description'] ?? '', true );
        $entries[] = SettingsMigrator::entry( 'social', 'facebook_url', $titles['social_url_facebook'] ?? '' );
        $entries[] = SettingsMigrator::entry( 'social', 'twitter_username', SettingsMigrator::strip_twitter_handle( $titles['twitter_author_names'] ?? '' ) );

        $entries[] = SettingsMigrator::entry( 'instant_indexing', 'api_key', $instant_indexing['indexnow_api_key'] ?? '' );
        $entries[] = SettingsMigrator::entry( 'instant_indexing', 'auto_submit_post_types', $instant_indexing['bing_post_types'] ?? null );

        $entries[] = SettingsMigrator::entry( 'optimization', 'post_types', self::extract_post_types_from_rank_math( $titles, $general ) );

        return SettingsMigrator::apply( 'rankmath', $entries );
    }

    /**
     * Build a settings entry from a Rank Math option with the same key.
     *
     * Rank Math stores toggles as `on` / `off`, so boolean fields are converted;
     * text fields that hold title or description templates are flagged for
     * template variable conversion.
     *
     * @since 1.0.0
     *
     * @param string $group Statute SEO settings group.
     * @param string $key   Field key, shared by both plugins.
     * @param array  $field Statute SEO schema entry for the field.
     * @param mixed  $value Rank Math option value.
     *
     * @return array{target_group: string, target_key: string, value: mixed, is_template: bool}
     */
    private static function same_key_entry( string $group, string $key, array $field, $value ): array {
        switch ( $field['type'] ?? 'string' ) {
            case 'boolean':
                if ( 'on' === $value || 'off' === $value ) {
                    $value = 'on' === $value;
                } elseif ( ! is_bool( $value ) ) {
                    $value = null;
                }
                break;
            case 'integer':
                $value = is_numeric( $value ) ? (int) $value : null;
                break;
            case 'array':
            case 'multiselect':
                $value = is_array( $value ) ? array_values( $value ) : null;
                break;
            default:
                $value = is_scalar( $value ) ? (string) $value : null;
        }

        $is_template = (bool) preg_match( '/_(title|description)$/', $key );

        return SettingsMigrator::entry( $group, $key, $value, $is_template );
    }

    /**
     * Extract list of post types Rank Math was configured for (pt_* keys in titles/general).
     *
     * @since 1.0.0
     *
     * @param array $titles  rank-math-options-titles.
     * @param array $general rank-math-options-general.
     *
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
        return ! empty( $post_types ) ? $post_types : TrackedPostTypes::defaults();
    }

    /**
     * Map Rank Math role capabilities to Statute SEO capabilities (optional phase).
     *
     * Only runs if Rank Math Helper is available (plugin active). A role that
     * already has Statute SEO capabilities keeps them; only roles with none
     * receive the mapped Rank Math capabilities.
     *
     * @since 1.0.0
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
            $existing             = isset( $current[ $role_slug ] ) ? $current[ $role_slug ] : array();
            $merged[ $role_slug ] = empty( $existing ) && isset( $mapped[ $role_slug ] ) ? $mapped[ $role_slug ] : $existing;
        }
        RoleManagerHelper::set_capabilities( $merged );
        return true;
    }

    /**
     * Rank Math post meta key => Statute SEO post meta key.
     *
     * @since 1.0.0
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
     * @since 1.0.0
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
        $ids          = $wpdb->get_col( $wpdb->prepare( $query, $rm_keys ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off import read of another plugin's data; runs once per migration, so caching would only hold stale data.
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

        $wrote = false;
        foreach ( self::$post_meta_map as $rm_key => $our_key ) {
            $value = self::to_statute_value( $rm_key, get_post_meta( $post_id, $rm_key, true ) );
            $wrote = ImportedMetaWriter::fill( 'post', $post_id, $our_key, $value ) || $wrote;
        }

        $wrote = self::migrate_per_type_schemas( $post_id ) || $wrote;
        $wrote = self::migrate_primary_terms( $post_id ) || $wrote;

        return $wrote;
    }

    /**
     * Convert a Rank Math meta value to the shape Statute SEO stores.
     *
     * Focus keywords become an array of at most five keywords; robots values
     * stored as comma-separated strings become arrays; advanced robots become
     * `name:value` directives; on/off toggles become true, or are skipped when off.
     *
     * @since 1.0.0
     *
     * @param string $rm_key Rank Math meta key.
     * @param mixed  $value  Rank Math meta value.
     *
     * @return mixed Value to store under the matching Statute SEO key.
     */
    private static function to_statute_value( string $rm_key, $value ) {
        if ( SettingsMigrator::is_blank( $value ) ) {
            return $value;
        }
        if ( 'rank_math_focus_keyword' === $rm_key ) {
            $arr = is_array( $value ) ? $value : array_map( 'trim', explode( ',', (string) $value ) );
            return array_slice( array_filter( $arr ), 0, 5 );
        }
        if ( in_array( $rm_key, self::$flag_meta_keys, true ) ) {
            return 'on' === $value || '1' === (string) $value ? true : '';
        }
        if ( 'rank_math_advanced_robots' === $rm_key && is_array( $value ) ) {
            return self::advanced_robots_list( $value );
        }
        if ( in_array( $rm_key, array( 'rank_math_robots', 'rank_math_advanced_robots' ), true ) && ! is_array( $value ) ) {
            return is_string( $value ) ? array_values( array_filter( array_map( 'trim', explode( ',', $value ) ) ) ) : array();
        }
        return $value;
    }

    /**
     * Turn Rank Math advanced robots into Statute SEO directives.
     *
     * Rank Math stores advanced robots as `name => value` pairs (for example
     * `max-snippet => -1`), while Statute SEO stores `name:value` strings.
     * Pairs with an empty value are dropped, as Rank Math does.
     *
     * @since 1.0.0
     *
     * @param mixed $value Rank Math advanced robots value.
     *
     * @return array<int, string>|null Directives, or null when the value is not an array.
     */
    private static function advanced_robots_list( $value ): ?array {
        if ( ! is_array( $value ) ) {
            return null;
        }
        $directives = array();
        foreach ( $value as $name => $setting ) {
            if ( is_string( $name ) && is_scalar( $setting ) && '' !== (string) $setting ) {
                $directives[] = $name . ':' . $setting;
            } elseif ( is_int( $name ) && is_string( $setting ) && '' !== $setting ) {
                $directives[] = $setting;
            }
        }
        return $directives;
    }

    /**
     * Aggregate `rank_math_schema_{Type}` meta into a single `_statute_seo_schema_data`
     * JSON array. Sets `_statute_seo_schema_type` to the first type encountered.
     * Both are only written when still empty.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return bool True when any meta was written.
     */
    private static function migrate_per_type_schemas( int $post_id ): bool {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off import read of another plugin's data; runs once per migration, so caching would only hold stale data.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key LIKE %s",
                $post_id,
                'rank_math_schema\\_%'
            ),
            ARRAY_A
        );
        if ( empty( $rows ) ) {
            return false;
        }
        $collected = array();
        foreach ( $rows as $row ) {
            $value = maybe_unserialize( $row['meta_value'] );
            if ( is_array( $value ) && ! empty( $value ) ) {
                $collected[] = $value;
            }
        }
        if ( empty( $collected ) ) {
            return false;
        }
        $wrote = ImportedMetaWriter::fill( 'post', $post_id, '_statute_seo_schema_data', wp_json_encode( $collected ) );
        $type  = isset( $collected[0]['@type'] ) ? (string) $collected[0]['@type'] : '';
        return ImportedMetaWriter::fill( 'post', $post_id, '_statute_seo_schema_type', $type ) || $wrote;
    }

    /**
     * Copy every `rank_math_primary_{taxonomy}` value to an empty `_statute_seo_primary_term_{taxonomy}`.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return bool True when any meta was written.
     */
    private static function migrate_primary_terms( int $post_id ): bool {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off import read of another plugin's data; runs once per migration, so caching would only hold stale data.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key LIKE %s",
                $post_id,
                'rank_math_primary\\_%'
            ),
            ARRAY_A
        );
        if ( empty( $rows ) ) {
            return false;
        }
        $wrote = false;
        foreach ( $rows as $row ) {
            $taxonomy = substr( $row['meta_key'], strlen( 'rank_math_primary_' ) );
            $term_id  = (int) $row['meta_value'];
            if ( '' === $taxonomy || $term_id <= 0 ) {
                continue;
            }
            $wrote = ImportedMetaWriter::fill( 'post', $post_id, '_statute_seo_primary_term_' . $taxonomy, $term_id ) || $wrote;
        }
        return $wrote;
    }

    /**
     * Phase 2 (terms): Migrate term meta from Rank Math to Statute SEO.
     *
     * @since 1.0.0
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
        $rows         = $wpdb->get_results( $wpdb->prepare( $query, $rm_keys ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off import read of another plugin's data; runs once per migration, so caching would only hold stale data.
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
            $by_term[ $tid ][ $row['meta_key'] ] = maybe_unserialize( $row['meta_value'] );
        }
        $total    = count( $by_term );
        $migrated = 0;
        foreach ( $by_term as $term_id => $meta ) {
            $did = false;
            foreach ( $rm_keys as $i => $rm_key ) {
                if ( ! array_key_exists( $rm_key, $meta ) ) {
                    continue;
                }
                $value = self::to_statute_value( $rm_key, $meta[ $rm_key ] );
                $did   = ImportedMetaWriter::fill( 'term', $term_id, $our_keys[ $i ], $value ) || $did;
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
     * Phase 3: Import active Rank Math redirects into Statute SEO Redirections.
     *
     * Each exact-match source of an active `wp_rank_math_redirections` row
     * becomes one redirect with the same target and redirect type. Sources
     * that use another comparison (contains, starts with, ends with, regex)
     * are skipped because Statute SEO matches redirect sources exactly. A
     * source that already has a Statute SEO redirect is left as it is.
     *
     * @since 1.0.0
     *
     * @param ImportedRedirectWriter $writer Saves the redirects to the Redirections table.
     *
     * @return array{ migrated: int, total: int }
     */
    public static function migrate_redirections( ImportedRedirectWriter $writer ): array {
        global $wpdb;

        $table = $wpdb->prefix . 'rank_math_redirections';
        if ( ! Database::table_exists( $table ) ) {
            return array(
                'migrated' => 0,
                'total'    => 0,
            );
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Rank Math table.
        $rows  = $wpdb->get_results( $wpdb->prepare( "SELECT sources, url_to, header_code FROM %i WHERE status = 'active'", $table ), ARRAY_A );
        $rules = array();
        foreach ( (array) $rows as $row ) {
            $sources = maybe_unserialize( $row['sources'] );
            foreach ( is_array( $sources ) ? $sources : array() as $source ) {
                if ( ! is_array( $source ) || 'exact' !== ( $source['comparison'] ?? '' ) || empty( $source['pattern'] ) ) {
                    continue;
                }
                $rules[] = array(
                    'source' => (string) $source['pattern'],
                    'target' => (string) $row['url_to'],
                    'code'   => (int) $row['header_code'],
                );
            }
        }

        return $writer->import( $rules );
    }

    /**
     * Phase 3: Import Rank Math 404 logs into the Statute SEO 404 Monitor table.
     *
     * Each `wp_rank_math_404_logs` row becomes an active 404 log entry with the
     * original hit count, first and last seen at the time of the import, in
     * the site time like the logger. URIs already in the Statute SEO table
     * are skipped.
     *
     * @since 1.0.0
     *
     * @return array{ migrated: int, total: int }
     */
    public static function migrate_404_logs(): array {
        global $wpdb;
        $target   = Database::get_404_logs_table();
        $total    = 0;
        $migrated = 0;

        $rm_404s = $wpdb->prefix . 'rank_math_404_logs';
        if ( Database::table_exists( $rm_404s ) ) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- Rank Math table.
            $rows = $wpdb->get_results( $wpdb->prepare( 'SELECT uri, times_accessed, referer, user_agent FROM %i', $rm_404s ), ARRAY_A );
            if ( is_array( $rows ) ) {
                $now = current_time( 'mysql' );
                foreach ( $rows as $row ) {
                    ++$total;
                    $uri = (string) $row['uri'];
                    if ( '' === $uri || Database::logs_404_uri_exists( $uri ) ) {
                        continue;
                    }
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- One-off import write into the plugin's 404 logs table; the cached reads of the table are invalidated below.
                    $wpdb->insert(
                        $target,
                        array(
                            'uri'        => $uri,
                            'status'     => 'active',
                            'hits'       => (int) $row['times_accessed'],
                            'referer'    => isset( $row['referer'] ) ? (string) $row['referer'] : null,
                            'user_agent' => isset( $row['user_agent'] ) ? (string) $row['user_agent'] : null,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ),
                        array( '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
                    );
                    ++$migrated;
                }
            }
        }

        if ( $migrated > 0 ) {
            QueryCache::invalidate( QueryCache::LOGS_404 );
        }

        return array(
            'migrated' => $migrated,
            'total'    => $total,
        );
    }

    /**
     * Phase 2 (users): Migrate user meta from Rank Math to Statute SEO (author archives).
     *
     * @since 1.0.0
     *
     * @return array{ migrated: int, total: int }
     */
    public static function migrate_user_meta(): array {
        global $wpdb;

        $rm_keys      = array( 'rank_math_title', 'rank_math_description', 'rank_math_robots' );
        $our_keys     = array( '_statute_seo_title', '_statute_seo_meta_description', '_statute_seo_robots' );
        $placeholders = implode( ',', array_fill( 0, count( $rm_keys ), '%s' ) );
        $query        = "SELECT user_id, meta_key, meta_value FROM {$wpdb->usermeta} WHERE meta_key IN ($placeholders)";
        $rows         = $wpdb->get_results( $wpdb->prepare( $query, $rm_keys ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off import read of another plugin's data; runs once per migration, so caching would only hold stale data.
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
            $by_user[ $uid ][ $row['meta_key'] ] = maybe_unserialize( $row['meta_value'] );
        }
        $total    = count( $by_user );
        $migrated = 0;
        foreach ( $by_user as $user_id => $meta ) {
            $did = false;
            foreach ( $rm_keys as $i => $rm_key ) {
                if ( ! array_key_exists( $rm_key, $meta ) ) {
                    continue;
                }
                $value = self::to_statute_value( $rm_key, $meta[ $rm_key ] );
                $did   = ImportedMetaWriter::fill( 'user', $user_id, $our_keys[ $i ], $value ) || $did;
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
