# 015 - LLM txt Output: Requirements

**Priority:** P1 (High)
**Depends on:** 003-frontend-meta-output (uses the same frontend hook/rewrite system)
**Blocks:** none

---

## Overview

Implement `llms.txt` and `llms-full.txt` output per the [llms.txt specification](https://llmstxt.org/). These files help LLMs understand a site's content structure, purpose, and key pages — improving AI-powered search, citation, and summarization.

SEO Maestro should auto-generate these files from existing WordPress content and SEO metadata, with settings to customize what's included.

---

## Requirements

### R1 - llms.txt generation
- Serve a dynamically generated `/llms.txt` at the site root (e.g., `https://example.com/llms.txt`)
- Content must follow the llms.txt spec format:
  - Line 1: `# {Site Name}` (H1 heading)
  - Line 2+: `> {Site description / tagline}` (blockquote)
  - Sections with `## {Section Name}` headings
  - Links as `- [{Title}]({URL}): {Description}`
- Default sections:
  - `## About` - Site description from WordPress settings or SEO Maestro homepage description
  - `## Main Pages` - Top-level published pages (no parent)
  - `## Blog Posts` - Recent published posts (configurable limit, default 20)
  - `## Documentation` (if applicable) - Pages with common doc slugs or custom post types
- Custom post types should be auto-discovered and listed in their own sections
- WooCommerce products should get a `## Products` section if WooCommerce is active

### R2 - llms-full.txt generation
- Serve `/llms-full.txt` with expanded content
- Same structure as `llms.txt` but each entry includes the full plain-text content of the page/post (stripped HTML)
- Add a configurable max content length per entry (default 2000 words) to prevent bloat
- Should respect `noindex` robots settings - exclude noindexed content

### R3 - Settings integration
- Add `llms_txt` group to Settings schema with fields:
  - `enabled` (boolean, default: true) - Enable/disable llms.txt output
  - `post_types` (multiselect, default: post, page) - Which post types to include
  - `max_posts_per_type` (integer, default: 20) - Max entries per post type section
  - `include_full_txt` (boolean, default: true) - Enable llms-full.txt
  - `max_words_per_entry` (integer, default: 2000) - Word limit per entry in full version
  - `custom_about` (textarea, default: '') - Custom about section text (falls back to site tagline)
  - `excluded_posts` (string, default: '') - Comma-separated post IDs to exclude

### R4 - SEO metadata usage
- Use `_seo_maestro_title` as link title when available, fall back to post_title
- Use `_seo_maestro_meta_description` as link description when available, fall back to excerpt
- Respect `_seo_maestro_robots` - exclude posts/pages marked `noindex`
- Respect post type settings from `optimization.post_types`

### R5 - Caching
- Cache generated llms.txt and llms-full.txt as transients (default TTL: 12 hours)
- Invalidate cache on post save/delete/status change
- Add manual cache flush button in settings or Status & Tools page

### R6 - robots.txt integration
- Append `Sitemap:` and LLM txt references to robots.txt via `robots_txt` filter:
  ```
  # LLM
  Llms-Txt: https://example.com/llms.txt
  ```

### R7 - HTTP headers
- Serve with `Content-Type: text/plain; charset=utf-8`
- Include `Cache-Control: public, max-age=43200` (12 hours)
- Return proper 404 if disabled

---

## Acceptance Criteria

- [ ] Visiting `/llms.txt` returns valid llms.txt spec format with site content
- [ ] Visiting `/llms-full.txt` returns expanded version with full content
- [ ] Noindexed posts are excluded from both files
- [ ] Settings page allows configuration of included post types and limits
- [ ] Cache is invalidated when posts are created/updated/deleted
- [ ] robots.txt includes Llms-Txt directive when enabled
- [ ] Disabling in settings returns 404 for both endpoints
- [ ] Custom post types are auto-discovered and sectioned
- [ ] WooCommerce products appear in their own section when WC is active
