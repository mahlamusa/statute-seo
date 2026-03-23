# 003 - Frontend Meta Output: Tasks

**Depends on:** None (foundational spec)
**Blocks:** 004-xml-sitemap, 005-site-auditor, 006-social-og-schema, 007-editor-panel-enhancements, 009-content-optimizer-ux, 012-breadcrumbs-webmaster

---

## Tasks

- [ ] Create `src/PHP/Frontend/MetaOutput.php` with `register_hooks()` method that hooks into `wp_head` (priority 1), `document_title_parts`, and `pre_get_document_title` (`wp-plugin-development`) -- **L**
- [ ] Implement SEO title output logic: read `_seo_maestro_title` post meta, support `title_separator`, `rewrite_title`, `capitalize_titles` settings, and homepage/archive title patterns (`wp-plugin-development`) -- **L**
- [ ] Implement meta description output: read `_seo_maestro_meta_description` post meta, support `homepage_description`, skip empty values (`wp-plugin-development`) -- **M**
- [ ] Implement canonical URL output: read `_seo_maestro_canonical_url` post meta, fall back to permalink, remove WordPress default `rel_canonical` action (`wp-plugin-development`, `harden`) -- **M**
- [ ] Implement webmaster verification tag output for `google_verify` and `bing_verify` on the front page only (`wp-plugin-development`) -- **S**
- [ ] Create `src/PHP/Frontend/RobotsOutput.php` using the `wp_robots` filter (WP 5.7+) with fallback to `wp_head` direct output (`wp-plugin-development`, `harden`) -- **M**
- [ ] Implement per-post robots merging with global `robots_global`, `noindex_search`, `noindex_paginated_pages`, `noindex_empty_taxonomies` settings (`wp-plugin-development`) -- **M**
- [ ] Create `src/PHP/Frontend/RssOutput.php` hooking into `the_content_feed` and `the_excerpt_rss` with variable replacement for `%POSTLINK%`, `%BLOGLINK%`, `%BLOGDESCLINK%` (`wp-plugin-development`) -- **S**
- [ ] Implement term archive meta support: read `_seo_maestro_title` and `_seo_maestro_meta_description` from term meta for taxonomy archives (`wp-plugin-development`) -- **M**
- [ ] Implement author archive meta support using user meta keys (`wp-plugin-development`) -- **S**
- [ ] Modify `src/PHP/Plugin.php` to register frontend hooks outside the `is_admin()` block, add `use` statements for Frontend classes (`wp-plugin-development`) -- **S**
- [ ] Escape all output at the point of rendering using `esc_attr()`, `esc_url()`, `esc_html()` as appropriate (`harden`) -- **S**
- [ ] Verify no duplicate meta tags are output (canonical, robots) by checking page source on various page types (`wp-performance`) -- **S**
- [ ] Test homepage, singular post, archive, search, and 404 pages to confirm correct meta output for each context (`wp-plugin-development`) -- **M**
