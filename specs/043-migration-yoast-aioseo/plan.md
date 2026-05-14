# 043 — Extended Migration — Architecture Plan

## 1. Technical Decisions

| Decision | Choice | Rationale |
|----------|--------|-----------|
| Architecture | Extend existing `MigrationService` + add `SEOPressMigrationService` | Follows Rank Math/SureRank pattern of dedicated service per plugin |
| Background processing | Reuse `MigratePluginDataJob` | Already handles batched post migration |
| AIOSEO data source | Query both `postmeta` AND `aioseo_posts` table | AIOSEO stores data in both locations |
| Overwrite policy | Skip fields that already have Statute data | Prevents data loss on re-migration |
| Term migration | New `migrate_terms()` method | Yoast and SEOPress store term meta |

## 2. File Changes

### 2.1 Modified Files

#### `src/PHP/Services/MigrationService.php`

**Changes:**

1. **Fix AIOSEO meta key mapping** — Current mapping uses incorrect keys (`_aio_seo_title`). Update to actual keys (`_aioseo_title`, `_aioseo_description`).

2. **Add SEOPress to `detect_installed_plugins()`:**
```php
'wp-seopress/seopress.php' => [
    'name' => 'SEOPress',
    'key'  => 'seopress',
],
```

3. **Expand `get_meta_mapping()` with full mappings:**

For each plugin, the mapping expands from 3 fields to 12-16 fields covering title, description, keywords, canonical, OG, Twitter, robots, and primary category.

4. **Update `migrate_post()` to handle new fields:**
   - Social meta: `_statute_seo_og_title`, `_statute_seo_og_description`, `_statute_seo_og_image`, `_statute_seo_twitter_title`, `_statute_seo_twitter_description`, `_statute_seo_twitter_image`
   - Canonical: `_statute_seo_canonical_url`
   - Robots: `_statute_seo_robots_noindex`, `_statute_seo_robots_nofollow`
   - Primary category: `_statute_seo_primary_category`
   - Pillar/Cornerstone: `_statute_seo_is_pillar`

5. **Add `migrate_terms()` for taxonomy meta:**
```php
public static function migrate_terms( string $plugin_key ): int {
    $mapping = self::get_term_meta_mapping( $plugin_key );
    // Query wp_termmeta for source keys
    // Map to Statute keys, skip non-empty
    // Return count
}
```

6. **Add SEOPress-specific keyword parsing:**
```php
// SEOPress stores as comma-separated: "keyword1, keyword2"
// Convert to array: ['keyword1', 'keyword2']
```

7. **Add AIOSEO-specific keyword parsing:**
```php
// AIOSEO stores as JSON: [{"keyphrase":"keyword","score":50}]
// Extract keyphrases to array: ['keyword']
```

### 2.2 New Files

#### `src/PHP/Services/SEOPressMigrationService.php`

Dedicated service following the `RankMathMigrationService` pattern for complex SEOPress-specific logic:

- Handles SEOPress robots meta inversion (`'yes'` = noindex, which is opposite to Yoast's `1` = noindex)
- Handles SEOPress primary category (stored as term ID)
- Handles SEOPress redirect entries (if any exist in `_seopress_redirections_*` meta)

#### `src/PHP/Services/AioseoMigrationService.php`

Dedicated service for AIOSEO's custom table queries:

- Query `{$wpdb->prefix}aioseo_posts` table for posts not yet in `postmeta`
- Handle AIOSEO's JSON-encoded keyword format
- Handle AIOSEO's robots meta stored as JSON bitfield

### 2.3 Updated REST

#### `src/PHP/REST/MigrationController.php`

Update response to include term and settings migration counts:
```json
{
  "success": true,
  "posts_migrated": 150,
  "terms_migrated": 25,
  "settings_migrated": 18,
  "plugin": "SEOPress"
}
```

Add `migrate_settings` and `migrate_data` boolean params to the import endpoint (both default `true`).

#### `src/PHP/Services/SettingsMigrator.php`

New class responsible for migrating plugin-level settings (title templates, social, webmaster verification, sitemap config):

```php
class SettingsMigrator {
    /**
     * Migrate settings from a competitor plugin.
     *
     * @param string $plugin_key e.g. 'yoast', 'aio', 'seopress', 'rankmath', 'surerank'
     * @return array ['migrated' => int, 'skipped' => int, 'details' => [...]]
     */
    public static function migrate( string $plugin_key ): array {
        $mapping = self::get_settings_mapping( $plugin_key );
        $migrated = 0;
        foreach ( $mapping as $entry ) {
            $source_value = self::read_source( $plugin_key, $entry );
            if ( empty( $source_value ) ) continue;

            // Convert template variables
            $source_value = TemplateVariableConverter::convert( $source_value, $plugin_key );

            // Skip if Statute already has a value
            $current = Settings::get( $entry['target_group'], $entry['target_key'] );
            if ( ! empty( $current ) ) continue;

            Settings::set( $entry['target_group'], $entry['target_key'], $source_value );
            $migrated++;
        }
        return [ 'migrated' => $migrated ];
    }
}
```

#### `src/PHP/Services/TemplateVariableConverter.php`

Converts competitor title template variables to Statute format:

```php
class TemplateVariableConverter {
    private static array $yoast_map = [
        '%%title%%'         => '%title%',
        '%%sitename%%'      => '%sitename%',
        '%%sep%%'           => '%sep%',
        '%%page%%'          => '%page%',
        '%%sitedesc%%'      => '%tagline%',
        '%%category%%'      => '%category%',
        '%%tag%%'           => '%tag%',
        '%%excerpt%%'       => '%excerpt%',
        '%%date%%'          => '%date%',
        '%%modified%%'      => '%modified%',
        '%%name%%'          => '%author%',
        '%%searchphrase%%'  => '%search_query%',
        '%%pt_single%%'     => '%post_type%',
        '%%pt_plural%%'     => '%post_type%',
        '%%primary_category%%' => '%primary_category%',
    ];

    private static array $seopress_map = [
        '%%sitetitle%%'     => '%sitename%',
        '%%tagline%%'       => '%tagline%',
        '%%post_title%%'    => '%title%',
        '%%sep%%'           => '%sep%',
        '%%post_excerpt%%'  => '%excerpt%',
        '%%post_date%%'     => '%date%',
        '%%post_modified_date%%' => '%modified%',
        '%%post_author%%'   => '%author%',
        '%%search_keywords%%' => '%search_query%',
        '%%currentday%%'    => '%date%',
        '%%currentmonth%%'  => '%date%',
        '%%currentyear%%'   => '%date%',
        '%%_category_title%%' => '%term_title%',
    ];

    private static array $rankmath_map = [
        '%title%'     => '%title%',       // Same format
        '%sitename%'  => '%sitename%',    // Same format
        '%sep%'       => '%sep%',
        '%excerpt%'   => '%excerpt%',
        '%date%'      => '%date%',
        '%modified%'  => '%modified%',
        '%name%'      => '%author%',
        '%search_query%' => '%search_query%',
    ];

    public static function convert( string $template, string $plugin_key ): string {
        $map = match ( $plugin_key ) {
            'yoast'    => self::$yoast_map,
            'seopress' => self::$seopress_map,
            'rankmath' => self::$rankmath_map,
            default    => [],
        };
        return strtr( $template, $map );
    }
}
```

## 3. Complete Meta Mapping Table

### Post Meta

```php
private static function get_meta_mapping( string $plugin_key ): ?array {
    $map = [
        'yoast' => [
            'title'              => '_yoast_wpseo_title',
            'description'        => '_yoast_wpseo_metadesc',
            'keywords'           => '_yoast_wpseo_focuskw',
            'canonical'          => '_yoast_wpseo_canonical',
            'og_title'           => '_yoast_wpseo_opengraph-title',
            'og_description'     => '_yoast_wpseo_opengraph-description',
            'og_image'           => '_yoast_wpseo_opengraph-image',
            'twitter_title'      => '_yoast_wpseo_twitter-title',
            'twitter_description'=> '_yoast_wpseo_twitter-description',
            'twitter_image'      => '_yoast_wpseo_twitter-image',
            'noindex'            => '_yoast_wpseo_meta-robots-noindex',
            'nofollow'           => '_yoast_wpseo_meta-robots-nofollow',
            'primary_category'   => '_yoast_wpseo_primary_category',
            'is_pillar'          => '_yoast_wpseo_is_cornerstone',
        ],
        'aio' => [
            'title'              => '_aioseo_title',
            'description'        => '_aioseo_description',
            'keywords'           => '_aioseo_keywords',
            'og_title'           => '_aioseo_og_title',
            'og_description'     => '_aioseo_og_description',
            'twitter_title'      => '_aioseo_twitter_title',
            'twitter_description'=> '_aioseo_twitter_description',
        ],
        'seopress' => [
            'title'              => '_seopress_titles_title',
            'description'        => '_seopress_titles_desc',
            'keywords'           => '_seopress_analysis_target_kw',
            'canonical'          => '_seopress_robots_canonical',
            'og_title'           => '_seopress_social_fb_title',
            'og_description'     => '_seopress_social_fb_desc',
            'og_image'           => '_seopress_social_fb_img',
            'twitter_title'      => '_seopress_social_twitter_title',
            'twitter_description'=> '_seopress_social_twitter_desc',
            'twitter_image'      => '_seopress_social_twitter_img',
            'noindex'            => '_seopress_robots_index',
            'nofollow'           => '_seopress_robots_follow',
            'primary_category'   => '_seopress_robots_primary_cat',
        ],
    ];
    return $map[ $plugin_key ] ?? null;
}
```

### Term Meta (Yoast + SEOPress only)

```php
private static function get_term_meta_mapping( string $plugin_key ): ?array {
    $map = [
        'yoast' => [
            'title'       => 'wpseo_title',
            'description' => 'wpseo_desc',
            'canonical'   => 'wpseo_canonical',
            'noindex'     => 'wpseo_noindex',
        ],
        'seopress' => [
            'title'       => '_seopress_titles_title',
            'description' => '_seopress_titles_desc',
            'canonical'   => '_seopress_robots_canonical',
            'noindex'     => '_seopress_robots_index',
        ],
    ];
    return $map[ $plugin_key ] ?? null;
}
```

## 4. Testing Strategy

- **Unit:** Test each meta mapping produces correct Statute keys for sample data
- **Integration:** Import test fixtures (posts with competitor meta) and verify Statute meta values
- **Edge cases:** Empty values, already-migrated posts, missing source table (AIOSEO), corrupted JSON keywords
