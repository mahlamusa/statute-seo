<?php
/**
 * SEOPressMigrationService — import data from SEOPress into Statute SEO.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

use StatuteSeo\Meta\RobotsDirectives;

/**
 * Multi-phase SEOPress migration.
 *
 * SEOPress is straightforward to migrate at the meta layer — all per-post data lives
 * in postmeta on `_seopress_*` keys — but its settings are split across four separate
 * `wp_options` rows that each store a flat array. Title and description templates for
 * a given post type are nested under `seopress_titles_single_titles[post_type][title]`
 * which is unusual; the service unpacks these manually.
 *
 * Value transformations to be aware of:
 *
 *   - `_seopress_robots_index` stores the string `'yes'` to mean "noindex this URL"
 *     (the field's verbose name is "Do not display this page in search engine results
 *     and XML sitemaps"). Same convention for `_seopress_robots_follow`. We map both
 *     to Statute SEO booleans.
 *   - `_seopress_analysis_target_kw` is a comma-separated keyword list, not an array.
 *   - `_seopress_robots_primary_cat` holds a term ID. We mirror Rank Math's pattern
 *     and write it to `_statute_seo_primary_term_category`.
 *
 * @since 1.0.0 Slashes copied values so backslashes survive the save.
 */
class SEOPressMigrationService {

    /**
     * SEOPress post meta key => Statute SEO post meta key.
     *
     * Keys with non-trivial value transformations (keywords, robots, primary_cat) are
     * processed manually in {@see migrate_single_post()}.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    private static array $post_meta_map = array(
        '_seopress_titles_title'         => '_statute_seo_title',
        '_seopress_titles_desc'          => '_statute_seo_meta_description',
        '_seopress_robots_canonical'     => '_statute_seo_canonical_url',
        '_seopress_social_fb_title'      => '_statute_seo_facebook_title',
        '_seopress_social_fb_desc'       => '_statute_seo_facebook_description',
        '_seopress_social_fb_img'        => '_statute_seo_facebook_image',
        '_seopress_social_twitter_title' => '_statute_seo_twitter_title',
        '_seopress_social_twitter_desc'  => '_statute_seo_twitter_description',
        '_seopress_social_twitter_img'   => '_statute_seo_twitter_image',
    );

    /**
     * SEOPress term meta key => Statute SEO term meta key.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    private static array $term_meta_map = array(
        '_seopress_titles_title'     => '_statute_seo_title',
        '_seopress_titles_desc'      => '_statute_seo_meta_description',
        '_seopress_robots_canonical' => '_statute_seo_canonical_url',
    );

    /**
     * Phase 1: Migrate plugin-level settings from SEOPress options.
     *
     * @since 1.0.0
     *
     * @return int Number of settings written.
     */
    public static function migrate_settings(): int {
        $titles_opt   = get_option( 'seopress_titles_option_name', array() );
        $social_opt   = get_option( 'seopress_social_option_name', array() );
        $advanced_opt = get_option( 'seopress_advanced_option_name', array() );
        $sitemap_opt  = get_option( 'seopress_xml_sitemap_option_name', array() );

        if ( ! is_array( $titles_opt ) ) {
            $titles_opt = array();
        }
        if ( ! is_array( $social_opt ) ) {
            $social_opt = array();
        }
        if ( ! is_array( $advanced_opt ) ) {
            $advanced_opt = array();
        }
        if ( ! is_array( $sitemap_opt ) ) {
            $sitemap_opt = array();
        }

        $entries = array();

        $entries[] = SettingsMigrator::entry( 'titles', 'title_separator', $titles_opt['seopress_titles_sep'] ?? '' );
        $entries[] = SettingsMigrator::entry( 'titles', 'homepage_title', $titles_opt['seopress_titles_home_site_title'] ?? '', true );
        $entries[] = SettingsMigrator::entry( 'titles', 'homepage_description', $titles_opt['seopress_titles_home_site_desc'] ?? '', true );

        $single_titles = $titles_opt['seopress_titles_single_titles'] ?? array();
        if ( is_array( $single_titles ) ) {
            $entries[] = SettingsMigrator::entry( 'titles', 'post_title_template', $single_titles['post']['title'] ?? '', true );
            $entries[] = SettingsMigrator::entry( 'titles', 'post_description_template', $single_titles['post']['description'] ?? '', true );
            $entries[] = SettingsMigrator::entry( 'titles', 'page_title_template', $single_titles['page']['title'] ?? '', true );
            $entries[] = SettingsMigrator::entry( 'titles', 'page_description_template', $single_titles['page']['description'] ?? '', true );
        }

        $entries[] = SettingsMigrator::entry( 'titles', 'twitter_card_type', self::twitter_card_type( $social_opt ) );

        $entries[] = SettingsMigrator::entry( 'social', 'default_og_image', $social_opt['seopress_social_facebook_og_default_img'] ?? '' );
        $entries[] = SettingsMigrator::entry( 'social', 'homepage_og_title', $social_opt['seopress_social_facebook_og_title'] ?? '', true );
        $entries[] = SettingsMigrator::entry( 'social', 'homepage_og_description', $social_opt['seopress_social_facebook_og_desc'] ?? '', true );
        $entries[] = SettingsMigrator::entry( 'social', 'facebook_url', $social_opt['seopress_social_accounts_facebook'] ?? '' );
        $entries[] = SettingsMigrator::entry( 'social', 'twitter_username', SettingsMigrator::strip_twitter_handle( $social_opt['seopress_social_accounts_twitter'] ?? '' ) );

        $entries[] = SettingsMigrator::entry( 'general', 'google_verify', $advanced_opt['seopress_advanced_advanced_google'] ?? '' );
        $entries[] = SettingsMigrator::entry( 'general', 'bing_verify', $advanced_opt['seopress_advanced_advanced_bing'] ?? '' );
        $entries[] = SettingsMigrator::entry( 'general', 'yandex_verify', $advanced_opt['seopress_advanced_advanced_yandex'] ?? '' );
        $entries[] = SettingsMigrator::entry( 'general', 'pinterest_verify', $advanced_opt['seopress_advanced_advanced_pinterest'] ?? '' );

        if ( isset( $sitemap_opt['seopress_xml_sitemap_general_enable'] ) ) {
            // SEOPress stores "1" when enabled.
            $entries[] = SettingsMigrator::entry( 'sitemap', 'enabled', '1' === (string) $sitemap_opt['seopress_xml_sitemap_general_enable'] );
        }

        return SettingsMigrator::apply( 'seopress', $entries );
    }

    /**
     * Phase 2: Migrate SEOPress post meta.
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
                '_seopress_analysis_target_kw',
                '_seopress_robots_index',
                '_seopress_robots_follow',
                '_seopress_robots_primary_cat',
            )
        );
        $placeholders = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
        $query        = "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ($placeholders)";
        $ids          = $wpdb->get_col( $wpdb->prepare( $query, $keys ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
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
     * Migrate one post's SEOPress meta to Statute SEO meta.
     *
     * @since 1.0.0 Slashes copied values so backslashes survive the save.
     *
     * @param int $post_id Post ID.
     *
     * @return bool
     */
    private static function migrate_single_post( int $post_id ): bool {
        $title = (string) get_post_meta( $post_id, '_seopress_titles_title', true );
        $desc  = (string) get_post_meta( $post_id, '_seopress_titles_desc', true );
        update_post_meta( $post_id, '_statute_seo_migrated_from', 'seopress' );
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
            update_post_meta( $post_id, $dest_key, wp_slash( $value ) );
            $wrote = true;
        }

        $keywords = get_post_meta( $post_id, '_seopress_analysis_target_kw', true );
        if ( is_string( $keywords ) && '' !== $keywords && '' === (string) get_post_meta( $post_id, '_statute_seo_focus_keywords', true ) ) {
            $arr = array_values( array_filter( array_map( 'trim', explode( ',', $keywords ) ) ) );
            if ( ! empty( $arr ) ) {
                update_post_meta( $post_id, '_statute_seo_focus_keywords', wp_slash( array_slice( $arr, 0, 5 ) ) );
                $wrote = true;
            }
        }

        $flags = array();
        if ( 'yes' === (string) get_post_meta( $post_id, '_seopress_robots_index', true ) ) {
            $flags[] = 'noindex';
        }
        if ( 'yes' === (string) get_post_meta( $post_id, '_seopress_robots_follow', true ) ) {
            $flags[] = 'nofollow';
        }
        $robots = RobotsDirectives::normalize( get_post_meta( $post_id, RobotsDirectives::META_KEY, true ) );
        $merged = RobotsDirectives::merge( $robots, $flags );
        if ( $merged !== $robots ) {
            update_post_meta( $post_id, RobotsDirectives::META_KEY, $merged );
            $wrote = true;
        }

        $primary = get_post_meta( $post_id, '_seopress_robots_primary_cat', true );
        if ( is_numeric( $primary ) && (int) $primary > 0 ) {
            if ( '' === (string) get_post_meta( $post_id, '_statute_seo_primary_term_category', true ) ) {
                update_post_meta( $post_id, '_statute_seo_primary_term_category', (int) $primary );
                $wrote = true;
            }
        }

        return $wrote;
    }

    /**
     * Phase 3: Migrate SEOPress term meta.
     *
     * @since 1.0.0 Slashes copied values so backslashes survive the save.
     *
     * @return array{migrated: int, total: int}
     */
    public static function migrate_term_meta(): array {
        global $wpdb;

        $keys         = array_merge( array_keys( self::$term_meta_map ), array( '_seopress_robots_index' ) );
        $placeholders = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
        $query        = "SELECT term_id, meta_key, meta_value FROM {$wpdb->termmeta} WHERE meta_key IN ($placeholders)";
        $rows         = $wpdb->get_results( $wpdb->prepare( $query, $keys ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        if ( empty( $rows ) ) {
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
            $wrote = false;
            foreach ( self::$term_meta_map as $src_key => $dest_key ) {
                if ( ! isset( $meta[ $src_key ] ) ) {
                    continue;
                }
                $value = $meta[ $src_key ];
                if ( '' === (string) $value ) {
                    continue;
                }
                if ( '' !== (string) get_term_meta( $term_id, $dest_key, true ) ) {
                    continue;
                }
                update_term_meta( $term_id, $dest_key, wp_slash( $value ) );
                $wrote = true;
            }
            if ( isset( $meta['_seopress_robots_index'] ) && 'yes' === (string) $meta['_seopress_robots_index'] ) {
                $robots = RobotsDirectives::normalize( get_term_meta( $term_id, RobotsDirectives::META_KEY, true ) );
                $merged = RobotsDirectives::merge( $robots, array( 'noindex' ) );
                if ( $merged !== $robots ) {
                    update_term_meta( $term_id, RobotsDirectives::META_KEY, $merged );
                    $wrote = true;
                }
            }
            if ( $wrote ) {
                ++$migrated;
            }
        }
        return array(
            'migrated' => $migrated,
            'total'    => $total,
        );
    }

    /**
     * Resolve SEOPress's Twitter card type (`seopress_social_twitter_card_summary_large_image` flag).
     *
     * @since 1.0.0
     *
     * @param array<string, mixed> $social Social option payload.
     *
     * @return string Either `summary_large_image`, `summary`, or `''` when unset.
     */
    private static function twitter_card_type( array $social ): string {
        if ( isset( $social['seopress_social_twitter_card_summary_large_image'] ) && '1' === (string) $social['seopress_social_twitter_card_summary_large_image'] ) {
            return 'summary_large_image';
        }
        if ( isset( $social['seopress_social_twitter_card'] ) && '1' === (string) $social['seopress_social_twitter_card'] ) {
            return 'summary';
        }
        return '';
    }
}
