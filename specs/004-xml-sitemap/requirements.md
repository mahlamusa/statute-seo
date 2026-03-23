# 004 - XML Sitemap: Requirements

**Priority:** P1 (High)
**Depends on:** 003-frontend-meta-output
**Blocks:** None

---

## Problem Statement

The plugin has a full sitemap settings schema (items_per_page, include_images, exclude_posts, exclude_terms, authors_sitemap, etc.) but no actual sitemap generation code. Search engines cannot discover site content via sitemaps.

---

## Requirements

### R1: Sitemap Index

- Generate a sitemap index at `/sitemap_index.xml`.
- The index lists all child sitemaps: one per public post type, one for taxonomies, and optionally one for authors.
- Conform to the [Sitemaps.org protocol](https://www.sitemaps.org/protocol.html).
- Include `<lastmod>` based on the most recent post in each child sitemap.

### R2: Post Type Sitemaps

- Generate per-post-type sitemaps at `/sitemap-{post_type}-{page}.xml`.
- Include only published posts of types listed in `Settings::get('optimization', 'post_types')`.
- Paginate according to `Settings::get('sitemap', 'items_per_page')` (default 200).
- Each `<url>` entry includes `<loc>`, `<lastmod>`, and optionally `<changefreq>` and `<priority>`.
- Respect `Settings::get('sitemap', 'exclude_posts')` -- comma-separated post IDs to exclude.
- Exclude posts with `_seo_maestro_robots` containing `noindex`.

### R3: Image Sitemaps

- When `Settings::get('sitemap', 'include_images')` is true, include `<image:image>` elements within each `<url>`.
- When `Settings::get('sitemap', 'include_featured_image')` is true, include the featured image.
- Parse post content for `<img>` tags and include their `src` URLs.

### R4: Taxonomy Sitemaps

- Generate taxonomy sitemaps at `/sitemap-{taxonomy}-{page}.xml` for public taxonomies.
- Exclude terms listed in `Settings::get('sitemap', 'exclude_terms')`.
- Exclude terms with `_seo_maestro_robots` containing `noindex`.
- Respect `noindex_empty_taxonomies` from titles settings.

### R5: Authors Sitemap

- Generate `/sitemap-author-{page}.xml` when `Settings::get('sitemap', 'authors_sitemap')` is true.
- Include only authors who have published posts.
- Exclude authors with `_seo_maestro_robots` user meta containing `noindex`.
- Respect `disable_author_archives` setting -- do not generate if author archives are disabled.

### R6: Caching and Headers

- Serve sitemaps with `Content-Type: application/xml; charset=UTF-8`.
- Cache generated sitemap XML in transients with appropriate TTL (e.g., 12 hours).
- Invalidate cache on post save/delete/status change.

### R7: Robots.txt Integration

- Append `Sitemap: {site_url}/sitemap_index.xml` to the virtual robots.txt via the `robots_txt` filter.

---

## Acceptance Criteria

1. Visiting `/sitemap_index.xml` returns a valid sitemap index listing all child sitemaps.
2. Visiting `/sitemap-post-1.xml` returns a valid sitemap with published posts.
3. Excluded posts (by ID or noindex) do not appear in sitemaps.
4. Images appear in sitemap entries when image settings are enabled.
5. Authors sitemap only appears when the setting is enabled.
6. Robots.txt includes a Sitemap directive.
7. Sitemaps are cached and cache is invalidated on content changes.

---

## Out of Scope

- HTML sitemap (separate feature, lower priority)
- Video sitemaps
- News sitemaps
