# Rank Math → SEO Maestro migration reference

Audit of **seo-by-rank-math** plugin: all settings (options) and post/term/user meta keys that can be migrated.

---

## 1. Settings (wp_options)

### 1.1 Main setting groups (migrated in Phase 1)

| Option key | Source | Description |
|------------|--------|-------------|
| `rank-math-options-titles` | `includes/class-settings.php` | Title templates, homepage meta, per–post-type title/description templates (`pt_post_title`, `pt_page_title`, etc.) |
| `rank-math-options-general` | Same | General: breadcrumbs, links, webmaster tags, redirections, RSS, etc. |
| `rank-math-options-sitemap` | Same | Sitemap settings |
| `rank-math-options-instant-indexing` | Same | Instant indexing (e.g. Google) |
| `rank_math_modules` | Import/Export | Active modules (array of enabled module slugs) |

Export/import uses the same four option keys plus `rank_math_modules` (see `includes/modules/status/class-import-export-settings.php`: `modules` → `rank_math_modules`, `general` → `rank-math-options-general`, `titles` → `rank-math-options-titles`, `sitemap` → `rank-math-options-sitemap`).

### 1.2 Other Rank Math options (optional / not in settings export)

| Option key | Purpose |
|------------|--------|
| `rank_math_version` | Plugin version |
| `rank_math_db_version` | DB schema version |
| `rank_math_notifications` | Notification center data |
| `rank_math_backups` | Settings backup timestamps → backup data |
| `rank_math_react_settings_ui` | React UI flag |
| `rank_math_google_analytic_profile` | GA profile |
| `rank_math_google_analytic_options` | GA options |
| `rank_math_ca_data` / `rank_math_ca_credits` | Content AI |
| `rank_math_seo_analysis_results` / `rank_math_seo_analysis_date` | Site-wide SEO analysis |
| `rank_math_mixpanel_optin` | Mixpanel |
| `rank_math_rollback_version` | Version rollback |
| `rank_math_remove_nginx_notice` | Dismissed notice |
| `rank_math_view_modules` | UI flag |
| `rank_math_yoast_block_posts` | Yoast block migration |

### 1.3 Role Manager

Not stored as an option. Stored in WordPress roles (`wp_user_roles`): which roles have which Rank Math capabilities. Read via `RankMath\Helper::get_roles_capabilities()`, write via `RankMath\Helper::set_capabilities( $roles )`. Capabilities list: `RankMath\Role_Manager\Capability_Manager::get()->get_capabilities( true )` (e.g. `rank_math_titles`, `rank_math_general`, `rank_math_sitemap`, `rank_math_404_monitor`, `rank_math_link_builder`, `rank_math_redirections`, `rank_math_role_manager`, etc.).

### 1.4 404 / Redirections (data, not options)

- **Tables:** `wp_rank_math_404_logs`, `wp_rank_math_redirections`, `wp_rank_math_redirections_cache`
- Export includes a `redirections` panel (from `rank_math_redirections` table).

---

## 2. Post meta (rank_math_*)

All keys are stored **without** a leading underscore.

### 2.1 Core SEO (migrate to SEO Maestro)

| Rank Math meta key | Type | SEO Maestro equivalent |
|--------------------|------|------------------------|
| `rank_math_title` | string | `_seo_maestro_title` |
| `rank_math_description` | string | `_seo_maestro_meta_description` |
| `rank_math_focus_keyword` | string (comma-separated) | `_seo_maestro_focus_keywords` (array, max 5) |

### 2.2 Canonical & robots

| Rank Math meta key | Type |
|--------------------|------|
| `rank_math_canonical_url` | string |
| `rank_math_robots` | array (e.g. `['noindex','nofollow']`) |
| `rank_math_advanced_robots` | array |

### 2.3 Social (Open Graph / Twitter)

| Rank Math meta key | Type |
|--------------------|------|
| `rank_math_facebook_title` | string |
| `rank_math_facebook_description` | string |
| `rank_math_facebook_image` | URL |
| `rank_math_facebook_image_id` | attachment ID |
| `rank_math_twitter_title` | string |
| `rank_math_twitter_description` | string |
| `rank_math_twitter_image` | URL |
| `rank_math_twitter_image_id` | attachment ID |
| `rank_math_twitter_use_facebook` | 'on' / 'off' |

### 2.4 Schema & snippets

| Rank Math meta key | Type |
|--------------------|------|
| `rank_math_rich_snippet` | string (e.g. Article) or 'off' |
| `rank_math_schema_<Type>` | JSON (e.g. `rank_math_schema_Article`) |
| `rank_math_shortcode_schema_<shortcode>` | schema by shortcode |
| `rank_math_snippet_name` | string |
| `rank_math_snippet_desc` | string |
| `rank_math_snippet_recipe_*` | recipe fields |
| `rank_math_snippet_job_description` | HTML |
| `rank_math_snippet_answer` | HTML |
| (other `rank_math_snippet_*`) | various |

### 2.5 Other post meta

| Rank Math meta key | Purpose |
|--------------------|--------|
| `rank_math_seo_score` | SEO score (numeric) |
| `rank_math_analytic_object_id` | Analytics object ID |
| `rank_math_exclude_sitemap` | Exclude from sitemap |
| `rank_math_enable_redirection` | Enable redirection for this post |
| `rank_math_permalink` | Stored permalink for redirection watcher |
| `rank_math_internal_links_processed` | Internal links processed flag |
| `rank_math_dont_show_seo_score` | Hide SEO score on frontend |
| `rank_math_pillar_content` | 'on' |
| `rank_math_primary_category` | Primary category (legacy) |
| `rank_math_primary_<taxonomy>` | Primary term for taxonomy |
| `rank_math_breadcrumb_title` | Breadcrumb label |
| `rank_math_news_sitemap_robots` | News sitemap robots |
| `rank_math_news_sitemap_exclude` | Exclude from news sitemap |
| `rank_math_og_content_image` | OG image cache (internal) |
| `rank_math_ca_keyword` | Content AI keyword |
| `rank_math_contentai_score` | Content AI score |

---

## 3. Term meta (same keys where applicable)

Rank Math uses the same `rank_math_*` keys for **terms** (e.g. categories, tags): `rank_math_title`, `rank_math_description`, `rank_math_focus_keyword`, `rank_math_robots`, social keys, `rank_math_breadcrumb_title`, etc. Stored in `termmeta` table.

---

## 4. User (author) meta

Same keys used for **users** where applicable: e.g. `rank_math_title`, `rank_math_robots`, `rank_math_description` for author archives.

---

## 5. Object types

- **Posts:** all post types (post, page, product, and any public/custom).
- **Terms:** taxonomy term meta.
- **Users:** author archive meta.

---

## 6. Current SEO Maestro migration coverage

- **Phase 1 (settings):** All four Rank Math options plus modules are migrated into nested `seo_maestro_settings`: `rank-math-options-titles` → `settings['titles']`, `rank-math-options-general` → `settings['general']`, `rank-math-options-sitemap` → `settings['sitemap']`, `rank-math-options-instant-indexing` → `settings['instant_indexing']`, `rank_math_modules` → `settings['modules']['enabled']`. Post types are derived from `pt_*` and written to `settings['optimization']['post_types']`. A full backup is stored in `seo_maestro_imported_rank_math_options`.
- **Phase 2 (content meta):**
  - **Posts:** Full mapping: `rank_math_title`, `rank_math_description`, `rank_math_focus_keyword`, `rank_math_canonical_url`, `rank_math_robots`, `rank_math_advanced_robots`, `rank_math_facebook_*`, `rank_math_twitter_*`, `rank_math_breadcrumb_title` → corresponding `_seo_maestro_*` keys.
  - **Terms:** Same logical keys migrated for all public taxonomies (term meta).
  - **Users:** `rank_math_title`, `rank_math_description`, `rank_math_robots` → `_seo_maestro_title`, `_seo_maestro_meta_description`, `_seo_maestro_robots` (author archives).

Schema/snippet meta (`rank_math_rich_snippet`, `rank_math_schema_*`, `rank_math_snippet_*`) are not migrated; add in a later phase if SEO Maestro gains schema support.

**Role Manager / 404 / Redirections:** Not migrated. Implement only if/when SEO Maestro has equivalent features (capabilities and 404/redirections tables).

---

## 7. SEO audit criteria

Per-post SEO analysis in SEO Maestro is implemented server-side in `AuditService` and stored in `_seo_maestro_audit_data`, `_seo_maestro_score`, and `_seo_maestro_last_audit`. Criteria are grouped into four sections. The following table maps each SEO Maestro criterion to the equivalent Rank Math per-post test ID (from Rank Math’s `get_analysis()` / client-side analyzer).

| Rank Math test ID           | SEO Maestro criterion ID              | Section             |
|----------------------------|----------------------------------------|---------------------|
| `keywordInTitle`           | `focus_keyword_in_title`               | basic_seo           |
| `keywordInMetaDescription` | `focus_keyword_in_meta_description`   | basic_seo           |
| `keywordInPermalink`       | `focus_keyword_in_url`                 | basic_seo           |
| `keywordIn10Percent`       | `focus_keyword_beginning_content`      | basic_seo           |
| `keywordInContent`         | `focus_keyword_in_content`             | basic_seo           |
| `lengthContent`            | `content_min_600_words`                | basic_seo           |
| `keywordInSubheadings`     | `focus_keyword_in_subheadings`         | additional          |
| `keywordInImageAlt`        | `image_alt_focus_keyword`              | additional          |
| `keywordDensity`           | `keyword_density`                      | additional          |
| `lengthPermalink`          | `url_length`                           | additional          |
| `linksHasExternals`        | `external_links`                      | additional          |
| `linksNotAllExternals`     | `dofollow_external_links`              | additional          |
| `linksHasInternal`         | `internal_links`                       | additional          |
| `keywordNotUsed`           | `focus_keyword_set`                    | additional          |
| —                           | `content_ai` (info, excluded from score) | additional          |
| `titleStartWithKeyword`    | `focus_keyword_beginning_title`        | title_readability   |
| `titleSentiment`           | `title_sentiment`                      | title_readability   |
| `titleHasPowerWords`       | `title_power_word`                     | title_readability   |
| `titleHasNumber`           | `title_contains_number`                | title_readability   |
| `contentHasTOC`            | `table_of_contents`                    | content_readability |
| `contentHasShortParagraphs`| `short_paragraphs`                     | content_readability |
| `contentHasAssets`         | `rich_media`                           | content_readability |
| `hasContentAI`             | — (Content AI webhook; optional)       | —                   |

- **basic_seo:** Focus keyword in title, meta description, URL, start of content, and body; minimum content length (600 words).
- **additional:** Focus keyword in subheadings and image alt; keyword density (~1%); URL length; external/internal/dofollow links; focus keyword set; Content AI info criterion.
- **title_readability:** Focus keyword near start of title; sentiment and power words (filterable via `seo_maestro/audit/sentiment_words`, `seo_maestro/audit/power_words`); number in title.
- **content_readability:** Table of contents, short paragraphs, rich media (images/video/embed).

Criteria with status `info` (e.g. `content_ai`) are excluded from the numeric score.
