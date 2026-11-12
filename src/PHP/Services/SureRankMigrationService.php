<?php
namespace StatuteSeo\Services;

use StatuteSeo\Database;
use StatuteSeo\Frontend\Monitor404;
use StatuteSeo\Meta\RobotsDirectives;
use StatuteSeo\Settings;

/**
 * Multi-phase migration from SureRank: settings, post meta, term meta, user meta,
 * robots.txt, redirections.
 *
 * SureRank stores data as:
 * - Option `surerank_settings` — one big associative array of global settings.
 * - Option `surerank_robots_txt_content` — user-edited robots.txt body.
 * - Option `surerank_redirections` — array of redirect rules.
 * - Option `surerank_settings_onboarding` — org/contact onboarding payload.
 * - Post / term / user meta keyed under six `surerank_settings_*` groups:
 *     `surerank_settings_general`, `surerank_settings_social`,
 *     `surerank_settings_schemas`, `surerank_settings_post_no_index`,
 *     `surerank_settings_post_no_follow`, `surerank_settings_post_no_archive`.
 *
 * @since 1.0.0 Slashes copied values so backslashes survive the save.
 */
class SureRankMigrationService {

    /**
     * Backup option storing the raw SureRank payload before we overwrite anything.
     */
    const IMPORTED_OPTIONS_KEY = 'statute_seo_imported_surerank_options';

    /**
     * Phase 1: Migrate global SureRank settings into Statute SEO settings.
     *
     * Reads SureRank options without loading the SureRank plugin (everything
     * is plain WP options). Backs up the originals under
     * `statute_seo_imported_surerank_options` and merges destructured values
     * into the Statute SEO settings option.
     *
     * @since 1.0.0
     *
     * @return bool True if any settings were migrated.
     */
    public static function migrate_settings(): bool {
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

        $current = Settings::get_all();
        if ( ! is_array( $current ) ) {
            $current = array();
        }

        self::map_titles( $sure, $current );
        self::map_general( $sure, $current );
        self::map_sitemap( $sure, $current );
        self::map_image_seo( $sure, $current );
        self::map_rich_snippet( $sure, $current );
        self::map_per_post_type_robots( $sure, $current );
        self::map_organization_from_onboarding( $onboard, $current );

        update_option( Settings::OPTION_KEY, $current );

        return ! empty( $sure ) || ! empty( $onboard );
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
        $ids          = $wpdb->get_col( $wpdb->prepare( $query, $keys ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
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
     * @since 1.0.0 Slashes copied values so backslashes survive the save.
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

        if ( is_array( $general ) ) {
            self::map_general_object_to_meta( $post_id, $general, 'post' );
        }
        if ( is_array( $social ) ) {
            self::map_social_object_to_meta( $post_id, $social, 'post' );
        }
        if ( is_array( $schemas ) && ! empty( $schemas ) ) {
            self::map_schemas_object_to_meta( $post_id, $schemas, 'post' );
        }

        self::map_robots_flags( $post_id, 'post' );

        $optimized_at = get_post_meta( $post_id, 'surerank_post_optimized_at', true );
        if ( $optimized_at ) {
            $ts = is_numeric( $optimized_at ) ? (int) $optimized_at : strtotime( (string) $optimized_at );
            if ( $ts ) {
                update_post_meta( $post_id, '_statute_seo_last_optimization', gmdate( 'Y-m-d H:i:s', $ts ) );
            }
        }

        return true;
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
        $ids          = $wpdb->get_col( $wpdb->prepare( $query, $keys ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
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

        if ( is_array( $general ) ) {
            self::map_general_object_to_meta( $term_id, $general, 'term' );
        }
        if ( is_array( $social ) ) {
            self::map_social_object_to_meta( $term_id, $social, 'term' );
        }
        if ( is_array( $schemas ) && ! empty( $schemas ) ) {
            self::map_schemas_object_to_meta( $term_id, $schemas, 'term' );
        }
        self::map_robots_flags( $term_id, 'term' );
        return true;
    }

    /**
     * Phase 2 (users): Migrate user meta from SureRank (author schemas only).
     *
     * @since 1.0.0 Slashes copied values so backslashes survive the save.
     *
     * @return array{ migrated: int, total: int }
     */
    public static function migrate_user_meta(): array {
        global $wpdb;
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
            if ( $user_id && is_array( $value ) && ! empty( $value ) ) {
                update_user_meta( $user_id, '_statute_seo_schema_data', wp_slash( wp_json_encode( array_values( $value ) ) ) );
                ++$migrated;
            }
        }
        return array(
            'migrated' => $migrated,
            'total'    => $total,
        );
    }

    /**
     * Phase 3: Import SureRank's redirections into the Statute SEO 404 monitor table.
     *
     * Each entry becomes a row with `status = 'redirected'`. Existing rows for
     * the same URI are not overwritten.
     *
     * @since 1.0.0
     *
     * @return array{ migrated: int, total: int }
     */
    public static function migrate_redirections(): array {
        $redirects = get_option( 'surerank_redirections', array() );
        if ( ! is_array( $redirects ) || empty( $redirects ) ) {
            return array(
                'migrated' => 0,
                'total'    => 0,
            );
        }

        global $wpdb;
        $table    = Database::get_404_logs_table();
        $total    = count( $redirects );
        $migrated = 0;
        foreach ( $redirects as $rule ) {
            if ( ! is_array( $rule ) ) {
                continue;
            }
            $source = self::resolve_redirect_source( $rule );
            $target = self::resolve_redirect_target( $rule );
            $code   = self::resolve_redirect_code( $rule );
            if ( '' === $source || '' === $target ) {
                continue;
            }
            if ( Database::logs_404_uri_exists( $source ) ) {
                continue;
            }
            $wpdb->insert(
                $table,
                array(
                    'uri'           => $source,
                    'status'        => 'redirected',
                    'redirect_to'   => $target,
                    'redirect_type' => $code,
                    'hits'          => 0,
                ),
                array( '%s', '%s', '%s', '%d', '%d' )
            );
            ++$migrated;
        }

        if ( $migrated > 0 ) {
            Monitor404::clear_redirect_cache();
        }

        return array(
            'migrated' => $migrated,
            'total'    => $total,
        );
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
     * @return void
     */
    private static function map_general_object_to_meta( int $object_id, array $general, string $kind ): void {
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
        foreach ( $map as $src => $dest ) {
            if ( ! isset( $general[ $src ] ) || '' === $general[ $src ] ) {
                continue;
            }
            // Title and description are already converted above; canonical URL has no tokens.
            $value = '_statute_seo_title' === $dest ? $title
                : ( '_statute_seo_meta_description' === $dest ? $desc : (string) $general[ $src ] );
            self::set_meta( $kind, $object_id, $dest, $value );
        }
        if ( isset( $general['focus_keyword'] ) && '' !== $general['focus_keyword'] ) {
            $kw  = $general['focus_keyword'];
            $arr = is_array( $kw ) ? $kw : array_map( 'trim', explode( ',', (string) $kw ) );
            self::set_meta( $kind, $object_id, '_statute_seo_focus_keywords', array_slice( array_filter( $arr ), 0, 5 ) );
        }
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
     * @return void
     */
    private static function map_social_object_to_meta( int $object_id, array $social, string $kind ): void {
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
        foreach ( $direct as $src => $dest ) {
            if ( ! isset( $social[ $src ] ) || '' === $social[ $src ] ) {
                continue;
            }
            $value = $social[ $src ];
            if ( in_array( $src, $title_keys, true ) || in_array( $src, $desc_keys, true ) ) {
                $value = TemplateVariableConverter::convert( (string) $value, 'surerank' );
            }
            self::set_meta( $kind, $object_id, $dest, $value );
        }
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
     * @return void
     */
    private static function map_schemas_object_to_meta( int $object_id, array $schemas, string $kind ): void {
        $first = reset( $schemas );
        if ( is_array( $first ) && isset( $first['@type'] ) ) {
            self::set_meta( $kind, $object_id, '_statute_seo_schema_type', (string) $first['@type'] );
        }
        self::set_meta( $kind, $object_id, '_statute_seo_schema_data', wp_json_encode( array_values( $schemas ) ) );
    }

    /**
     * Read SureRank's three robots flags and emit a combined `_statute_seo_robots` array.
     *
     * @since 1.0.0
     *
     * @param int    $object_id Post or term ID.
     * @param string $kind      'post' or 'term'.
     *
     * @return void
     */
    private static function map_robots_flags( int $object_id, string $kind ): void {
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
        if ( empty( $flags ) ) {
            return;
        }
        $existing = self::read_meta( $kind, $object_id, RobotsDirectives::META_KEY );
        self::set_meta( $kind, $object_id, RobotsDirectives::META_KEY, RobotsDirectives::merge( $existing, $flags ) );
    }

    /**
     * Write a meta value, dispatching on post / term.
     *
     * @since 1.0.0 Slashes copied values so backslashes survive the save.
     *
     * @param string $kind      'post' or 'term'.
     * @param int    $object_id Post or term ID.
     * @param string $key       Meta key.
     * @param mixed  $value     Value.
     *
     * @return void
     */
    private static function set_meta( string $kind, int $object_id, string $key, $value ): void {
        if ( 'post' === $kind ) {
            update_post_meta( $object_id, $key, wp_slash( $value ) );
        } else {
            update_term_meta( $object_id, $key, wp_slash( $value ) );
        }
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
     * Map SureRank's titles-related fields into `titles` group.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $sure    Source SureRank settings.
     * @param array<string, mixed> $current Statute SEO settings (mutated by reference).
     *
     * @return void
     */
    private static function map_titles( array $sure, array &$current ): void {
        if ( ! isset( $current['titles'] ) || ! is_array( $current['titles'] ) ) {
            $current['titles'] = array();
        }
        $titles = &$current['titles'];

        // Template string fields: convert SureRank token syntax before storing.
        $template_fields = array(
            'home_page_title'                => 'homepage_title',
            'home_page_description'          => 'homepage_description',
            'home_page_facebook_title'       => 'homepage_facebook_title',
            'home_page_facebook_description' => 'homepage_facebook_description',
            'home_page_twitter_title'        => 'homepage_twitter_title',
            'home_page_twitter_description'  => 'homepage_twitter_description',
        );
        foreach ( $template_fields as $src => $dest ) {
            if ( array_key_exists( $src, $sure ) && is_string( $sure[ $src ] ) && '' !== $sure[ $src ] ) {
                $titles[ $dest ] = TemplateVariableConverter::convert( $sure[ $src ], 'surerank' );
            }
        }

        // Non-template fields passed through as-is.
        $direct = array(
            'separator'                       => 'title_separator',
            'home_page_facebook_image_url'    => 'homepage_facebook_image',
            'home_page_twitter_image_url'     => 'homepage_twitter_image',
            'index_home_page_paginated_pages' => 'index_paginated_pages',
            'noindex_paginated_pages'         => 'noindex_paginated_pages',
        );
        foreach ( $direct as $src => $dest ) {
            if ( array_key_exists( $src, $sure ) ) {
                $titles[ $dest ] = $sure[ $src ];
            }
        }
        if ( isset( $sure['home_page_robots'] ) && is_array( $sure['home_page_robots'] ) ) {
            $titles['homepage_robots'] = isset( $sure['home_page_robots']['general'] ) ? $sure['home_page_robots']['general'] : $sure['home_page_robots'];
        }
        if ( isset( $sure['author_archive'] ) ) {
            $titles['disable_author_archive'] = (bool) $sure['author_archive'];
        }
        if ( isset( $sure['date_archive'] ) ) {
            $titles['disable_date_archive'] = (bool) $sure['date_archive'];
        }
    }

    /**
     * Map SureRank's social and miscellaneous flags into the `general` group.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $sure    Source SureRank settings.
     * @param array<string, mixed> $current Statute SEO settings (mutated by reference).
     *
     * @return void
     */
    private static function map_general( array $sure, array &$current ): void {
        if ( ! isset( $current['general'] ) || ! is_array( $current['general'] ) ) {
            $current['general'] = array();
        }
        $general = &$current['general'];

        $direct = array(
            'open_graph_tags'          => 'open_graph_enabled',
            'facebook_meta_tags'       => 'facebook_meta_enabled',
            'twitter_meta_tags'        => 'twitter_meta_enabled',
            'twitter_card_type'        => 'twitter_card_type',
            'twitter_same_as_facebook' => 'twitter_same_as_facebook',
            'twitter_profile_username' => 'twitter_username',
            'twitter_profile_fallback' => 'twitter_fallback',
            'facebook_page_url'        => 'facebook_url',
            'facebook_author_fallback' => 'facebook_author_fallback',
        );
        foreach ( $direct as $src => $dest ) {
            if ( array_key_exists( $src, $sure ) ) {
                $general[ $dest ] = $sure[ $src ];
            }
        }
        if ( isset( $sure['social_profiles'] ) && is_array( $sure['social_profiles'] ) ) {
            $general['social_profiles'] = $sure['social_profiles'];
        }
    }

    /**
     * Map SureRank's sitemap toggles into the `sitemap` group.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $sure    Source SureRank settings.
     * @param array<string, mixed> $current Statute SEO settings (mutated by reference).
     *
     * @return void
     */
    private static function map_sitemap( array $sure, array &$current ): void {
        if ( ! isset( $current['sitemap'] ) || ! is_array( $current['sitemap'] ) ) {
            $current['sitemap'] = array();
        }
        if ( isset( $sure['enable_xml_sitemap'] ) ) {
            $current['sitemap']['enabled'] = (bool) $sure['enable_xml_sitemap'];
        }
        if ( isset( $sure['enable_xml_image_sitemap'] ) ) {
            $current['sitemap']['include_images'] = (bool) $sure['enable_xml_image_sitemap'];
        }
    }

    /**
     * Map SureRank's image automation flags into the `image_seo` group.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $sure    Source SureRank settings.
     * @param array<string, mixed> $current Statute SEO settings (mutated by reference).
     *
     * @return void
     */
    private static function map_image_seo( array $sure, array &$current ): void {
        if ( ! isset( $current['image_seo'] ) || ! is_array( $current['image_seo'] ) ) {
            $current['image_seo'] = array();
        }
        $img = &$current['image_seo'];
        if ( isset( $sure['auto_set_image_title'] ) ) {
            $img['auto_title'] = (bool) $sure['auto_set_image_title'];
        }
        if ( isset( $sure['auto_set_image_alt'] ) ) {
            $img['auto_alt'] = (bool) $sure['auto_set_image_alt'];
        }
        if ( isset( $sure['redirect_attachment_pages_to_post_parent'] ) ) {
            $img['redirect_attachments'] = (bool) $sure['redirect_attachment_pages_to_post_parent'];
        }
    }

    /**
     * Map SureRank's global schema defaults into the `rich_snippet` group.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $sure    Source SureRank settings.
     * @param array<string, mixed> $current Statute SEO settings (mutated by reference).
     *
     * @return void
     */
    private static function map_rich_snippet( array $sure, array &$current ): void {
        if ( ! isset( $sure['schemas'] ) ) {
            return;
        }
        if ( ! isset( $current['rich_snippet'] ) || ! is_array( $current['rich_snippet'] ) ) {
            $current['rich_snippet'] = array();
        }
        $current['rich_snippet']['defaults'] = $sure['schemas'];
    }

    /**
     * Translate SureRank's `no_index` / `no_follow` / `no_archive` arrays of
     * post-type slugs into per-post-type robots flags under `titles.{pt}_robots`.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $sure    Source SureRank settings.
     * @param array<string, mixed> $current Statute SEO settings (mutated by reference).
     *
     * @return void
     */
    private static function map_per_post_type_robots( array $sure, array &$current ): void {
        if ( ! isset( $current['titles'] ) || ! is_array( $current['titles'] ) ) {
            $current['titles'] = array();
        }
        $map = array(
            'no_index'   => 'noindex',
            'no_follow'  => 'nofollow',
            'no_archive' => 'noarchive',
        );
        foreach ( $map as $src => $flag ) {
            if ( ! isset( $sure[ $src ] ) || ! is_array( $sure[ $src ] ) ) {
                continue;
            }
            foreach ( $sure[ $src ] as $post_type ) {
                $field = $post_type . '_robots';
                if ( ! isset( $current['titles'][ $field ] ) || ! is_array( $current['titles'][ $field ] ) ) {
                    $current['titles'][ $field ] = array();
                }
                if ( ! in_array( $flag, $current['titles'][ $field ], true ) ) {
                    $current['titles'][ $field ][] = $flag;
                }
            }
        }
    }

    /**
     * Pull organization name, logo, and social profiles from SureRank's onboarding
     * payload into Statute SEO's `local_seo` / `general` groups when those targets
     * are empty.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $onboard Onboarding payload.
     * @param array<string, mixed> $current Statute SEO settings (mutated by reference).
     *
     * @return void
     */
    private static function map_organization_from_onboarding( array $onboard, array &$current ): void {
        if ( empty( $onboard ) ) {
            return;
        }
        if ( ! isset( $current['general'] ) || ! is_array( $current['general'] ) ) {
            $current['general'] = array();
        }
        if ( ! empty( $onboard['website_owner_name'] ) && empty( $current['general']['organization_name'] ) ) {
            $current['general']['organization_name'] = (string) $onboard['website_owner_name'];
        }
        if ( ! empty( $onboard['website_logo'] ) && empty( $current['general']['organization_logo'] ) ) {
            $current['general']['organization_logo'] = is_array( $onboard['website_logo'] )
                ? ( $onboard['website_logo']['url'] ?? '' )
                : $onboard['website_logo'];
        }
        if ( ! empty( $onboard['social_profiles'] ) && is_array( $onboard['social_profiles'] ) && empty( $current['general']['social_profiles'] ) ) {
            $current['general']['social_profiles'] = $onboard['social_profiles'];
        }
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
