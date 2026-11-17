---
title: Developer overview
slug: developer-overview
category: developers
category_title: Developers
tags: [hooks, settings]
order: 1
excerpt: How Statute SEO is put together for developers: where settings and SEO data are stored, the REST namespace, when the hooks fire, and what the plugin does not provide.
plan: free
screenshots: []
updated: 2026-11-17
---

Statute SEO is extended with standard WordPress actions and filters. This page is the map: where things are stored, when the hooks run, and which articles cover each group of hooks. Every hook listed in these articles exists in Statute SEO 1.0.0 and is marked `Since: 1.0.0`.

## Requirements and loading order

- WordPress 6.9 or later, PHP 8.1 or later (plugin header in `statute-seo.php`).
- The plugin boots on `plugins_loaded` at priority 10. Add your own `add_filter()` and `add_action()` calls in a plugin, a must-use plugin or your theme's `functions.php`; all of these load before the hooks fire.
- Background work runs through Action Scheduler (bundled). Jobs show up under **Statute SEO > Status & Tools > Scheduled Actions**.

## Where the front-end output comes from

Everything Statute SEO prints in the `<head>` hangs off one action, `statute_seo_head`. The plugin fires it from `wp_head` at priority 1, and also from the AMP plugin's classic Reader templates (`amp_post_template_head`) and the Web Stories head (`web_stories_story_head`).

| Priority on `statute_seo_head` | Output |
|---|---|
| 1 | Robots meta tag (only on WordPress older than 5.7; newer versions use the core `wp_robots` filter instead) |
| 10 | JSON-LD `@graph` |
| 20 | Meta description, canonical URL and, on the homepage, the Google, Bing, Yandex, Baidu and Pinterest verification tags |
| 25 | Open Graph tags |
| 30 | Twitter card tags |
| 90 | `hreflang` links (only when a supported translation plugin is active) |

The document `<title>` is not printed on this action. Statute SEO sets it through the core `pre_get_document_title`, `document_title_parts` and `document_title_separator` filters at priority 999.

The action's output is buffered, so an error in one callback drops the Statute SEO head tags for that request instead of cutting the page short. See [Errors in head output](02-front-end-hooks.md#errors-in-head-output).

## Settings storage

All settings live in one option, `statute_seo_settings`, as a nested array `[ group ][ key ]` (for example `[ 'titles' ][ 'title_separator' ]`). Read a value, with the plugin's defaults merged in, through the `Settings` class:

```php
use StatuteSeo\Settings;

$separator = Settings::get( 'titles', 'title_separator', '-' );
```

Check whether a module is active (switched on and, for integrations, with its partner plugin active):

```php
use StatuteSeo\Services\ModuleRegistry;

if ( ModuleRegistry::is_enabled( 'sitemap' ) ) {
    // The Sitemap module is on.
}
```

Module slugs: `404-monitor`, `acf`, `amp`, `bbpress`, `buddypress`, `content-writer`, `image-seo`, `instant-indexing`, `link-counter`, `local-seo`, `rich-snippet`, `redirections`, `role-manager`, `seo-analysis`, `sitemap`, `woocommerce`, `web-stories`.

On a fresh install, Sitemap, Rich Snippet, Redirections, 404 Monitor, Site Auditor (`seo-analysis`), Link Counter and Content AI writer (`content-writer`) are on; Instant Indexing (`instant-indexing`), Local SEO, Image SEO and Role Manager are off. Integration modules (`acf`, `amp`, `bbpress`, `buddypress`, `woocommerce`, `web-stories`) are on while their partner plugin is active, unless the user switched them off. Site owners can change any of this, so do not assume a module is on: check it with `ModuleRegistry::is_enabled()`.

The full list of option names, meta keys and database tables is in [Meta keys and options reference](08-data-reference.md).

## REST API

The admin screens talk to the plugin through the REST namespace `statute-seo/v1` (`/wp-json/statute-seo/v1/...`). These routes are built for the Statute SEO admin app. They need a logged-in user with the right capability and a REST nonce, and they can change between versions, so treat them as internal. The only routes open without a login are the ones Statute Cloud calls back on (`/cloud-callback` and `/cloud-callback/{job_id}`), and those check a signature. See [Meta keys and options reference](08-data-reference.md#rest-api) for the route groups.

SEO fields that are safe to edit through the core REST API (for example `_statute_seo_title`) are registered with `show_in_rest`, so they appear in the `meta` object of `/wp/v2/posts`.

## What the plugin does not provide

- **No WP-CLI commands.** Statute SEO registers none.
- **No blocks.** There is no Statute SEO block; breadcrumbs are added with a shortcode or a template function.
- **One shortcode only:** `[statute_seo_breadcrumbs]`.
- **One template function:** `statute_seo_breadcrumbs()`.

## Hook index

| Area | Hooks | Article |
|---|---|---|
| Head output, title, robots | `statute_seo_head`, `statute_seo_robots_directives`, core `pre_get_document_title` and `document_title_parts` | [Filter titles, robots and head output](02-front-end-hooks.md) |
| Structured data | `statute_seo_schema_graph` | [Change or extend the JSON-LD graph](03-schema-graph-filter.md) |
| Breadcrumbs | `statute_seo_breadcrumbs()`, `[statute_seo_breadcrumbs]`, `statute_seo_breadcrumbs_items` | [Breadcrumbs template tag and filter](04-breadcrumbs-for-developers.md) |
| Sitemaps | `statute_seo_sitemap_providers`, `statute_seo_sitemap_namespaces`, `statute_seo_sitemap_url_entry` | [Add your own sitemap](05-sitemap-providers.md) |
| SEO checks | `statute_seo_audit_criteria`, `statute_seo_audit_criterion_weights`, `statute_seo_audit_image_weight_threshold`, `statute_seo_site_audit_post_types`, word-list filters | [Customise SEO checks](06-audit-hooks.md) |
| Multilingual, redirects, Statute Cloud, jobs, email, admin | `statute_seo_hreflang_links`, `statute_seo_redirect_match`, `statute_seo_ai_tools`, `statute_seo_job_failed`, `statute_seo_email_report_subject`, `statute_seo_admin_app_enqueued` and more | [Multilingual, Cloud, jobs, email and admin hooks](07-integration-hooks.md) |

## Related

- [Meta keys and options reference](08-data-reference.md)
- [Every module at a glance](../modules/02-module-reference.md)
- [Check logs and background jobs](../settings-and-tools/07-logs-and-scheduled-actions.md)
