# 043 — Extended Migration (Yoast, AIOSEO, SEOPress)

> **Priority:** P1
> **Effort:** Easy–Medium | **Est.:** 2–3 days
> **Status:** Not started

---

## 1. Problem

Statute SEO's `MigrationService` already supports Yoast and AIOSEO migration at a basic level (title + description + keywords), plus Rank Math and SureRank via dedicated services. However, the Yoast and AIOSEO mappings are incomplete — they don't migrate social meta, canonical URLs, robots directives, or focus keywords properly. SEOPress migration is entirely missing.

All competitors offer comprehensive 1-click migration from 4+ rival plugins in their free tier.

## 2. Goals

- Expand Yoast migration to include social meta (OG, Twitter), canonical URL, robots directives, primary category, cornerstone.
- Expand AIOSEO migration to include social meta, canonical URL, robots, and keywords from the AIOSEO posts table.
- Add SEOPress migration with full meta coverage.
- Migrate taxonomy (term) meta in addition to post meta.
- **Migrate plugin-level settings** (title templates, social defaults, sitemap config, webmaster verification codes, etc.) from all competitors — not just per-post data.
- Run migration as a background job (via existing `MigratePluginDataJob`) for large sites.
- Show progress and summary in the migration UI.

## 3. Meta Key Mappings (from source code analysis)

### 3.1 Yoast SEO → Statute SEO

Source: `wordpress-seo/inc/class-wpseo-meta.php` (prefix `_yoast_wpseo_`)

| Yoast Meta Key | Statute Meta Key | Notes |
|----------------|------------------|-------|
| `_yoast_wpseo_title` | `_statute_seo_title` | ✅ Already mapped |
| `_yoast_wpseo_metadesc` | `_statute_seo_meta_description` | ✅ Already mapped |
| `_yoast_wpseo_focuskw` | `_statute_seo_focus_keywords` | ✅ Already mapped (single → array) |
| `_yoast_wpseo_focuskw_text_input` | `_statute_seo_focus_keywords` | Additional keyword storage |
| `_yoast_wpseo_canonical` | `_statute_seo_canonical_url` | **NEW** |
| `_yoast_wpseo_meta-robots-noindex` | `_statute_seo_robots_noindex` | **NEW** — value `1` = noindex |
| `_yoast_wpseo_meta-robots-nofollow` | `_statute_seo_robots_nofollow` | **NEW** — value `1` = nofollow |
| `_yoast_wpseo_meta-robots-adv` | `_statute_seo_robots_advanced` | **NEW** — comma-separated directives |
| `_yoast_wpseo_opengraph-title` | `_statute_seo_og_title` | **NEW** |
| `_yoast_wpseo_opengraph-description` | `_statute_seo_og_description` | **NEW** |
| `_yoast_wpseo_opengraph-image` | `_statute_seo_og_image` | **NEW** |
| `_yoast_wpseo_twitter-title` | `_statute_seo_twitter_title` | **NEW** |
| `_yoast_wpseo_twitter-description` | `_statute_seo_twitter_description` | **NEW** |
| `_yoast_wpseo_twitter-image` | `_statute_seo_twitter_image` | **NEW** |
| `_yoast_wpseo_primary_category` | `_statute_seo_primary_category` | **NEW** |
| `_yoast_wpseo_is_cornerstone` | `_statute_seo_is_pillar` | **NEW** — flag for key content |

### 3.2 AIOSEO → Statute SEO

Source: `all-in-one-seo-pack/app/Common/Meta/MetaData.php`

| AIOSEO Meta Key | Statute Meta Key | Notes |
|-----------------|------------------|-------|
| `_aioseo_title` | `_statute_seo_title` | ✅ Exists but key was wrong (`_aio_seo_title`) |
| `_aioseo_description` | `_statute_seo_meta_description` | ✅ Exists but key was wrong |
| `_aioseo_keywords` | `_statute_seo_focus_keywords` | **NEW** — JSON array of `{keyphrase, score}` |
| `_aioseo_og_title` | `_statute_seo_og_title` | **NEW** |
| `_aioseo_og_description` | `_statute_seo_og_description` | **NEW** |
| `_aioseo_twitter_title` | `_statute_seo_twitter_title` | **NEW** |
| `_aioseo_twitter_description` | `_statute_seo_twitter_description` | **NEW** |

AIOSEO also stores data in its own `aioseo_posts` table. We need to query both post_meta and that table.

### 3.3 SEOPress → Statute SEO

Source: `wp-seopress/src/Actions/Admin/Importer/*.php`

| SEOPress Meta Key | Statute Meta Key | Notes |
|-------------------|------------------|-------|
| `_seopress_titles_title` | `_statute_seo_title` | |
| `_seopress_titles_desc` | `_statute_seo_meta_description` | |
| `_seopress_analysis_target_kw` | `_statute_seo_focus_keywords` | Comma-separated → array |
| `_seopress_social_fb_title` | `_statute_seo_og_title` | |
| `_seopress_social_fb_desc` | `_statute_seo_og_description` | |
| `_seopress_social_fb_img` | `_statute_seo_og_image` | URL string |
| `_seopress_social_twitter_title` | `_statute_seo_twitter_title` | |
| `_seopress_social_twitter_desc` | `_statute_seo_twitter_description` | |
| `_seopress_social_twitter_img` | `_statute_seo_twitter_image` | URL string |
| `_seopress_robots_canonical` | `_statute_seo_canonical_url` | |
| `_seopress_robots_index` | `_statute_seo_robots_noindex` | Value `yes` = noindex |
| `_seopress_robots_follow` | `_statute_seo_robots_nofollow` | Value `yes` = nofollow |
| `_seopress_robots_primary_cat` | `_statute_seo_primary_category` | Term ID |

## 4. Plugin Settings Migration (Option-Level)

In addition to per-post and per-term meta, competitors store plugin-wide settings in `wp_options`. These must be mapped to Statute SEO's `statute_seo_settings` schema.

### 4.1 Yoast Settings Options

Source options: `wpseo`, `wpseo_titles`, `wpseo_social`, `wpseo_taxonomy_meta`

| Yoast Option / Key | Statute Setting Group / Key | Notes |
|---------------------|---------------------------|-------|
| `wpseo_titles` → `separator` | `titles` → `title_separator` | Title separator character |
| `wpseo_titles` → `title-home-wpseo` | `titles` → `homepage_title` | Homepage title template |
| `wpseo_titles` → `metadesc-home-wpseo` | `titles` → `homepage_description` | Homepage meta description |
| `wpseo_titles` → `title-post` | `titles` → `post_title_template` | Post title template |
| `wpseo_titles` → `metadesc-post` | `titles` → `post_description_template` | Post desc template |
| `wpseo_titles` → `title-page` | `titles` → `page_title_template` | Page title template |
| `wpseo_titles` → `metadesc-page` | `titles` → `page_description_template` | Page desc template |
| `wpseo_titles` → `title-author-wpseo` | `titles` → `author_title_template` | Author archive |
| `wpseo_titles` → `noindex-author-wpseo` | `titles` → `author_noindex` | Noindex authors |
| `wpseo_titles` → `disable-date` | `titles` → `date_archive_disabled` | Disable date archives |
| `wpseo_social` → `og_default_image` | `social` → `default_og_image` | Fallback OG image |
| `wpseo_social` → `og_frontpage_title` | `social` → `homepage_og_title` | Homepage OG title |
| `wpseo_social` → `og_frontpage_desc` | `social` → `homepage_og_description` | Homepage OG desc |
| `wpseo_social` → `twitter_card_type` | `social` → `twitter_card_type` | summary / summary_large_image |
| `wpseo_social` → `facebook_site` | `social` → `facebook_url` | Facebook page URL |
| `wpseo_social` → `twitter_site` | `social` → `twitter_username` | @handle |
| `wpseo` → `googleverify` | `webmaster` → `google_verification` | Google verification code |
| `wpseo` → `msverify` | `webmaster` → `bing_verification` | Bing verification code |
| `wpseo` → `yandexverify` | `webmaster` → `yandex_verification` | Yandex verification code |
| `wpseo` → `baiduverify` | `webmaster` → `baidu_verification` | Baidu verification code |
| `wpseo` → `pinterestverify` | `webmaster` → `pinterest_verification` | Pinterest verification |

### 4.2 AIOSEO Settings Options

Source option: `aioseo_options` (JSON-encoded nested object via `_aioseo_settings`)

| AIOSEO Path | Statute Setting Group / Key | Notes |
|-------------|---------------------------|-------|
| `searchAppearance.global.separator` | `titles` → `title_separator` | |
| `searchAppearance.global.siteTitle` | `titles` → `homepage_title` | |
| `searchAppearance.global.metaDescription` | `titles` → `homepage_description` | |
| `social.facebook.general.defaultImageSourcePosts` | `social` → `default_og_image` | |
| `social.facebook.homePage.title` | `social` → `homepage_og_title` | |
| `social.facebook.homePage.description` | `social` → `homepage_og_description` | |
| `social.twitter.general.defaultCardType` | `social` → `twitter_card_type` | |
| `social.profiles.urls.facebookUrl` | `social` → `facebook_url` | |
| `social.profiles.urls.twitterUrl` | `social` → `twitter_username` | Parse @handle |
| `webmasterTools.google` | `webmaster` → `google_verification` | |
| `webmasterTools.bing` | `webmaster` → `bing_verification` | |
| `webmasterTools.yandex` | `webmaster` → `yandex_verification` | |
| `webmasterTools.baidu` | `webmaster` → `baidu_verification` | |
| `webmasterTools.pinterest` | `webmaster` → `pinterest_verification` | |
| `sitemap.general.enable` | `sitemap` → `enabled` | |
| `sitemap.general.linksPerIndex` | `sitemap` → `items_per_page` | |

### 4.3 SEOPress Settings Options

Source options: `seopress_titles_option_name`, `seopress_social_option_name`, `seopress_advanced_option_name`, `seopress_xml_sitemap_option_name`

| SEOPress Option / Key | Statute Setting Group / Key | Notes |
|-----------------------|---------------------------|-------|
| `seopress_titles_option_name` → `seopress_titles_sep` | `titles` → `title_separator` | |
| `seopress_titles_option_name` → `seopress_titles_home_site_title` | `titles` → `homepage_title` | |
| `seopress_titles_option_name` → `seopress_titles_home_site_desc` | `titles` → `homepage_description` | |
| `seopress_titles_option_name` → `seopress_titles_single_titles[post][title]` | `titles` → `post_title_template` | Nested array |
| `seopress_titles_option_name` → `seopress_titles_single_titles[post][description]` | `titles` → `post_description_template` | |
| `seopress_social_option_name` → `seopress_social_facebook_og_default_img` | `social` → `default_og_image` | |
| `seopress_social_option_name` → `seopress_social_accounts_facebook` | `social` → `facebook_url` | |
| `seopress_social_option_name` → `seopress_social_accounts_twitter` | `social` → `twitter_username` | |
| `seopress_social_option_name` → `seopress_social_twitter_card_og` | `social` → `twitter_card_type` | |
| `seopress_advanced_option_name` → `seopress_advanced_advanced_google` | `webmaster` → `google_verification` | |
| `seopress_advanced_option_name` → `seopress_advanced_advanced_bing` | `webmaster` → `bing_verification` | |
| `seopress_advanced_option_name` → `seopress_advanced_advanced_yandex` | `webmaster` → `yandex_verification` | |
| `seopress_xml_sitemap_option_name` → `seopress_xml_sitemap_general_enable` | `sitemap` → `enabled` | |

### 4.4 Rank Math Settings Options

Source options: `rank-math-options-general`, `rank-math-options-titles`, `rank-math-options-sitemap`

| Rank Math Option / Key | Statute Setting Group / Key | Notes |
|------------------------|---------------------------|-------|
| `rank-math-options-titles` → `title_separator` | `titles` → `title_separator` | |
| `rank-math-options-titles` → `homepage_title` | `titles` → `homepage_title` | |
| `rank-math-options-titles` → `homepage_description` | `titles` → `homepage_description` | |
| `rank-math-options-titles` → `pt_post_title` | `titles` → `post_title_template` | |
| `rank-math-options-titles` → `pt_post_description` | `titles` → `post_description_template` | |
| `rank-math-options-general` → `google_verify` | `webmaster` → `google_verification` | |
| `rank-math-options-general` → `bing_verify` | `webmaster` → `bing_verification` | |
| `rank-math-options-general` → `baidu_verify` | `webmaster` → `baidu_verification` | |
| `rank-math-options-general` → `pinterest_verify` | `webmaster` → `pinterest_verification` | |
| `rank-math-options-sitemap` → `items_per_page` | `sitemap` → `items_per_page` | |

### 4.5 SureRank Settings

Source: `surerank_settings` (single nested option)

| SureRank Key Path | Statute Setting Group / Key | Notes |
|-------------------|---------------------------|-------|
| `global.separator` | `titles` → `title_separator` | |
| `global.google_verification` | `webmaster` → `google_verification` | |
| `global.bing_verification` | `webmaster` → `bing_verification` | |
| `schemas.organization.*` | `schema` → `organization_*` | Schema defaults |

## 5. Functional Requirements

- **FR-1:** Migration UI in Status & Tools shows all detected plugins with "Migrate" button.
- **FR-2:** SEOPress added to `detect_installed_plugins()` target list.
- **FR-3:** Each migration is dispatched as a `MigratePluginDataJob` for background processing.
- **FR-4:** Existing data is never overwritten — only empty Statute fields receive migrated values.
- **FR-5:** AIOSEO migration checks both `postmeta` and the `aioseo_posts` table.
- **FR-6:** Fix incorrect AIOSEO meta key mapping (was `_aio_seo_title`, should be `_aioseo_title`).
- **FR-7:** Taxonomy (term) meta is migrated for Yoast and SEOPress (both store term meta).
- **FR-8:** Migration history shows plugin name, date, posts migrated, terms migrated, and settings migrated.
- **FR-9:** Plugin-level settings are migrated: title templates, social defaults, webmaster verification codes, sitemap config.
- **FR-10:** Settings migration uses the same "skip if non-empty" policy — only empty Statute settings receive migrated values.
- **FR-11:** Migration UI offers checkboxes: "Migrate post/term data", "Migrate plugin settings" — both checked by default.
- **FR-12:** Title template variables are converted (e.g. Yoast `%%title%%` → Statute `%title%`, SEOPress `%%sitetitle%%` → Statute `%sitename%`).

## 6. Security

Uses existing `statute_seo_settings` / `manage_options` capability. No new endpoints — extends existing `MigrationController`.
