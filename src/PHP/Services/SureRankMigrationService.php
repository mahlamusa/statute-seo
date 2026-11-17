<?php
/**
 * SureRankMigrationService — import data from SureRank into Statute SEO.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

use StatuteSeo\Meta\RobotsDirectives;

defined( 'ABSPATH' ) || exit;

/**
 * Multi-phase migration from SureRank: settings, post meta, term meta, user meta,
 * robots.txt, redirections.
 *
 * SureRank stores data as:
 * - Option `surerank_settings` — one big associative array of global settings.
 * - Option `surerank_robots_txt_content` — user-edited robots.txt body.
 * - Option `surerank_redirections` — array of redirect rules (SureRank Pro).
 * - Option `surerank_settings_onboarding` — org/contact onboarding payload.
 * - Post / term / user meta keyed under six `surerank_settings_*` groups:
 *     `surerank_settings_general`, `surerank_settings_social`,
 *     `surerank_settings_schemas`, `surerank_settings_post_no_index`,
 *     `surerank_settings_post_no_follow`, `surerank_settings_post_no_archive`.
 *
 * Like every importer, it only fills Statute SEO settings and meta that are
 * still empty and never changes which modules are enabled.
 *
 * @since 1.0.0
 */
class SureRankMigrationService {

    /**
     * What this importer brings across, as keys understood by MigrationService.
     *
     * @since 1.0.0
     *
     * @return array<int, string>
     */
    public static function imports(): array {
        return array( 'titles', 'descriptions', 'focus_keywords', 'canonical', 'social', 'robots', 'schema', 'redirects', 'robots_txt', 'settings' );
    }

    /**
     * Option holding a copy of the SureRank settings read by the last import.
     *
     * @since 1.0.0
     *
     * @var string
     */
    const IMPORTED_OPTIONS_KEY = 'statute_seo_imported_surerank_options';

    /**
     * Phase 1: Migrate global SureRank settings into empty Statute SEO settings.
     *
     * Reads SureRank options without loading the SureRank plugin (everything
     * is plain WP options). Backs up the originals under
     * `statute_seo_imported_surerank_options` and maps the values that have a
     * Statute SEO setting through {@see SettingsMigrator}, so settings that
     * already have a value are left alone.
     *
     * @since 1.0.0
     *
     * @return int Number of settings written.
     */
    public static function migrate_settings(): int {
        $sure      = get_option( 'surerank_settings', array() );
        $robots    = get_option( 'surerank_robots_txt_content', '' );
        $onboard   = get_option( 'surerank_settings_onboarding', array() );
        $redirects = get_option( 'surerank_redirections', array() );

        if ( ! is_array( $sure ) ) {
            $sure = array();
        }
        if ( ! is_array( $onboard ) ) {
            $onboard = array();
        }
        if ( ! is_array( $redirects ) ) {
            $redirects = array();
        }

        update_option(
            self::IMPORTED_OPTIONS_KEY,
            array(
                'settings'     => $sure,
                'robots_txt'   => is_string( $robots ) ? $robots : '',
                'onboarding'   => $onboard,
                'redirections' => $redirects,
            ),
            false
        );

        return SettingsMigrator::apply( 'surerank', self::settings_entries( $sure ) );
    }

    /**
     * Map SureRank global settings to Statute SEO settings entries.
     *
     * SureRank's archive settings say whether the archive is on, while Statute
     * SEO's say whether it is disabled, so those two are inverted.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $sure SureRank `surerank_settings` option.
     *
     * @return array<int, array{target_group: string, target_key: string, value: mixed, is_template: bool}>
     */
    private static function settings_entries( array $sure ): array {
        $entries = array(
            SettingsMigrator::entry( 'titles', 'title_separator', $sure['separator'] ?? '' ),
            SettingsMigrator::entry( 'titles', 'homepage_title', $sure['home_page_title'] ?? '', true ),
            SettingsMigrator::entry( 'titles', 'homepage_description', $sure['home_page_description'] ?? '', true ),
            SettingsMigrator::entry( 'titles', 'twitter_card_type', $sure['twitter_card_type'] ?? '' ),
            SettingsMigrator::entry( 'social', 'homepage_og_title', $sure['home_page_facebook_title'] ?? '', true ),
            SettingsMigrator::entry( 'social', 'homepage_og_description', $sure['home_page_facebook_description'] ?? '', true ),
            SettingsMigrator::entry( 'social', 'facebook_url', $sure['facebook_page_url'] ?? '' ),
            SettingsMigrator::entry( 'social', 'twitter_username', SettingsMigrator::strip_twitter_handle( $sure['twitter_profile_username'] ?? '' ) ),
        );

        if ( isset( $sure['home_page_robots']['general'] ) && is_array( $sure['home_page_robots']['general'] ) ) {
            $entries[] = SettingsMigrator::entry( 'titles', 'homepage_robots', array_values( $sure['home_page_robots']['general'] ) );
        }

        $booleans = array(
            'noindex_paginated_pages'  => array( 'titles', 'noindex_paginated_pages', false ),
            'author_archive'           => array( 'titles', 'disable_author_archives', true ),
            'date_archive'             => array( 'titles', 'disable_date_archives', true ),
            'enable_xml_image_sitemap' => array( 'sitemap', 'include_images', false ),
            'auto_set_image_alt'       => array( 'image_seo', 'add_alt', false ),
            'auto_set_image_title'     => array( 'image_seo', 'add_title', false ),
        );
        foreach ( $booleans as $src => $target ) {
            if ( isset( $sure[ $src ] ) ) {
                $on        = (bool) $sure[ $src ];
                $entries[] = SettingsMigrator::entry( $target[0], $target[1], $target[2] ? ! $on : $on );
            }
        }

        return $entries;
    }

    /**
     * Phase 1b: Copy SureRank's custom robots.txt body into Statute SEO's editor option.
     *
     * Skips when Statute SEO already has custom content saved so we don't
     * stomp on user edits.
     *
     * @since 1.0.0
     *
     * @return bool True if content was copied.
     */
    public static function migrate_robots_txt(): bool {
        $source = get_option( 'surerank_robots_txt_content', '' );
        if ( ! is_string( $source ) || '' === trim( $source ) ) {
            return false;
        }
        $existing = get_option( 'statute_seo_robots_txt_content', '' );
        if ( is_string( $existing ) && '' !== trim( $existing ) ) {
            return false;
        }
        update_option( 'statute_seo_robots_txt_content', $source, false );
        return true;
    }

    /**
     * Phase 2: Migrate per-post SureRank meta into Statute SEO post meta.
     *
     * Iterates every post that has at least one of SureRank's six meta keys.
     * Each key holds an associative array which we destructure into the flat
     * `_statute_seo_*` keys.
     *
     * @since 1.0.0
     *
     * @return array{ migrated: int, total: int }
     */
    public static function migrate_content_meta(): array {
        global $wpdb;
        $keys         = self::source_post_meta_keys();
        $placeholders = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
        $query        = "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ($placeholders) ORDER BY post_id ASC";
        $ids          = $wpdb->get_col( $wpdb->prepare( $query, $keys ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off import read of another plugin's data; runs once per migration, so caching would only hold stale data.
        $ids          = array_map( 'intval', array_filter( (array) $ids ) );

        $total    = count( $ids );
        $migrated = 0;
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
     * Migrate one post's SureRank meta to Statute SEO meta.
     *
     * @since 1.0.0
     *
     * @param int $post_id Post ID.
     *
     * @return bool
     */
    private static function migrate_single_post( int $post_id ): bool {
        $general = get_post_meta( $post_id, 'surerank_settings_general', true );
        $social  = get_post_meta( $post_id, 'surerank_settings_social', true );
        $schemas = get_post_meta( $post_id, 'surerank_settings_schemas', true );

        $title = is_array( $general ) && isset( $general['page_title'] ) ? (string) $general['page_title'] : '';
        $desc  = is_array( $general ) && isset( $general['page_description'] ) ? (string) $general['page_description'] : '';

        update_post_meta( $post_id, '_statute_seo_migrated_from', 'surerank' );
        update_post_meta( $post_id, '_statute_seo_original_title', wp_slash( $title ) );
        update_post_meta( $post_id, '_statute_seo_original_description', wp_slash( $desc ) );

        $wrote = self::migrate_meta_objects( 'post', $post_id, $general, $social, $schemas );

        $optimized_at = get_post_meta( $post_id, 'surerank_post_optimized_at', true );
        if ( $optimized_at ) {
            $ts = is_numeric( $optimized_at ) ? (int) $optimized_at : strtotime( (string) $optimized_at );
            if ( $ts ) {
                $wrote = ImportedMetaWriter::fill( 'post', $post_id, '_statute_seo_last_optimization', gmdate( 'Y-m-d H:i:s', $ts ) ) || $wrote;
            }
        }

        return $wrote;
    }

    /**
     * Phase 2 (terms): Migrate term meta from SureRank to Statute SEO.
     *
     * @since 1.0.0
     *
     * @return array{ migrated: int, total: int }
     */
    public static function migrate_term_meta(): array {
        global $wpdb;
        $keys         = self::source_post_meta_keys();
        $placeholders = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
        $query        = "SELECT DISTINCT term_id FROM {$wpdb->termmeta} WHERE meta_key IN ($placeholders) ORDER BY term_id ASC";
        $ids          = $wpdb->get_col( $wpdb->prepare( $query, $keys ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off import read of another plugin's data; runs once per migration, so caching would only hold stale data.
        $ids          = array_map( 'intval', array_filter( (array) $ids ) );

        $total    = count( $ids );
        $migrated = 0;
        foreach ( $ids as $term_id ) {
            if ( self::migrate_single_term( $term_id ) ) {
                ++$migrated;
            }
        }
        return array(
            'migrated' => $migrated,
            'total'    => $total,
        );
    }

    /**
     * Migrate one term's SureRank meta.
     *
     * @since 1.0.0
     *
     * @param int $term_id Term ID.
     *
     * @return bool
     */
    private static function migrate_single_term( int $term_id ): bool {
        $general = get_term_meta( $term_id, 'surerank_settings_general', true );
        $social  = get_term_meta( $term_id, 'surerank_settings_social', true );
        $schemas = get_term_meta( $term_id, 'surerank_settings_schemas', true );

        return self::migrate_meta_objects( 'term', $term_id, $general, $social, $schemas );
    }

    /**
     * Map a post's or term's SureRank general, social, schema and robots meta.
     *
     * @since 1.0.0
     *
     * @param string $kind      'post' or 'term'.
     * @param int    $object_id Post or term ID.
     * @param mixed  $general   SureRank general payload.
     * @param mixed  $social    SureRank social payload.
     * @param mixed  $schemas   SureRank schemas payload.
     *
     * @return bool True when any meta was written.
     */
    private static function migrate_meta_objects( string $kind, int $object_id, $general, $social, $schemas ): bool {
        $wrote = false;
        if ( is_array( $general ) ) {
            $wrote = self::map_general_object_to_meta( $object_id, $general, $kind ) || $wrote;
        }
        if ( is_array( $social ) ) {
            $wrote = self::map_social_object_to_meta( $object_id, $social, $kind ) || $wrote;
        }
        if ( is_array( $schemas ) && ! empty( $schemas ) ) {
            $wrote = self::map_schemas_object_to_meta( $object_id, $schemas, $kind ) || $wrote;
        }
        return self::map_robots_flags( $object_id, $kind ) || $wrote;
    }

    /**
     * Phase 2 (users): Migrate user meta from SureRank (author schemas only).
     *
     * @since 1.0.0
     *
     * @return array{ migrated: int, total: int }
     */
    public static function migrate_user_meta(): array {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off import read of another plugin's data; runs once per migration, so caching would only hold stale data.
        $rows = $wpdb->get_results(
            $wpdb->prepare( "SELECT user_id, meta_value FROM {$wpdb->usermeta} WHERE meta_key = %s", 'surerank_settings_schemas' ),
            ARRAY_A
        );
        if ( ! is_array( $rows ) ) {
            return array(
                'migrated' => 0,
                'total'    => 0,
            );
        }
        $total    = count( $rows );
        $migrated = 0;
        foreach ( $rows as $row ) {
            $user_id = (int) $row['user_id'];
            $value   = maybe_unserialize( $row['meta_value'] );
            if ( $user_id && is_array( $value ) && ! empty( $value ) && ImportedMetaWriter::fill( 'user', $user_id, '_statute_seo_schema_data', wp_json_encode( array_values( $value ) ) ) ) {
                ++$migrated;
            }
        }
        return array(
            'migrated' => $migrated,
            'total'    => $total,
        );
    }

    /**
     * Phase 3: Import SureRank Pro redirects into Statute SEO Redirections.
     *
     * Each rule keeps its redirect type. A source that already has a Statute
     * SEO redirect is left as it is.
     *
     * @since 1.0.0
     *
     * @param ImportedRedirectWriter $writer Saves the redirects to the Redirections table.
     *
     * @return array{ migrated: int, total: int }
     */
    public static function migrate_redirections( ImportedRedirectWriter $writer ): array {
        $redirects = get_option( 'surerank_redirections', array() );
        $rules     = array();
        foreach ( is_array( $redirects ) ? $redirects : array() as $rule ) {
            if ( ! is_array( $rule ) ) {
                continue;
            }
            $rules[] = array(
                'source' => self::resolve_redirect_source( $rule ),
                'target' => self::resolve_redirect_target( $rule ),
                'code'   => self::resolve_redirect_code( $rule ),
            );
        }

        return $writer->import( $rules );
    }

    /**
     * SureRank source post / term meta keys.
     *
     * @since 1.0.0
     *
     * @return array<int, string>
     */
    private static function source_post_meta_keys(): array {
        return array(
            'surerank_settings_general',
            'surerank_settings_social',
            'surerank_settings_schemas',
            'surerank_settings_post_no_index',
            'surerank_settings_post_no_follow',
            'surerank_settings_post_no_archive',
        );
    }

    /**
     * Map SureRank `general` object into the flat `_statute_seo_*` meta.
     *
     * @since 1.0.0
     *
     * @param int                  $object_id Post or term ID.
     * @param array<string, mixed> $general   SureRank general payload.
     * @param string               $kind      'post' or 'term'.
     *
     * @return bool True when any meta was written.
     */
    private static function map_general_object_to_meta( int $object_id, array $general, string $kind ): bool {
        $title = isset( $general['page_title'] ) && '' !== $general['page_title']
            ? TemplateVariableConverter::convert( (string) $general['page_title'], 'surerank' )
            : '';
        $desc  = isset( $general['page_description'] ) && '' !== $general['page_description']
            ? TemplateVariableConverter::convert( (string) $general['page_description'], 'surerank' )
            : '';
        $map   = array(
            'page_title'       => '_statute_seo_title',
            'page_description' => '_statute_seo_meta_description',
            'canonical_url'    => '_statute_seo_canonical_url',
        );
        $wrote = false;
        foreach ( $map as $src => $dest ) {
            if ( ! isset( $general[ $src ] ) || '' === $general[ $src ] ) {
                continue;
            }
            // Title and description are already converted above; canonical URL has no tokens.
            $value = '_statute_seo_title' === $dest ? $title
                : ( '_statute_seo_meta_description' === $dest ? $desc : (string) $general[ $src ] );
            $wrote = ImportedMetaWriter::fill( $kind, $object_id, $dest, $value ) || $wrote;
        }
        if ( isset( $general['focus_keyword'] ) && '' !== $general['focus_keyword'] ) {
            $kw    = $general['focus_keyword'];
            $arr   = is_array( $kw ) ? $kw : array_map( 'trim', explode( ',', (string) $kw ) );
            $wrote = ImportedMetaWriter::fill( $kind, $object_id, '_statute_seo_focus_keywords', array_slice( array_filter( $arr ), 0, 5 ) ) || $wrote;
        }
        return $wrote;
    }

    /**
     * Map SureRank `social` object into the flat `_statute_seo_facebook_*` / `_statute_seo_twitter_*` meta.
     *
     * @since 1.0.0
     *
     * @param int                  $object_id Post or term ID.
     * @param array<string, mixed> $social    SureRank social payload.
     * @param string               $kind      'post' or 'term'.
     *
     * @return bool True when any meta was written.
     */
    private static function map_social_object_to_meta( int $object_id, array $social, string $kind ): bool {
        // Title and description fields may contain SureRank tokens — convert them.
        $title_keys = array( 'facebook_title', 'twitter_title' );
        $desc_keys  = array( 'facebook_description', 'twitter_description' );
        $direct     = array(
            'facebook_title'       => '_statute_seo_facebook_title',
            'facebook_description' => '_statute_seo_facebook_description',
            'facebook_image_url'   => '_statute_seo_facebook_image',
            'facebook_image_id'    => '_statute_seo_facebook_image_id',
            'twitter_title'        => '_statute_seo_twitter_title',
            'twitter_description'  => '_statute_seo_twitter_description',
            'twitter_image_url'    => '_statute_seo_twitter_image',
            'twitter_image_id'     => '_statute_seo_twitter_image_id',
            'twitter_card_type'    => '_statute_seo_twitter_card_type',
        );
        $wrote      = false;
        foreach ( $direct as $src => $dest ) {
            if ( ! isset( $social[ $src ] ) || '' === $social[ $src ] ) {
                continue;
            }
            $value = $social[ $src ];
            if ( in_array( $src, $title_keys, true ) || in_array( $src, $desc_keys, true ) ) {
                $value = TemplateVariableConverter::convert( (string) $value, 'surerank' );
            }
            $wrote = ImportedMetaWriter::fill( $kind, $object_id, $dest, $value ) || $wrote;
        }
        return $wrote;
    }

    /**
     * Map SureRank `schemas` array. First entry's @type seeds the primary schema; full
     * array is preserved in `_statute_seo_schema_data`.
     *
     * @since 1.0.0
     *
     * @param int                      $object_id Post or term ID.
     * @param array<int, array<mixed>> $schemas   SureRank schemas payload.
     * @param string                   $kind      'post' or 'term'.
     *
     * @return bool True when any meta was written.
     */
    private static function map_schemas_object_to_meta( int $object_id, array $schemas, string $kind ): bool {
        $first = reset( $schemas );
        $type  = is_array( $first ) && isset( $first['@type'] ) ? (string) $first['@type'] : '';
        $wrote = ImportedMetaWriter::fill( $kind, $object_id, '_statute_seo_schema_type', $type );
        return ImportedMetaWriter::fill( $kind, $object_id, '_statute_seo_schema_data', wp_json_encode( array_values( $schemas ) ) ) || $wrote;
    }

    /**
     * Read SureRank's three robots flags and fill an empty `_statute_seo_robots` array.
     *
     * @since 1.0.0
     *
     * @param int    $object_id Post or term ID.
     * @param string $kind      'post' or 'term'.
     *
     * @return bool True when the robots meta was written.
     */
    private static function map_robots_flags( int $object_id, string $kind ): bool {
        $flags = array();
        if ( 'yes' === self::read_meta( $kind, $object_id, 'surerank_settings_post_no_index' ) ) {
            $flags[] = 'noindex';
        }
        if ( 'yes' === self::read_meta( $kind, $object_id, 'surerank_settings_post_no_follow' ) ) {
            $flags[] = 'nofollow';
        }
        if ( 'yes' === self::read_meta( $kind, $object_id, 'surerank_settings_post_no_archive' ) ) {
            $flags[] = 'noarchive';
        }
        return ImportedMetaWriter::fill( $kind, $object_id, RobotsDirectives::META_KEY, RobotsDirectives::normalize( $flags ) );
    }

    /**
     * Read a single meta value, dispatching on post / term.
     *
     * @since 1.0.0
     *
     * @param string $kind      'post' or 'term'.
     * @param int    $object_id Post or term ID.
     * @param string $key       Meta key.
     *
     * @return mixed
     */
    private static function read_meta( string $kind, int $object_id, string $key ) {
        return 'post' === $kind
            ? get_post_meta( $object_id, $key, true )
            : get_term_meta( $object_id, $key, true );
    }

    /**
     * Pull the source URL out of a SureRank redirect rule.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $rule Single redirect rule.
     *
     * @return string Empty string when the rule has no usable source.
     */
    private static function resolve_redirect_source( array $rule ): string {
        $candidates = array( 'source', 'from', 'source_url', 'url' );
        foreach ( $candidates as $key ) {
            if ( ! empty( $rule[ $key ] ) && is_string( $rule[ $key ] ) ) {
                return $rule[ $key ];
            }
        }
        if ( ! empty( $rule['sources'] ) && is_array( $rule['sources'] ) ) {
            $first = reset( $rule['sources'] );
            if ( is_string( $first ) ) {
                return $first;
            }
            if ( is_array( $first ) && ! empty( $first['url'] ) ) {
                return (string) $first['url'];
            }
        }
        return '';
    }

    /**
     * Pull the destination URL out of a SureRank redirect rule.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $rule Single redirect rule.
     *
     * @return string Empty string when the rule has no usable target.
     */
    private static function resolve_redirect_target( array $rule ): string {
        $candidates = array( 'target', 'to', 'destination', 'url_to', 'redirect_to' );
        foreach ( $candidates as $key ) {
            if ( ! empty( $rule[ $key ] ) && is_string( $rule[ $key ] ) ) {
                return $rule[ $key ];
            }
        }
        return '';
    }

    /**
     * Pull the redirect status code out of a SureRank redirect rule.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $rule Single redirect rule.
     *
     * @return int Status code; defaults to 301.
     */
    private static function resolve_redirect_code( array $rule ): int {
        foreach ( array( 'code', 'status', 'status_code', 'header_code' ) as $key ) {
            if ( isset( $rule[ $key ] ) && is_numeric( $rule[ $key ] ) ) {
                return (int) $rule[ $key ];
            }
        }
        return 301;
    }
}
