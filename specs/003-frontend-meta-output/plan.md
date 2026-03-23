# 003 - Frontend Meta Output: Plan

---

## Architecture

Create a `src/PHP/Frontend/` directory for all frontend-facing output classes. Each class is responsible for a single concern and hooks into WordPress at the appropriate point.

---

## Files to Create

### 1. `src/PHP/Frontend/MetaOutput.php`

Main orchestrator for frontend meta output.

- **Class:** `SeoMaestro\Frontend\MetaOutput`
- **Method:** `register_hooks()` -- called from `Plugin.php` when `! is_admin()` (or unconditionally since some hooks like `document_title_parts` also fire in admin).
- **Hooks:**
  - `wp_head` (priority 1) -- output meta description, canonical, verification tags
  - `document_title_parts` -- filter the title parts array
  - `pre_get_document_title` -- override title entirely when SEO title is set
  - `wp_title` -- fallback for themes not using `wp_head` title tag
- **Logic:**
  - On singular: read `_seo_maestro_title`, `_seo_maestro_meta_description`, `_seo_maestro_canonical_url` from post meta.
  - On front page: read `homepage_title`, `homepage_description` from `Settings::get('titles', ...)`.
  - On archives: read from term meta or user meta as appropriate.
  - Escape all output with `esc_attr()` for attribute values, `esc_url()` for URLs.

### 2. `src/PHP/Frontend/RobotsOutput.php`

Handles robots meta tag output.

- **Class:** `SeoMaestro\Frontend\RobotsOutput`
- **Method:** `register_hooks()`
- **Hooks:**
  - `wp_robots` filter (WP 5.7+) -- preferred method to modify robots meta
  - Fallback: `wp_head` output if `wp_robots` filter is not available
- **Logic:**
  - Merge per-post `_seo_maestro_robots` with global `robots_global` settings.
  - Apply `noindex_search`, `noindex_paginated_pages`, `noindex_empty_taxonomies` conditionals.
  - Handle `homepage_robots` and `homepage_advanced_robots` on front page.

### 3. `src/PHP/Frontend/RssOutput.php`

Handles RSS feed content modifications.

- **Class:** `SeoMaestro\Frontend\RssOutput`
- **Method:** `register_hooks()`
- **Hooks:**
  - `the_content_feed` filter
  - `the_excerpt_rss` filter
- **Logic:**
  - Read `rss_before_content` and `rss_after_content` from `Settings::get('general', ...)`.
  - Replace variables: `%POSTLINK%` with post permalink, `%BLOGLINK%` with home URL, `%BLOGDESCLINK%` with site description link.
  - Prepend/append to feed content.

---

## Files to Modify

### `src/PHP/Plugin.php`

- In `register_hooks()`, add frontend hook registration **outside** the `is_admin()` block:
  ```php
  // Frontend meta output (must run on frontend, not just admin).
  $meta_output = new \SeoMaestro\Frontend\MetaOutput();
  $meta_output->register_hooks();

  $robots_output = new \SeoMaestro\Frontend\RobotsOutput();
  $robots_output->register_hooks();

  $rss_output = new \SeoMaestro\Frontend\RssOutput();
  $rss_output->register_hooks();
  ```
- Add `use` statements for the new Frontend classes.

---

## Key Design Decisions

1. **Priority 1 on `wp_head`** -- Output SEO meta tags before any theme or plugin meta to ensure our tags take precedence and prevent duplicates.

2. **Use `wp_robots` filter (WP 5.7+)** -- This is the WordPress-standard way to modify robots meta. Falls back to direct `wp_head` output for older WP versions.

3. **Remove default canonical** -- Call `remove_action('wp_head', 'rel_canonical')` to prevent WordPress from outputting a duplicate canonical tag.

4. **No additional queries** -- Post meta is already primed in the object cache for singular queries. Use `get_post_meta()` which reads from cache. Avoid `get_posts()` or custom queries.

5. **Escape everything** -- All output must be escaped at the point of output using `esc_attr()`, `esc_url()`, and `esc_html()` as appropriate.

---

## Testing Strategy

- Manual: Set post meta values, view page source, confirm correct tags.
- Verify no duplicate canonical/robots tags in page source.
- Verify homepage settings override per-post settings on the front page.
- Verify RSS feed modifications with a feed reader or by viewing feed source.
