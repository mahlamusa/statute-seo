# 006 - Social/OG/Schema: Plan

---

## Architecture

Add three new classes to `src/PHP/Frontend/` alongside the MetaOutput class from spec 003. Each handles a distinct output concern and hooks into `wp_head`. All three follow the same pattern: `register_hooks()` called from `Plugin.php`.

---

## Files to Create

### 1. `src/PHP/Frontend/OpenGraphOutput.php`

- **Class:** `SeoMaestro\Frontend\OpenGraphOutput`
- **Method:** `register_hooks()`
- **Hook:** `wp_head` (priority 5, after MetaOutput at priority 1)
- **Logic:**
  - Determine context (singular, archive, homepage, author).
  - Build OG tags array following the fallback chain: social meta -> SEO meta -> WP defaults.
  - Output each tag as `<meta property="og:..." content="...">`.
  - Add `xmlns:og="http://ogp.me/ns#"` to `<html>` via `language_attributes` filter.
  - For images, resolve attachment metadata to get dimensions.
  - For articles, include `article:published_time`, `article:modified_time`, `article:author`.

### 2. `src/PHP/Frontend/TwitterCardOutput.php`

- **Class:** `SeoMaestro\Frontend\TwitterCardOutput`
- **Method:** `register_hooks()`
- **Hook:** `wp_head` (priority 6, after OG output)
- **Logic:**
  - Check `_seo_maestro_twitter_use_facebook` -- if set, read Facebook meta values.
  - Otherwise, follow fallback: twitter meta -> SEO meta -> WP defaults.
  - Read `twitter_card_type` from settings for the `twitter:card` tag.
  - Output each tag as `<meta name="twitter:..." content="...">`.

### 3. `src/PHP/Frontend/SchemaOutput.php`

- **Class:** `SeoMaestro\Frontend\SchemaOutput`
- **Method:** `register_hooks()`
- **Hook:** `wp_head` (priority 10, after all meta tags)
- **Logic:**
  - Build JSON-LD `@graph` array containing:
    - `WebSite` schema (always)
    - `WebPage` schema (on singular)
    - `Article`/`BlogPosting` schema (on single posts)
    - `BreadcrumbList` schema (on all pages with breadcrumb trail)
    - `Organization` or `Person` schema (based on knowledgegraph_type setting)
  - Use `wp_json_encode()` with `JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT`.
  - Output as `<script type="application/ld+json">`.
  - Escape JSON to prevent XSS (no raw HTML in JSON values).

---

## Files to Modify

### `src/PHP/Plugin.php`

- In `register_hooks()`, register the three new frontend classes alongside MetaOutput:
  ```php
  $og_output = new \SeoMaestro\Frontend\OpenGraphOutput();
  $og_output->register_hooks();

  $twitter_output = new \SeoMaestro\Frontend\TwitterCardOutput();
  $twitter_output->register_hooks();

  $schema_output = new \SeoMaestro\Frontend\SchemaOutput();
  $schema_output->register_hooks();
  ```

### `src/PHP/Meta/MetaFields.php`

- No new meta keys needed -- all social meta keys are already registered (`_seo_maestro_facebook_*`, `_seo_maestro_twitter_*`, `_seo_maestro_breadcrumb_title`).
- Verify `show_in_rest` is true for social meta keys used in the editor (may need update for 007).

---

## Key Design Decisions

1. **Separate classes per concern** -- OG, Twitter, and Schema each have distinct output formats and logic. Separate classes keep each focused and testable.

2. **Priority ordering on `wp_head`** -- MetaOutput (1) -> OpenGraph (5) -> Twitter (6) -> Schema (10). This ensures basic SEO tags are output first, social tags reference them, and schema comes last.

3. **`@graph` pattern for JSON-LD** -- Output all schema types in a single `<script>` tag using the `@graph` array pattern recommended by Google. This avoids multiple script tags and clearly links related entities.

4. **Fallback chain** -- Centralizing the fallback logic (social -> SEO -> WP default) in a helper method avoids duplication across OG and Twitter output classes.

5. **Image dimensions** -- Fetching `wp_get_attachment_metadata()` for image dimensions is a cached operation (attachment meta is in the object cache). No extra DB queries needed.

---

## Helper Methods

Consider a shared trait or helper class `SeoMaestro\Frontend\MetaHelper` with:
- `get_seo_title($context)` -- Resolve title through fallback chain.
- `get_seo_description($context)` -- Resolve description through fallback chain.
- `get_seo_image($context)` -- Resolve image URL with dimensions.

This prevents duplicating fallback logic across OpenGraph, Twitter, and Schema classes.
