# 015 - LLM txt Output: Plan

**Depends on:** 003-frontend-meta-output (rewrite rule pattern, frontend hook registration in Plugin.php)
**Blocks:** none

---

## Architecture

### New Files

1. **`src/PHP/Frontend/LlmsTxtOutput.php`** - Main class for generating and serving llms.txt
   - `register_hooks()` - Register rewrite rules and template_redirect handler
   - `add_rewrite_rules()` - Add rules for `/llms.txt` and `/llms-full.txt`
   - `handle_request()` - Intercept requests, serve content with proper headers
   - `generate_llms_txt($full = false)` - Build the llms.txt content string
   - `get_site_header()` - H1 + blockquote from site name/description
   - `get_sections()` - Discover post types and build sections
   - `format_entry($post, $full)` - Format a single entry as markdown link
   - `get_cached($full)` / `set_cached($content, $full)` - Transient caching
   - `invalidate_cache()` - Delete transients on content change

### Modified Files

2. **`src/PHP/Settings.php`** - Add `llms_txt` group to schema with fields: enabled, post_types, max_posts_per_type, include_full_txt, max_words_per_entry, custom_about, excluded_posts

3. **`src/PHP/Plugin.php`** - Register `LlmsTxtOutput` hooks outside `is_admin()` block (same pattern as 003-frontend-meta-output). Hook `save_post` / `delete_post` / `transition_post_status` to `invalidate_cache()`.

4. **`src/PHP/Frontend/MetaOutput.php`** (from spec 003) - Add `robots_txt` filter to append Llms-Txt directive. If 003 isn't implemented yet, hook directly in LlmsTxtOutput.

### Approach

#### URL Handling
Use WordPress rewrite API:
```php
add_rewrite_rule('^llms\.txt$', 'index.php?seo_maestro_llms=1', 'top');
add_rewrite_rule('^llms-full\.txt$', 'index.php?seo_maestro_llms=full', 'top');
add_filter('query_vars', fn($vars) => array_merge($vars, ['seo_maestro_llms']));
```

Intercept via `template_redirect`:
```php
add_action('template_redirect', [$this, 'handle_request']);
```

#### Content Generation
Query posts per type using `WP_Query` with:
- `post_status` = publish
- `posts_per_page` = max_posts_per_type setting
- `orderby` = date DESC
- Exclude IDs from `excluded_posts` setting
- Exclude posts with `_seo_maestro_robots` containing `noindex`

Format per llms.txt spec:
```
# Site Name

> Site description or custom about text.

## Pages

- [About Us](https://example.com/about/): Learn about our company and mission.
- [Contact](https://example.com/contact/): Get in touch with our team.

## Blog Posts

- [How to Optimize SEO](https://example.com/optimize-seo/): A guide to improving search rankings.
```

For `llms-full.txt`, append stripped content after each entry:
```
- [About Us](https://example.com/about/): Learn about our company and mission.

About Us is a page that describes our company history...
[truncated at max_words_per_entry]
```

#### Caching Strategy
- Transient key: `seo_maestro_llms_txt` and `seo_maestro_llms_full_txt`
- TTL: 12 hours (43200 seconds)
- Invalidate on: `save_post`, `delete_post`, `transition_post_status`, settings save
- Manual flush via existing Status & Tools page or settings save

#### Performance
- llms.txt is lightweight (just links) - fast to generate even without cache
- llms-full.txt can be heavy - caching is essential
- Use `wp_strip_all_tags()` + `wp_trim_words()` for content extraction
- Limit content per entry to prevent memory issues on large sites
