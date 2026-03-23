# 003 - Frontend Meta Output: Requirements

**Priority:** P0 (Critical)
**Depends on:** None
**Blocks:** 004, 005, 006, 007, 009, 012

---

## Problem Statement

The plugin collects SEO data (titles, meta descriptions, robots directives, canonical URLs, verification tags) via the editor panel, migration, and AI optimization -- but none of this data is ever output on the frontend. Without `wp_head` hooks, the plugin provides zero actual SEO benefit to the site.

---

## Requirements

### R1: SEO Title Output

- Override the document title via `document_title_parts` and `pre_get_document_title` filters.
- Use `_seo_maestro_title` post meta when set on singular posts/pages.
- Fall back to the WordPress default title when no custom SEO title is set.
- Support the `title_separator` setting from `Settings::get('titles', 'title_separator')`.
- Support `homepage_title` from `Settings::get('titles', 'homepage_title')` on the front page.
- Respect `rewrite_title` and `capitalize_titles` settings.
- Support archive title patterns: `author_archive_title`, `date_archive_title`, `404_title`, `search_title`.

### R2: Meta Description Output

- Output `<meta name="description" content="...">` in `wp_head`.
- Use `_seo_maestro_meta_description` post meta when set on singular posts/pages.
- Support `homepage_description` from `Settings::get('titles', 'homepage_description')` on the front page.
- Do not output an empty meta description tag.

### R3: Robots Meta Output

- Output `<meta name="robots" content="...">` in `wp_head`.
- Use `_seo_maestro_robots` post meta (array of directives like `noindex`, `nofollow`).
- Respect global `robots_global` and `advanced_robots_global` settings from the titles group.
- Respect `noindex_search`, `noindex_paginated_pages`, `noindex_empty_taxonomies` settings.
- Support `homepage_robots` and `homepage_advanced_robots` settings.
- Do not output robots meta if no directives are set (let WordPress defaults apply).

### R4: Canonical URL Output

- Output `<link rel="canonical" href="...">` in `wp_head`.
- Use `_seo_maestro_canonical_url` post meta when set.
- Fall back to the permalink when no custom canonical is set.
- Remove WordPress default `rel_canonical` to prevent duplicate tags.

### R5: Webmaster Verification Tags

- Output `<meta name="google-site-verification" content="...">` when `Settings::get('general', 'google_verify')` is set.
- Output `<meta name="msvalidate.01" content="...">` when `Settings::get('general', 'bing_verify')` is set.
- Only output on the front page (homepage).

### R6: RSS Content Hooks

- Prepend `Settings::get('general', 'rss_before_content')` to RSS feed item content.
- Append `Settings::get('general', 'rss_after_content')` to RSS feed item content.
- Use `the_content_feed` and/or `the_excerpt_rss` filters.
- Support variable replacement: `%POSTLINK%`, `%BLOGLINK%`, `%BLOGDESCLINK%`.

### R7: Term and Archive Meta Support

- Output SEO title and meta description for taxonomy term archives using `_seo_maestro_title` and `_seo_maestro_meta_description` term meta.
- Output robots directives for term archives using `_seo_maestro_robots` term meta.
- Support author archive meta using user meta keys.

---

## Acceptance Criteria

1. Viewing a post with `_seo_maestro_title` set shows the custom title in the `<title>` tag.
2. Viewing a post with `_seo_maestro_meta_description` set shows the meta description in page source.
3. Viewing a post with `_seo_maestro_robots` containing `noindex` shows `<meta name="robots" content="noindex">`.
4. Viewing a post with `_seo_maestro_canonical_url` set shows the custom canonical URL.
5. The homepage shows webmaster verification meta tags when configured in settings.
6. RSS feed items include before/after content when configured.
7. No duplicate meta tags are output (e.g., two canonical tags).
8. Performance: all meta output completes within a single `wp_head` callback with no additional database queries beyond the standard post meta cache.

---

## Out of Scope

- Open Graph tags (covered by 006-social-og-schema)
- Twitter Card tags (covered by 006-social-og-schema)
- JSON-LD schema markup (covered by 006-social-og-schema)
- Breadcrumb output (covered by 012-breadcrumbs-webmaster)
