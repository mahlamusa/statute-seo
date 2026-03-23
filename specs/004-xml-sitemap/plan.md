# 004 - XML Sitemap: Plan

---

## Architecture

Create a `src/PHP/Sitemap/` directory for all sitemap-related classes. Use WordPress rewrite rules to map sitemap URLs to custom template handling.

---

## Files to Create

### 1. `src/PHP/Sitemap/SitemapIndex.php`

- **Class:** `SeoMaestro\Sitemap\SitemapIndex`
- Generates the sitemap index XML listing all child sitemaps.
- Queries for public post types, public taxonomies, and author sitemap availability.
- Each child sitemap entry includes `<loc>` and `<lastmod>`.

### 2. `src/PHP/Sitemap/SitemapGenerator.php`

- **Class:** `SeoMaestro\Sitemap\SitemapGenerator`
- Core generator that produces XML for a given sitemap type and page.
- **Methods:**
  - `generate_post_type_sitemap($post_type, $page)` -- queries posts with pagination.
  - `generate_taxonomy_sitemap($taxonomy, $page)` -- queries terms with pagination.
  - `generate_author_sitemap($page)` -- queries published authors.
  - `get_images_for_post($post)` -- extracts image URLs from content and featured image.
- Uses `Settings` to read exclude_posts, exclude_terms, items_per_page, include_images, etc.
- Filters out noindex posts/terms/authors.

### 3. `src/PHP/Sitemap/SitemapRouter.php`

- **Class:** `SeoMaestro\Sitemap\SitemapRouter`
- **Method:** `register_hooks()`
- **Hooks:**
  - `init` -- add rewrite rules for sitemap URLs:
    - `sitemap_index.xml` -> `index.php?seo_maestro_sitemap=index`
    - `sitemap-{type}-{page}.xml` -> `index.php?seo_maestro_sitemap={type}&seo_maestro_sitemap_page={page}`
  - `query_vars` -- register `seo_maestro_sitemap` and `seo_maestro_sitemap_page`.
  - `template_redirect` -- intercept requests, generate XML, send headers, output, and exit.
  - `robots_txt` -- append Sitemap directive.
- **Caching:** Store generated XML in transients keyed by sitemap type + page. TTL: 12 hours.

### 4. `src/PHP/Sitemap/SitemapCache.php`

- **Class:** `SeoMaestro\Sitemap\SitemapCache`
- Manages transient-based caching for sitemap XML.
- **Methods:**
  - `get($key)` -- retrieve cached XML.
  - `set($key, $xml, $ttl)` -- store XML.
  - `invalidate_all()` -- delete all sitemap transients.
- **Hooks:**
  - `save_post`, `delete_post`, `transition_post_status` -- call `invalidate_all()`.

---

## Files to Modify

### `src/PHP/Plugin.php`

- In `register_hooks()`, register sitemap hooks outside `is_admin()`:
  ```php
  $sitemap_router = new \SeoMaestro\Sitemap\SitemapRouter();
  $sitemap_router->register_hooks();
  ```
- Add `use` statement for `SitemapRouter`.

---

## Key Design Decisions

1. **Rewrite rules over `template_redirect` pattern matching** -- Rewrite rules are the WordPress-standard approach and integrate with permalink structure. Requires flush on activation.

2. **Transient caching** -- Sitemaps can be expensive to generate. Transients provide a simple cache layer that works with object caching if available.

3. **No custom tables** -- Sitemaps are generated from existing post/term/user queries. No need for a separate sitemap table.

4. **Respect noindex** -- Posts, terms, and authors marked with noindex robots directive are excluded from sitemaps, consistent with the meta output in spec 003.

---

## Activation/Deactivation

- On activation: flush rewrite rules so sitemap URLs resolve.
- On deactivation: flush rewrite rules to clean up.
