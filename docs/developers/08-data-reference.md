---
title: Meta keys and options reference
slug: data-reference
category: developers
category_title: Developers
tags: [hooks, settings]
order: 8
excerpt: Every post, term and user meta key Statute SEO stores, which ones the REST API exposes, the option names and database tables it uses, and the route groups of its REST namespace.
plan: free
screenshots: []
updated: 2026-11-26
---

Use this page when you read Statute SEO data in your own code, migrate it, or clean it up. Every key starts with `_statute_seo_` (meta) or `statute_seo_` (options, transients, tables), so it is easy to find in the database.

Prefer the plugin's own screens and hooks to writing these values directly; where you do write them, use the WordPress meta functions so the sanitising callbacks run and caches are cleared.

## Post meta

All keys are registered for every post type with `register_post_meta()`, as single values. Writing them needs the `edit_post` capability for that post. "REST" means the key appears in the `meta` object of the core REST API (`/wp/v2/posts`, `/wp/v2/pages` and other post types that support custom fields).

| Key | Type | REST | What it holds |
|---|---|---|---|
| `_statute_seo_title` | string | yes | SEO title. Template variables such as `%sitename%` are allowed. |
| `_statute_seo_meta_description` | string | yes | Meta description. |
| `_statute_seo_focus_keywords` | array of strings | yes | Focus keywords, up to 5; the first is the primary keyword. A comma-separated string is accepted and split. |
| `_statute_seo_canonical_url` | string (URL) | yes | Canonical URL override. Empty means the post's own URL. |
| `_statute_seo_robots` | array of strings | no | Robots directives, for example `noindex`, `nofollow`. |
| `_statute_seo_advanced_robots` | array of strings | no | Extra robots directives, for example `max-snippet:-1`. |
| `_statute_seo_facebook_title` | string | yes | Open Graph title. |
| `_statute_seo_facebook_description` | string | yes | Open Graph description. |
| `_statute_seo_facebook_image` | string (URL) | yes | Open Graph image URL. |
| `_statute_seo_facebook_image_id` | integer | no | Attachment ID of the Open Graph image. |
| `_statute_seo_twitter_title` | string | yes | Twitter (X) title. Falls back to the Open Graph title. |
| `_statute_seo_twitter_description` | string | yes | Twitter (X) description. |
| `_statute_seo_twitter_image` | string (URL) | yes | Twitter (X) image URL. |
| `_statute_seo_twitter_image_id` | integer | no | Attachment ID of the Twitter image. |
| `_statute_seo_twitter_use_facebook` | string | no | Set by the Rank Math importer: use the Open Graph values for Twitter. |
| `_statute_seo_twitter_card_type` | string | no | Twitter card type for this post, set on the SEO drawer's Social tab: `summary` or `summary_large_image`. Empty means the site default. |
| `_statute_seo_breadcrumb_title` | string | no | Label used for this post in breadcrumbs. |
| `_statute_seo_exclude_sitemap` | boolean | no | Leave this post out of the XML sitemap. |
| `_statute_seo_schema_type` | string | yes | Schema type chosen in the SEO drawer: `none`, `Article`, `BlogPosting`, `NewsArticle`, `TechArticle`, `Recipe`, `HowTo`, `FAQ`, `Course`, `Event`, `Review`, `Person`, `LocalBusiness` or `SoftwareApplication`. |
| `_statute_seo_schema_data` | string (JSON) | no | Fields for the chosen schema type. |
| `_statute_seo_pillar_content` | boolean | yes | Marked as pillar (cornerstone) content. Pillar pages come first among the internal link targets used by internal link suggestions and AI optimisation. |
| `_statute_seo_brand` | string | no | Product brand, set in the **Brand** field on the WooCommerce product **Inventory** tab. Used in Product schema and Open Graph; when empty, the product's WooCommerce Brands term is used. |
| `_statute_seo_mpn` | string | no | Product MPN, set in the **MPN** field on the WooCommerce product **Inventory** tab. Used in Product schema. |
| `_statute_seo_score` | integer | no | Latest SEO score, 0 to 100. |
| `_statute_seo_audit_data` | string (JSON) | no | Result of the latest audit, by section. |
| `_statute_seo_last_audit` | string | no | When the post was last audited. |
| `_statute_seo_internal_links` | integer | no | Internal link count (Link Counter module). |
| `_statute_seo_external_links` | integer | no | External link count (Link Counter module). |
| `_statute_seo_last_optimization` | string | no | When AI optimize last changed the post. |
| `_statute_seo_optimization_log` | string | no | Registered for an AI optimize history; not written by the current version. |
| `_statute_seo_lock_modified_date` | boolean | no | Imported from Rank Math; not used by Statute SEO. |
| `_statute_seo_migrated_from` | string | no | Which SEO plugin the post's data was imported from. |
| `_statute_seo_original_title` | string | no | The title the source plugin had, kept by the importer. |
| `_statute_seo_original_description` | string | no | The description the source plugin had, kept by the importer. |

The product GTIN in Product schema comes from WooCommerce's own **GTIN, UPC, EAN, or ISBN** field, not from Statute SEO meta.

Two more keys are saved on Media Library images made with Content AI images, without being registered: `_statute_seo_ai_generated` (`1` on such an image) and `_statute_seo_ai_prompt` (the prompt used to make it: the prompt Statute Cloud wrote from the post and the description, or the user's own words when they were used exactly).

`_statute_seo_primary_term_{taxonomy}` holds the ID of a post's primary term in that taxonomy. `_statute_seo_primary_term_category` is set by the **Primary category** field in the SEO drawer's **Advanced** tab (shown when a post has two or more categories) and by the Yoast, Rank Math and SEOPress importers. The breadcrumb trail, the `%category%` permalink tag (through the core `post_link_category` filter) and the `%primary_category%` variable use it. A stored term that is no longer assigned to the post is ignored.

Other post meta written by the plugin and not registered (internal state that can change between versions): `_statute_seo_optimize_status`, `_statute_seo_optimize_batch`, `_statute_seo_og_image_source`, `_statute_seo_meta_suggestion`, `_statute_seo_keyword_research`, `_statute_seo_content_brief`, `_statute_seo_faq_status`, `_statute_seo_internal_links_requested`, `_statute_seo_internal_links_generation`, `_statute_seo_internal_links_failed`, `_statute_seo_social_image_background`, `_statute_seo_social_image_template`, `_statute_seo_social_image_status`, `_statute_seo_social_image_preview`, `_statute_seo_social_image_hash`, `_statute_seo_social_background`, `_statute_seo_social_background_new`, `_statute_seo_ai_job_*` and `_statute_seo_ai_cache_*`.

### Example: read the SEO title and description

```php
$title       = get_post_meta( $post_id, '_statute_seo_title', true );
$description = get_post_meta( $post_id, '_statute_seo_meta_description', true );
```

`_statute_seo_title` can contain template variables. The rendered title is what WordPress returns from `wp_get_document_title()` on that page.

### Example: set the description through the REST API

```bash
curl -X POST https://example.com/wp-json/wp/v2/posts/123 \
  -u editor:APPLICATION_PASSWORD \
  -H 'Content-Type: application/json' \
  -d '{"meta":{"_statute_seo_meta_description":"A short summary for search results."}}'
```

## Term meta

Registered for every public taxonomy. Writing them needs `edit_term`. All are exposed in the core REST API (`/wp/v2/categories`, `/wp/v2/tags` and other public taxonomies with `show_in_rest`).

| Key | Type | What it holds |
|---|---|---|
| `_statute_seo_title` | string | SEO title of the archive |
| `_statute_seo_meta_description` | string | Meta description |
| `_statute_seo_focus_keywords` | array of strings | Focus keywords |
| `_statute_seo_canonical_url` | string (URL) | Canonical URL override |
| `_statute_seo_robots` | array of strings | Robots directives |
| `_statute_seo_advanced_robots` | array of strings | Extra robots directives |
| `_statute_seo_facebook_title`, `_statute_seo_facebook_description`, `_statute_seo_facebook_image` | string | Open Graph values |
| `_statute_seo_twitter_title`, `_statute_seo_twitter_description`, `_statute_seo_twitter_image` | string | Twitter (X) values |
| `_statute_seo_breadcrumb_title` | string | Breadcrumb label |
| `_statute_seo_exclude_sitemap` | boolean | Leave the term out of the sitemap |

## User meta

The SEO keys are used on author archives; writing them needs `edit_user`. None is exposed in the REST API.

| Key | Type | What it holds |
|---|---|---|
| `_statute_seo_title` | string | SEO title of the author archive |
| `_statute_seo_meta_description` | string | Meta description |
| `_statute_seo_robots` | array of strings | Robots directives |
| `_statute_seo_pending_write_jobs` | array | Background Content AI runs the user started that may still be waiting for their result (job ID and start time), so erasing the user's personal data can cancel them. Entries older than the pending-job lifetime are dropped. |

## Options

| Option | What it holds |
|---|---|
| `statute_seo_settings` | All settings, as `[ group ][ key ]`. Groups: `general`, `titles`, `optimization`, `social`, `sitemap`, `llms_txt`, `image_seo`, `rich_snippet`, `404_monitor`, `broken_links`, `search_console`, `instant_indexing`, `crawl_optimization`, `email_reports`, `redirections`, `woocommerce`, `local_seo`, `web_stories`, `acf`, `bbpress`, `buddypress`, `licensio_kb` (Licensio Knowledge Base: `enable_og_article`, `enable_schema` and `default_article_type`), `content_ai` (AI settings: creativity, suggestions per request, output length, emoji, generate on publish and `history_retention`, the days Content AI runs and chats are kept (`30`, `90`, `180`, `365` or `forever`); the voice lives in `statute_seo_voice_profiles`), `ai_images` (the house style of AI images: `default_style`, `style_notes` and `use_brand_colors`), `hub` (`send_daily_stats`, the Send daily site stats to the Hub switch, off by default), `abilities` (`max_credits_per_call`, the most credits one AI agent call may spend, 50 by default) and `modules` (`[ 'modules' ][ 'enabled' ]` lists the built-in modules that are on; `[ 'modules' ][ 'disabled' ]` lists modules the user switched off, so an integration module stays off when its partner plugin is reactivated). Only values that differ from the default are stored, so read settings with `StatuteSeo\Settings::get( $group, $key, $default )`, which falls back to the default, rather than reading the option directly. |
| `statute_seo_voice_profiles` | The voice profiles, a list of up to 20 (`id`, `name`, `tone`, `audience`, `style_notes`, `words_use`, `words_avoid`, `reading_level`, `sample`, `is_default`). Not autoloaded. The default profile is what the AI tools send as their voice. |
| `statute_seo_onboarding_complete` | Set when the setup wizard is finished or skipped. |
| `statute_seo_robots_txt_content` | Custom robots.txt from the robots.txt editor. |
| `statute_seo_cloud_account` | Statute Cloud credentials, encrypted with the site's WordPress salts. Never copy it between sites. |
| `statute_seo_cloud_site_url`, `statute_seo_cloud_callback_url`, `statute_seo_cloud_connection_stamp` | The address the site had when it was connected, used to detect a moved or cloned site. |
| `statute_seo_hub_site` | The site's Hub enrolment. |
| `statute_seo_gsc_connection` | Search Console connection: the chosen property. |
| `statute_seo_cloud_audit` | Latest cloud audit result. |
| `statute_seo_site_audit_results`, `statute_seo_site_audit_status` | Latest site audit results and progress. |
| `statute_seo_score_history` | Daily score snapshots for the Dashboard trends (90 days). |
| `statute_seo_rank_tracking`, `statute_seo_rank_tracking_locale` | Tracked keywords and the country and language for rank tracking. |
| `statute_seo_og_image_defaults` | Site-wide defaults for the AI social image generator. |
| `statute_seo_indexnow_history` | IndexNow submission history. |
| `statute_seo_migration_history` | Importer runs. |
| `statute_seo_imported_rank_math_options`, `statute_seo_imported_surerank_options` | Copy of the source plugin's options taken by those importers. |
| `statute_seo_logs` | Entries shown under Status & Tools > Logs. |
| `statute_seo_ability_job_<uuid>` | One job an AI agent started through an ability (type, the ID of the underlying work, the user), read by the `statute-seo/get-job-status` ability. Not autoloaded. Deleted 7 days after it starts. |
| `statute_seo_last_email_report_score`, `statute_seo_last_email_report_sent` | Used to show the change since the last email report. |
| `statute_seo_db_version`, `statute_seo_sitemap_rules_version`, `statute_seo_sitemap_gen`, `statute_seo_module_migrations`, `statute_seo_flush_rewrite_rules` | Internal version and cache markers. |

Transients and short-lived options also use the `statute_seo_` prefix (caches, locks, pending AI jobs as `statute_seo_job_*`). Do not rely on them.

## Database tables

| Table | What it holds |
|---|---|
| `{prefix}statute_seo_redirections` | Redirect rules |
| `{prefix}statute_seo_redirect_hits` | Redirect hit log |
| `{prefix}statute_seo_404_logs` | 404 Monitor log |
| `{prefix}statute_seo_broken_links` | Broken link check results |
| `{prefix}statute_seo_gsc_cache` | Cached Search Console data |
| `{prefix}statute_seo_ai_runs` | The history of Content AI runs: what the AI wrote, for whom, with how many words and credits. A run's `cloud_run_id` is unique per user (NULL when Statute Cloud gave none). Pruned daily by the `statute_seo_ai_history_prune` action to the `content_ai` `history_retention` setting. |
| `{prefix}statute_seo_ai_conversations` | Content AI chats in the SEO drawer, each belonging to one user and one post. Pruned daily with the runs: a chat whose `updated_at` is older than the `history_retention` setting is deleted. |
| `{prefix}statute_seo_ai_messages` | The messages of those chats: each question and AI reply. Messages older than the `history_retention` setting are deleted daily. |
| `{prefix}statute_seo_ability_log` | The AI agent log: one row per run of a Statute SEO ability that writes (time, user, ability, object type and IDs, credits charged, the credit guard estimate for runs that spend credits, result, error code, job ID). Reads and refused calls are not logged. Pruned daily by the `statute_seo_ability_log_prune` action after 90 days. |

## Post types

| Post type | What it holds |
|---|---|
| `statute_seo_ai_tpl` | Content AI custom templates: private, not public and with no REST base of its own. Managed on the AI page **Templates** tab and exported in the settings export's `ai_templates` group. |

## What uninstalling removes

Deleting the plugin always removes its capabilities and its scheduled background jobs. When **Settings > General > Delete all data on uninstall** is on, it also stops rank tracking and revokes the Statute Cloud token, then deletes every `statute_seo_` option and transient and every `_statute_seo_` post, term and user meta key, deletes the Content AI custom templates, and drops all nine of its database tables.

## REST API

Namespace: `statute-seo/v1`, under `/wp-json/statute-seo/v1/`. These routes serve the Statute SEO admin screens and the SEO drawer. They need a logged-in user with the matching Statute SEO capability and a `wp_rest` nonce (or an application password), and their shape can change between versions. Route groups:

| Group | Paths start with |
|---|---|
| Settings, modules, onboarding, import and export of settings | `/settings`, `/modules` |
| Dashboard data and the SEO drawer | `/dashboard`, `/posts`, `/terms`, `/users`, `/checks` |
| Site audit and cloud audit | `/site-audit` |
| Redirects and 404 Monitor | `/redirections`, `/404-monitor` |
| Instant Indexing (IndexNow) | `/instant-indexing` |
| robots.txt editor | `/robots-txt` |
| Importers | `/migrations` |
| Logs and scheduled actions | `/logs`, `/scheduled-actions` |
| Role Manager | `/role-manager` |
| Statute Cloud account and sync | `/cloud` |
| AI tools | `/ai`, `/keyword-research`, `/content-brief`, `/rank-tracking`, and the internal link routes `/insert`, `/dismiss`, `/undo` |
| Content AI writing | `/write`, `/chat`, `/voices`, `/voice-learn`, and the `/images/generate` and `/images/sideload` routes |
| Search Console | `/gsc` |
| Broken links | `/broken-links` |

The only routes that need no login are `POST /cloud-callback` and `POST /cloud-callback/{job_id}`. Statute Cloud uses them to confirm site ownership and deliver AI results; requests are checked against a signature, so they cannot be called usefully by anyone else.

## Related

- [Developer overview](01-developer-overview.md)
- [Switch to Statute SEO from another SEO plugin](../switching-plugins/01-switching-overview.md)
- [Uninstall Statute SEO and your data](../settings-and-tools/08-remove-statute-seo.md)
