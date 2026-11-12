<?php
/**
 * YoastMigrationService — import data from Yoast SEO into Statute SEO.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

use StatuteSeo\Meta\RobotsDirectives;

/**
 * Multi-phase Yoast SEO migration.
 *
 * Handles the three layers Yoast stores data in:
 *
 *   1. Plugin-level settings written to the `wpseo`, `wpseo_titles` and `wpseo_social`
 *      options. Mapped to Statute SEO's `titles`, `general`, `social` and `sitemap`
 *      setting groups via {@see SettingsMigrator}.
 *   2. Per-post meta on the `_yoast_wpseo_*` keys (title, description, canonical,
 *      OG/Twitter, robots, primary category, cornerstone). Cornerstone becomes
 *      Statute SEO's pillar flag; primary category becomes
 *      `_statute_seo_primary_term_category` for parity with the Rank Math importer.
 *   3. Per-term meta on the `wpseo_*` keys.
 *
 * Statute SEO's site-wide "skip if already populated" guarantee is enforced by the
 * shared `SettingsMigrator` for options and by per-meta-key `''`/`null` checks here
 * for post and term meta.
 *
 * @since 1.0.0 Slashes copied values so backslashes survive the save.
 */
class YoastMigrationService {

    /**
     * Yoast post meta key => Statute SEO post meta key.
     *
     * Robots and primary category are handled separately in {@see migrate_single_post()}
     * because they need value transformations.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    private static array $post_meta_map = array(
        '_yoast_wpseo_title'                 => '_statute_seo_title',
        '_yoast_wpseo_metadesc'              => '_statute_seo_meta_description',
        '_yoast_wpseo_focuskw'               => '_statute_seo_focus_keywords',
        '_yoast_wpseo_canonical'             => '_statute_seo_canonical_url',
        '_yoast_wpseo_opengraph-title'       => '_statute_seo_facebook_title',
        '_yoast_wpseo_opengraph-description' => '_statute_seo_facebook_description',
        '_yoast_wpseo_opengraph-image'       => '_statute_seo_facebook_image',
        '_yoast_wpseo_opengraph-image-id'    => '_statute_seo_facebook_image_id',
        '_yoast_wpseo_twitter-title'         => '_statute_seo_twitter_title',
        '_yoast_wpseo_twitter-description'   => '_statute_seo_twitter_description',
        '_yoast_wpseo_twitter-image'         => '_statute_seo_twitter_image',
        '_yoast_wpseo_twitter-image-id'      => '_statute_seo_twitter_image_id',
        '_yoast_wpseo_bctitle'               => '_statute_seo_breadcrumb_title',
    );

    /**
     * Yoast term meta key => Statute SEO term meta key.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    private static array $term_meta_map = array(
        'wpseo_title'                 => '_statute_seo_title',
        'wpseo_desc'                  => '_statute_seo_meta_description',
        'wpseo_focuskw'               => '_statute_seo_focus_keywords',
        'wpseo_canonical'             => '_statute_seo_canonical_url',
        'wpseo_opengraph-title'       => '_statute_seo_facebook_title',
        'wpseo_opengraph-description' => '_statute_seo_facebook_description',
        'wpseo_opengraph-image'       => '_statute_seo_facebook_image',
        'wpseo_twitter-title'         => '_statute_seo_twitter_title',
        'wpseo_twitter-description'   => '_statute_seo_twitter_description',
        'wpseo_twitter-image'         => '_statute_seo_twitter_image',
        'wpseo_bctitle'               => '_statute_seo_breadcrumb_title',
    );

    /**
     * Phase 1: Migrate plugin-level settings from Yoast options.
     *
     * Reads the three Yoast settings options (`wpseo`, `wpseo_titles`, `wpseo_social`)
     * and writes empty Statute SEO settings via {@see SettingsMigrator}, converting
     * Yoast `%%token%%` template variables to Statute SEO's `%token%` form.
     *
     * @since 1.0.0
     *
     * @return int Number of settings written.
     */
    public static function migrate_settings(): int {
        $main   = get_option( 'wpseo', array() );
        $titles = get_option( 'wpseo_titles', array() );
        $social = get_option( 'wpseo_social', array() );

        if ( ! is_array( $main ) ) {
            $main = array();
        }
        if ( ! is_array( $titles ) ) {
            $titles = array();
        }
        if ( ! is_array( $social ) ) {
            $social = array();
        }

        $entries = array();

        // Titles group.
        $entries[] = SettingsMigrator::entry( 'titles', 'title_separator', $titles['separator'] ?? '' );
        $entries[] = SettingsMigrator::entry( 'titles', 'homepage_title', $titles['title-home-wpseo'] ?? '', true );
        $entries[] = SettingsMigrator::entry( 'titles', 'homepage_description', $titles['metadesc-home-wpseo'] ?? '', true );
        $entries[] = SettingsMigrator::entry( 'titles', 'post_title_template', $titles['title-post'] ?? '', true );
        $entries[] = SettingsMigrator::entry( 'titles', 'post_description_template', $titles['metadesc-post'] ?? '', true );
        $entries[] = SettingsMigrator::entry( 'titles', 'page_title_template', $titles['title-page'] ?? '', true );
        $entries[] = SettingsMigrator::entry( 'titles', 'page_description_template', $titles['metadesc-page'] ?? '', true );
        $entries[] = SettingsMigrator::entry( 'titles', 'author_archive_title', $titles['title-author-wpseo'] ?? '', true );
        $entries[] = SettingsMigrator::entry( 'titles', 'disable_author_archives', ! empty( $titles['noindex-author-wpseo'] ) );
        $entries[] = SettingsMigrator::entry( 'titles', 'disable_date_archives', ! empty( $titles['disable-date'] ) );
        $entries[] = SettingsMigrator::entry( 'titles', 'twitter_card_type', self::yoast_twitter_card_type( $social ) );

        // Social group.
        $entries[] = SettingsMigrator::entry( 'social', 'default_og_image', $social['og_default_image'] ?? '' );
        $entries[] = SettingsMigrator::entry( 'social', 'homepage_og_title', $social['og_frontpage_title'] ?? '', true );
        $entries[] = SettingsMigrator::entry( 'social', 'homepage_og_description', $social['og_frontpage_desc'] ?? '', true );
        $entries[] = SettingsMigrator::entry( 'social', 'facebook_url', $social['facebook_site'] ?? '' );
        $entries[] = SettingsMigrator::entry( 'social', 'twitter_username', SettingsMigrator::strip_twitter_handle( $social['twitter_site'] ?? '' ) );

        // Webmaster verification (general group).
        $entries[] = SettingsMigrator::entry( 'general', 'google_verify', $main['googleverify'] ?? '' );
        $entries[] = SettingsMigrator::entry( 'general', 'bing_verify', $main['msverify'] ?? '' );
        $entries[] = SettingsMigrator::entry( 'general', 'yandex_verify', $main['yandexverify'] ?? '' );
        $entries[] = SettingsMigrator::entry( 'general', 'baidu_verify', $main['baiduverify'] ?? '' );
        $entries[] = SettingsMigrator::entry( 'general', 'pinterest_verify', $main['pinterestverify'] ?? '' );

        return SettingsMigrator::apply( 'yoast', $entries );
    }

    /**
     * Phase 2: Migrate Yoast post meta into Statute SEO.
     *
     * Scans `wp_postmeta` for any post carrying a Yoast meta key, then routes each
     * through {@see migrate_single_post()}.
     *
     * @since 1.0.0
     *
     * @return array{migrated: int, total: int}
     */
    public static function migrate_content_meta(): array {
        global $wpdb;

        $keys         = array_merge(
            array_keys( self::$post_meta_map ),
            array(
                '_yoast_wpseo_meta-robots-noindex',
                '_yoast_wpseo_meta-robots-nofollow',
                '_yoast_wpseo_meta-robots-adv',
                '_yoast_wpseo_primary_category',
                '_yoast_wpseo_is_cornerstone',
            )
        );
        $placeholders = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
        $query        = "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ($placeholders)";
        $ids          = $wpdb->get_col( $wpdb->prepare( $query, $keys ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Dynamic IN.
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
     * Migrate one post's Yoast meta to Statute SEO meta.
     *
     * @since 1.0.0 Slashes copied values so backslashes survive the save.
     *
     * @param int $post_id Post ID.
     *
     * @return bool Whether any meta was written.
     */
    private static function migrate_single_post( int $post_id ): bool {
        $title = (string) get_post_meta( $post_id, '_yoast_wpseo_title', true );
        $desc  = (string) get_post_meta( $post_id, '_yoast_wpseo_metadesc', true );
        update_post_meta( $post_id, '_statute_seo_migrated_from', 'yoast' );
        update_post_meta( $post_id, '_statute_seo_original_title', wp_slash( $title ) );
        update_post_meta( $post_id, '_statute_seo_original_description', wp_slash( $desc ) );

        $wrote = false;

        foreach ( self::$post_meta_map as $src_key => $dest_key ) {
            $value = get_post_meta( $post_id, $src_key, true );
            if ( SettingsMigrator::is_blank( $value ) ) {
                continue;
            }
            if ( '' !== (string) get_post_meta( $post_id, $dest_key, true ) ) {
                continue;
            }
            if ( '_yoast_wpseo_focuskw' === $src_key ) {
                $arr = is_array( $value ) ? $value : array_map( 'trim', explode( ',', (string) $value ) );
                update_post_meta( $post_id, $dest_key, wp_slash( array_slice( array_filter( $arr ), 0, 5 ) ) );
            } else {
                update_post_meta( $post_id, $dest_key, wp_slash( $value ) );
            }
            $wrote = true;
        }

        // Robots flags: Yoast value `1` means "noindex/nofollow this URL"; `2` means
        // "explicit index/follow" — skip the latter so we don't downgrade Statute SEO's
        // default of follow/index inheritance.
        $flags = array();
        if ( '1' === (string) get_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', true ) ) {
            $flags[] = 'noindex';
        }
        if ( '1' === (string) get_post_meta( $post_id, '_yoast_wpseo_meta-robots-nofollow', true ) ) {
            $flags[] = 'nofollow';
        }
        $robots = RobotsDirectives::normalize( get_post_meta( $post_id, RobotsDirectives::META_KEY, true ) );
        $merged = RobotsDirectives::merge( $robots, $flags );
        if ( $merged !== $robots ) {
            update_post_meta( $post_id, RobotsDirectives::META_KEY, $merged );
            $wrote = true;
        }

        $adv = get_post_meta( $post_id, '_yoast_wpseo_meta-robots-adv', true );
        if ( is_string( $adv ) && '' !== $adv ) {
            $directives = array_values(
                array_filter(
                    array_map( 'trim', explode( ',', $adv ) ),
                    static function ( $token ) {
                        return '' !== $token && 'none' !== $token;
                    }
                )
            );
            if ( ! empty( $directives ) ) {
                $current = get_post_meta( $post_id, '_statute_seo_advanced_robots', true );
                if ( empty( $current ) ) {
                    update_post_meta( $post_id, '_statute_seo_advanced_robots', $directives );
                    $wrote = true;
                }
            }
        }

        $primary_category = get_post_meta( $post_id, '_yoast_wpseo_primary_category', true );
        if ( is_numeric( $primary_category ) && (int) $primary_category > 0 ) {
            $current = get_post_meta( $post_id, '_statute_seo_primary_term_category', true );
            if ( '' === (string) $current ) {
                update_post_meta( $post_id, '_statute_seo_primary_term_category', (int) $primary_category );
                $wrote = true;
            }
        }

        if ( '1' === (string) get_post_meta( $post_id, '_yoast_wpseo_is_cornerstone', true ) ) {
            $current = get_post_meta( $post_id, '_statute_seo_pillar_content', true );
            if ( '' === (string) $current ) {
                update_post_meta( $post_id, '_statute_seo_pillar_content', true );
                $wrote = true;
            }
        }

        return $wrote;
    }

    /**
     * Phase 3: Migrate Yoast term meta into Statute SEO term meta.
     *
     * @since 1.0.0
     *
     * @return array{migrated: int, total: int}
     */
    public static function migrate_term_meta(): array {
        global $wpdb;

        $keys         = array_merge( array_keys( self::$term_meta_map ), array( 'wpseo_noindex', 'wpseo_canonical' ) );
        $placeholders = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
        $query        = "SELECT term_id, meta_key, meta_value FROM {$wpdb->termmeta} WHERE meta_key IN ($placeholders)";
        $rows         = $wpdb->get_results( $wpdb->prepare( $query, $keys ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        if ( ! is_array( $rows ) || empty( $rows ) ) {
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
            if ( self::migrate_single_term( $term_id, $meta ) ) {
                ++$migrated;
            }
        }
        return array(
            'migrated' => $migrated,
            'total'    => $total,
        );
    }

    /**
     * Apply one term's Yoast meta to Statute SEO term meta.
     *
     * @since 1.0.0 Slashes copied values so backslashes survive the save.
     *
     * @param int                   $term_id Term ID.
     * @param array<string, string> $meta    Map of Yoast meta key to raw value.
     *
     * @return bool True when at least one meta value was written.
     */
    private static function migrate_single_term( int $term_id, array $meta ): bool {
        $wrote = false;
        foreach ( self::$term_meta_map as $src_key => $dest_key ) {
            if ( ! array_key_exists( $src_key, $meta ) ) {
                continue;
            }
            $value = $meta[ $src_key ];
            if ( SettingsMigrator::is_blank( $value ) ) {
                continue;
            }
            if ( '' !== (string) get_term_meta( $term_id, $dest_key, true ) ) {
                continue;
            }
            if ( 'wpseo_focuskw' === $src_key ) {
                $arr = is_array( $value ) ? $value : array_map( 'trim', explode( ',', (string) $value ) );
                update_term_meta( $term_id, $dest_key, wp_slash( array_slice( array_filter( $arr ), 0, 5 ) ) );
            } else {
                update_term_meta( $term_id, $dest_key, wp_slash( $value ) );
            }
            $wrote = true;
        }

        if ( isset( $meta['wpseo_noindex'] ) && 'noindex' === $meta['wpseo_noindex'] ) {
            $robots = RobotsDirectives::normalize( get_term_meta( $term_id, RobotsDirectives::META_KEY, true ) );
            $merged = RobotsDirectives::merge( $robots, array( 'noindex' ) );
            if ( $merged !== $robots ) {
                update_term_meta( $term_id, RobotsDirectives::META_KEY, $merged );
                $wrote = true;
            }
        }
        return $wrote;
    }

    /**
     * Translate Yoast's `summary_large_image` / `summary` Twitter card setting.
     *
     * Yoast stores `'summary'` or `'summary_large_image'` directly, so this is
     * a passthrough — the helper exists to centralize the lookup and add a
     * sensible default when the value is missing or malformed.
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $social The decoded `wpseo_social` option.
     *
     * @return string
     */
    private static function yoast_twitter_card_type( array $social ): string {
        $value = $social['twitter_card_type'] ?? '';
        if ( ! is_string( $value ) ) {
            return '';
        }
        $value = trim( $value );
        if ( 'summary' === $value || 'summary_large_image' === $value ) {
            return $value;
        }
        return '';
    }
}
