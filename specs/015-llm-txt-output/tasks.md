# 015 - LLM txt Output: Tasks

**Depends on:** 003-frontend-meta-output (frontend hook registration pattern)
**Blocks:** none

---

## Setup & Settings

- [ ] Add `llms_txt` group to `Settings::get_schema()` with fields: `enabled` (boolean, default true), `post_types` (multiselect, default [post, page]), `max_posts_per_type` (integer, default 20), `include_full_txt` (boolean, default true), `max_words_per_entry` (integer, default 2000), `custom_about` (textarea, default ''), `excluded_posts` (string, default '') (`wp-plugin-development`) **[M]**
- [ ] Add dynamic post type options to `llms_txt.post_types` field in `Settings::get_for_app()`, same pattern as `optimization.post_types` (`wp-plugin-development`) **[S]**

## Core Implementation

- [ ] Create `src/PHP/Frontend/LlmsTxtOutput.php` with `register_hooks()` that adds rewrite rules for `/llms.txt` and `/llms-full.txt` via `init` hook, registers query var `seo_maestro_llms`, and hooks `template_redirect` (`wp-plugin-development`) **[M]**
- [ ] Implement `handle_request()`: check query var, verify feature is enabled in settings, serve content with `Content-Type: text/plain; charset=utf-8` and `Cache-Control: public, max-age=43200`, then `exit` (`wp-plugin-development`, `harden`) **[M]**
- [ ] Implement `generate_llms_txt($full = false)`: build H1 from `get_bloginfo('name')`, blockquote from custom_about or `get_bloginfo('description')`, then iterate post type sections (`wp-plugin-development`) **[L]**
- [ ] Implement `get_sections()`: auto-discover enabled post types, create section heading per type (Pages, Blog Posts, Products, etc.), query published posts ordered by date DESC, respect max_posts_per_type, exclude noindexed posts and excluded_posts IDs (`wp-plugin-development`) **[L]**
- [ ] Implement `format_entry($post, $full)`: use `_seo_maestro_title` or `post_title` for link text, `_seo_maestro_meta_description` or excerpt for description, permalink for URL; if `$full`, append `wp_strip_all_tags()` content trimmed to `max_words_per_entry` (`wp-plugin-development`) **[M]**
- [ ] Add noindex exclusion: skip posts where `_seo_maestro_robots` meta contains `noindex` (`wp-plugin-development`) **[S]**
- [ ] Handle WooCommerce: detect if WC is active, use "Products" as section label for `product` post type (`wp-plugin-development`) **[S]**

## Caching

- [ ] Implement transient caching with keys `seo_maestro_llms_txt` and `seo_maestro_llms_full_txt`, TTL 43200 seconds (12 hours) (`wp-performance`) **[S]**
- [ ] Hook `save_post`, `delete_post`, `transition_post_status` to `invalidate_cache()` that deletes both transients (`wp-performance`) **[S]**
- [ ] Invalidate cache when settings are saved (hook into `Settings::update_from_nested()` or `update_option` action) (`wp-plugin-development`) **[S]**

## Integration

- [ ] Register `LlmsTxtOutput` hooks in `Plugin.php` outside `is_admin()` block, same pattern as other Frontend classes (`wp-plugin-development`) **[S]**
- [ ] Add `robots_txt` filter to append `Llms-Txt: {site_url}/llms.txt` directive when feature is enabled (`wp-plugin-development`) **[S]**
- [ ] Flush rewrite rules on plugin activation if llms.txt rules don't exist (`wp-plugin-development`) **[S]**

## Verification

- [ ] Test `/llms.txt` returns valid format: H1 heading, blockquote description, sections with markdown links (`wp-plugin-development`) **[M]**
- [ ] Test `/llms-full.txt` includes stripped content after each entry, respects word limit (`wp-plugin-development`) **[S]**
- [ ] Test noindexed posts are excluded from output (`wp-plugin-development`) **[S]**
- [ ] Test disabling feature in settings returns 404 for both endpoints (`harden`) **[S]**
- [ ] Test cache invalidation: edit a post, verify cached transient is deleted (`wp-performance`) **[S]**
- [ ] Test with WooCommerce active: verify Products section appears (`wp-plugin-development`) **[S]**
- [ ] Test robots.txt includes Llms-Txt directive (`wp-plugin-development`) **[S]**
