<?php
/**
 * AioseoMigrationService — import data from All in One SEO into Statute SEO.
 *
 * @package StatuteSeo\Services
 * @since   1.0.0
 */

namespace StatuteSeo\Services;

/**
 * Multi-phase All in One SEO migration.
 *
 * AIOSEO is unusual in that its data lives in two places, and the split is version-
 * dependent. AIOSEO Pro and recent Lite installs write `_aioseo_*` postmeta. Older
 * Lite installs (and several large templates) only populate the dedicated
 * `{$wpdb->prefix}aioseo_posts` table; postmeta is empty on those sites. We query
 * postmeta first, then the table, and merge values per post so neither source is
 * lost. The table query is guarded so this service is a no-op on sites that never
 * activated AIOSEO.
 *
 * Plugin-level settings live in a single JSON-encoded `aioseo_options` option with
 * deeply-nested paths like `searchAppearance.global.separator`. {@see SettingsMigrator::dig()}
 * resolves them.
 *
 * @since 1.0.0
 */
class AioseoMigrationService {

    /**
     * AIOSEO post meta key => Statute SEO post meta key.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    private static array $post_meta_map = array(
        '_aioseo_title'                    => '_statute_seo_title',
        '_aioseo_description'              => '_statute_seo_meta_description',
        '_aioseo_keywords'                 => '_statute_seo_focus_keywords',
        '_aioseo_canonical_url'            => '_statute_seo_canonical_url',
        '_aioseo_og_title'                 => '_statute_seo_facebook_title',
        '_aioseo_og_description'           => '_statute_seo_facebook_description',
        '_aioseo_og_image_custom_url'      => '_statute_seo_facebook_image',
        '_aioseo_twitter_title'            => '_statute_seo_twitter_title',
        '_aioseo_twitter_description'      => '_statute_seo_twitter_description',
        '_aioseo_twitter_image_custom_url' => '_statute_seo_twitter_image',
    );

    /**
     * AIOSEO table column => Statute SEO post meta key.
     *
     * @since 1.0.0
     *
     * @var array<string, string>
     */
    private static array $table_column_map = array(
        'title'                    => '_statute_seo_title',
        'description'              => '_statute_seo_meta_description',
        'canonical_url'            => '_statute_seo_canonical_url',
        'og_title'                 => '_statute_seo_facebook_title',
        'og_description'           => '_statute_seo_facebook_description',
        'og_image_custom_url'      => '_statute_seo_facebook_image',
        'twitter_title'            => '_statute_seo_twitter_title',
        'twitter_description'      => '_statute_seo_twitter_description',
        'twitter_image_custom_url' => '_statute_seo_twitter_image',
    );

    /**
     * Phase 1: Migrate plugin-level settings from `aioseo_options`.
     *
     * @since 1.0.0
     *
     * @return int Number of settings written.
     */
    public static function migrate_settings(): int {
        $options = self::decode_options();
        if ( empty( $options ) ) {
            return 0;
        }

        $entries = array();

        $entries[] = SettingsMigrator::entry( 'titles', 'title_separator', SettingsMigrator::dig( $options, 'searchAppearance.global.separator' ) );
        $entries[] = SettingsMigrator::entry( 'titles', 'homepage_title', SettingsMigrator::dig( $options, 'searchAppearance.global.siteTitle' ), true );
        $entries[] = SettingsMigrator::entry( 'titles', 'homepage_description', SettingsMigrator::dig( $options, 'searchAppearance.global.metaDescription' ), true );
        $entries[] = SettingsMigrator::entry( 'titles', 'post_title_template', SettingsMigrator::dig( $options, 'searchAppearance.postTypes.post.title' ), true );
        $entries[] = SettingsMigrator::entry( 'titles', 'post_description_template', SettingsMigrator::dig( $options, 'searchAppearance.postTypes.post.metaDescription' ), true );
        $entries[] = SettingsMigrator::entry( 'titles', 'page_title_template', SettingsMigrator::dig( $options, 'searchAppearance.postTypes.page.title' ), true );
        $entries[] = SettingsMigrator::entry( 'titles', 'page_description_template', SettingsMigrator::dig( $options, 'searchAppearance.postTypes.page.metaDescription' ), true );
        $entries[] = SettingsMigrator::entry( 'titles', 'twitter_card_type', SettingsMigrator::dig( $options, 'social.twitter.general.defaultCardType' ) );

        $entries[] = SettingsMigrator::entry( 'social', 'default_og_image', SettingsMigrator::dig( $options, 'social.facebook.general.defaultImagePosts' ) );
        $entries[] = SettingsMigrator::entry( 'social', 'homepage_og_title', SettingsMigrator::dig( $options, 'social.facebook.homePage.title' ), true );
        $entries[] = SettingsMigrator::entry( 'social', 'homepage_og_description', SettingsMigrator::dig( $options, 'social.facebook.homePage.description' ), true );
        $entries[] = SettingsMigrator::entry( 'social', 'facebook_url', SettingsMigrator::dig( $options, 'social.profiles.urls.facebookPageUrl' ) );
        $entries[] = SettingsMigrator::entry( 'social', 'twitter_username', SettingsMigrator::strip_twitter_handle( SettingsMigrator::dig( $options, 'social.profiles.urls.twitterUrl' ) ) );

        $entries[] = SettingsMigrator::entry( 'general', 'google_verify', SettingsMigrator::dig( $options, 'webmasterTools.google' ) );
        $entries[] = SettingsMigrator::entry( 'general', 'bing_verify', SettingsMigrator::dig( $options, 'webmasterTools.bing' ) );
        $entries[] = SettingsMigrator::entry( 'general', 'yandex_verify', SettingsMigrator::dig( $options, 'webmasterTools.yandex' ) );
        $entries[] = SettingsMigrator::entry( 'general', 'baidu_verify', SettingsMigrator::dig( $options, 'webmasterTools.baidu' ) );
        $entries[] = SettingsMigrator::entry( 'general', 'pinterest_verify', SettingsMigrator::dig( $options, 'webmasterTools.pinterest' ) );

        $items_per_index = SettingsMigrator::dig( $options, 'sitemap.general.linksPerIndex' );
        if ( is_numeric( $items_per_index ) ) {
            $entries[] = SettingsMigrator::entry( 'sitemap', 'items_per_page', (int) $items_per_index );
        }

        return SettingsMigrator::apply( 'aio', $entries );
    }

    /**
     * Phase 2: Migrate per-post AIOSEO data (postmeta + `aioseo_posts` table).
     *
     * @since 1.0.0
     *
     * @return array{migrated: int, total: int}
     */
    public static function migrate_content_meta(): array {
        global $wpdb;

        $meta_ids = self::collect_post_ids_from_meta();
        $row_ids  = self::collect_post_ids_from_table();
        $all_ids  = array_values( array_unique( array_merge( $meta_ids, $row_ids ), SORT_NUMERIC ) );
        $total    = count( $all_ids );
        $migrated = 0;

        $table_rows_by_post = self::fetch_table_rows( $all_ids );

        foreach ( $all_ids as $post_id ) {
            $row   = $table_rows_by_post[ $post_id ] ?? null;
            $wrote = self::migrate_single_post( (int) $post_id, $row );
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
     * Phase 3: AIOSEO term meta (Pro stores it in `wp_termmeta` with `_aioseo_*` keys).
     *
     * Lite does not write term meta, so this phase is often empty.
     *
     * @since 1.0.0
     *
     * @return array{migrated: int, total: int}
     */
    public static function migrate_term_meta(): array {
        global $wpdb;

        $term_map     = array(
            '_aioseo_title'               => '_statute_seo_title',
            '_aioseo_description'         => '_statute_seo_meta_description',
            '_aioseo_canonical_url'       => '_statute_seo_canonical_url',
            '_aioseo_og_title'            => '_statute_seo_facebook_title',
            '_aioseo_og_description'      => '_statute_seo_facebook_description',
            '_aioseo_twitter_title'       => '_statute_seo_twitter_title',
            '_aioseo_twitter_description' => '_statute_seo_twitter_description',
        );
        $keys         = array_keys( $term_map );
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
            foreach ( $term_map as $src => $dest ) {
                if ( ! isset( $meta[ $src ] ) ) {
                    continue;
                }
                $value = $meta[ $src ];
                if ( '' === (string) $value ) {
                    continue;
                }
                if ( '' !== (string) get_term_meta( $term_id, $dest, true ) ) {
                    continue;
                }
                update_term_meta( $term_id, $dest, $value );
                $wrote = true;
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
     * Apply data for one post, merging postmeta and `aioseo_posts` table values.
     *
     * @since 1.0.0
     *
     * @param int        $post_id  Post ID.
     * @param array|null $table_row Row from `aioseo_posts`, keyed by column name. Null when absent.
     *
     * @return bool True when at least one Statute SEO meta value was written.
     */
    private static function migrate_single_post( int $post_id, $table_row ): bool {
        $title = (string) get_post_meta( $post_id, '_aioseo_title', true );
        $desc  = (string) get_post_meta( $post_id, '_aioseo_description', true );
        if ( '' === $title && is_array( $table_row ) && ! empty( $table_row['title'] ) ) {
            $title = (string) $table_row['title'];
        }
        if ( '' === $desc && is_array( $table_row ) && ! empty( $table_row['description'] ) ) {
            $desc = (string) $table_row['description'];
        }
        update_post_meta( $post_id, '_statute_seo_migrated_from', 'aio' );
        update_post_meta( $post_id, '_statute_seo_original_title', $title );
        update_post_meta( $post_id, '_statute_seo_original_description', $desc );

        $wrote = false;

        // Postmeta path.
        foreach ( self::$post_meta_map as $src_key => $dest_key ) {
            $value = get_post_meta( $post_id, $src_key, true );
            if ( SettingsMigrator::is_blank( $value ) ) {
                continue;
            }
            if ( '' !== (string) get_post_meta( $post_id, $dest_key, true ) ) {
                continue;
            }
            if ( '_aioseo_keywords' === $src_key ) {
                $arr = self::parse_keywords( $value );
                if ( ! empty( $arr ) ) {
                    update_post_meta( $post_id, $dest_key, array_slice( $arr, 0, 5 ) );
                    $wrote = true;
                }
                continue;
            }
            update_post_meta( $post_id, $dest_key, $value );
            $wrote = true;
        }

        // Table path — only fill keys we haven't written yet.
        if ( is_array( $table_row ) ) {
            foreach ( self::$table_column_map as $column => $dest_key ) {
                $value = $table_row[ $column ] ?? null;
                if ( SettingsMigrator::is_blank( $value ) ) {
                    continue;
                }
                if ( '' !== (string) get_post_meta( $post_id, $dest_key, true ) ) {
                    continue;
                }
                update_post_meta( $post_id, $dest_key, $value );
                $wrote = true;
            }

            $focus = self::parse_keyphrases( $table_row['keyphrases'] ?? null );
            if ( empty( $focus ) ) {
                $focus = self::parse_keywords( $table_row['keywords'] ?? null );
            }
            if ( ! empty( $focus ) && '' === (string) get_post_meta( $post_id, '_statute_seo_focus_keywords', true ) ) {
                update_post_meta( $post_id, '_statute_seo_focus_keywords', array_slice( $focus, 0, 5 ) );
                $wrote = true;
            }

            if ( ! empty( $table_row['robots_noindex'] ) && '' === (string) get_post_meta( $post_id, '_statute_seo_robots_noindex', true ) ) {
                update_post_meta( $post_id, '_statute_seo_robots_noindex', true );
                $wrote = true;
            }
            if ( ! empty( $table_row['robots_nofollow'] ) && '' === (string) get_post_meta( $post_id, '_statute_seo_robots_nofollow', true ) ) {
                update_post_meta( $post_id, '_statute_seo_robots_nofollow', true );
                $wrote = true;
            }
            if ( ! empty( $table_row['pillar_content'] ) && '' === (string) get_post_meta( $post_id, '_statute_seo_pillar_content', true ) ) {
                update_post_meta( $post_id, '_statute_seo_pillar_content', true );
                $wrote = true;
            }
        }

        return $wrote;
    }

    /**
     * Collect post IDs that carry any mapped `_aioseo_*` postmeta key.
     *
     * @since 1.0.0
     *
     * @return int[] List of post IDs (may be empty).
     */
    private static function collect_post_ids_from_meta(): array {
        global $wpdb;

        $keys         = array_keys( self::$post_meta_map );
        $placeholders = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
        $query        = "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ($placeholders)";
        $ids          = $wpdb->get_col( $wpdb->prepare( $query, $keys ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
        return array_map( 'intval', array_filter( (array) $ids ) );
    }

    /**
     * Collect post IDs from the `aioseo_posts` table when it exists.
     *
     * @since 1.0.0
     *
     * @return int[] List of post IDs (may be empty).
     */
    private static function collect_post_ids_from_table(): array {
        global $wpdb;

        if ( ! self::table_exists() ) {
            return array();
        }
        $table = $wpdb->prefix . 'aioseo_posts';
        $ids   = $wpdb->get_col( "SELECT DISTINCT post_id FROM `{$table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.DirectDatabaseQuery
        return array_map( 'intval', array_filter( (array) $ids ) );
    }

    /**
     * Fetch full rows from the `aioseo_posts` table for the given post IDs.
     *
     * @since 1.0.0
     *
     * @param int[] $post_ids Post IDs to fetch (deduplicated).
     *
     * @return array<int, array<string, mixed>> Map of post_id => row, keyed by column name.
     */
    private static function fetch_table_rows( array $post_ids ): array {
        global $wpdb;

        if ( empty( $post_ids ) || ! self::table_exists() ) {
            return array();
        }
        $table        = $wpdb->prefix . 'aioseo_posts';
        $placeholders = implode( ',', array_fill( 0, count( $post_ids ), '%d' ) );
        $sql          = "SELECT * FROM `{$table}` WHERE post_id IN ($placeholders)"; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- table name fixed prefix; $placeholders built locally from %d.
        $rows         = $wpdb->get_results( $wpdb->prepare( $sql, $post_ids ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery,WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        $by_id        = array();
        foreach ( (array) $rows as $row ) {
            $pid           = (int) ( $row['post_id'] ?? 0 );
            $by_id[ $pid ] = $row;
        }
        return $by_id;
    }

    /**
     * Request-scoped cache for the table existence check.
     *
     * `SHOW TABLES LIKE` is cheap but the result is invariant within a request,
     * and the table existence is queried from at least two call sites per
     * migration run. Caching avoids the round-trip on every call.
     *
     * @since 1.0.0
     *
     * @var bool|null
     */
    private static ?bool $table_exists_cache = null;

    /**
     * Check whether the AIOSEO posts table is present.
     *
     * @since 1.0.0
     *
     * @return bool
     */
    private static function table_exists(): bool {
        if ( null !== self::$table_exists_cache ) {
            return self::$table_exists_cache;
        }

        global $wpdb;

        $table                    = $wpdb->prefix . 'aioseo_posts';
        $found                    = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) );
        self::$table_exists_cache = is_string( $found ) && $found === $table;
        return self::$table_exists_cache;
    }

    /**
     * Decode the `aioseo_options` option which may be stored as JSON string or array.
     *
     * @since 1.0.0
     *
     * @return array<string, mixed> Decoded options, or empty array when missing/invalid.
     */
    private static function decode_options(): array {
        $raw = get_option( 'aioseo_options', '' );
        if ( is_string( $raw ) && '' !== $raw ) {
            $decoded = json_decode( $raw, true );
            return is_array( $decoded ) ? $decoded : array();
        }
        if ( is_array( $raw ) ) {
            return $raw;
        }
        return array();
    }

    /**
     * Extract focus + additional keyphrases from AIOSEO's `keyphrases` JSON.
     *
     * @since 1.0.0
     *
     * @param mixed $raw Raw value (JSON string, array, or null).
     *
     * @return string[] Flat list of keyphrases.
     */
    private static function parse_keyphrases( $raw ): array {
        $data = self::maybe_decode_json( $raw );
        if ( ! is_array( $data ) ) {
            return array();
        }
        $out = array();
        if ( isset( $data['focus']['keyphrase'] ) && '' !== (string) $data['focus']['keyphrase'] ) {
            $out[] = (string) $data['focus']['keyphrase'];
        }
        if ( isset( $data['additional'] ) && is_array( $data['additional'] ) ) {
            foreach ( $data['additional'] as $item ) {
                if ( isset( $item['keyphrase'] ) && '' !== (string) $item['keyphrase'] ) {
                    $out[] = (string) $item['keyphrase'];
                }
            }
        }
        return $out;
    }

    /**
     * Parse a keywords field that may be a JSON array, comma-separated string, or array.
     *
     * @since 1.0.0
     *
     * @param mixed $raw Raw value.
     *
     * @return string[]
     */
    private static function parse_keywords( $raw ): array {
        if ( is_array( $raw ) ) {
            $out = array();
            foreach ( $raw as $item ) {
                if ( is_array( $item ) && isset( $item['label'] ) ) {
                    $out[] = (string) $item['label'];
                } elseif ( is_array( $item ) && isset( $item['value'] ) ) {
                    $out[] = (string) $item['value'];
                } elseif ( is_scalar( $item ) ) {
                    $out[] = (string) $item;
                }
            }
            return array_values( array_filter( array_map( 'trim', $out ) ) );
        }
        $decoded = self::maybe_decode_json( $raw );
        if ( is_array( $decoded ) ) {
            return self::parse_keywords( $decoded );
        }
        if ( is_string( $raw ) && '' !== $raw ) {
            return array_values( array_filter( array_map( 'trim', explode( ',', $raw ) ) ) );
        }
        return array();
    }

    /**
     * Decode a JSON string when possible, otherwise return the input unchanged.
     *
     * @since 1.0.0
     *
     * @param mixed $raw Value that may be a JSON-encoded string.
     *
     * @return mixed
     */
    private static function maybe_decode_json( $raw ) {
        if ( is_string( $raw ) && '' !== $raw ) {
            $decoded = json_decode( $raw, true );
            return ( JSON_ERROR_NONE === json_last_error() ) ? $decoded : $raw;
        }
        return $raw;
    }
}
