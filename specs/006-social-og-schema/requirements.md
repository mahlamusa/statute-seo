# 006 - Social/OG/Schema: Requirements

**Priority:** P1 (High)
**Depends on:** 003-frontend-meta-output
**Blocks:** 007-editor-panel-enhancements

---

## Problem Statement

The plugin migrates Facebook and Twitter meta from RankMath (storing them as `_seo_maestro_facebook_*` and `_seo_maestro_twitter_*` post meta) but never outputs Open Graph or Twitter Card tags on the frontend. Additionally, there is no JSON-LD structured data output, which is critical for rich snippets in search results.

---

## Requirements

### R1: Open Graph Meta Tags

Output the following Open Graph tags in `wp_head`:

- `og:title` -- Use `_seo_maestro_facebook_title` post meta; fall back to SEO title (from 003); fall back to post title.
- `og:description` -- Use `_seo_maestro_facebook_description` post meta; fall back to SEO meta description; fall back to excerpt.
- `og:image` -- Use `_seo_maestro_facebook_image` post meta; fall back to featured image; fall back to site icon.
- `og:image:width` and `og:image:height` -- Include dimensions when available from attachment metadata.
- `og:type` -- `article` for posts, `website` for homepage, `profile` for author archives.
- `og:url` -- Canonical URL of the current page.
- `og:site_name` -- Site name from `Settings::get('titles', 'website_name')` or `get_bloginfo('name')`.
- `og:locale` -- Current site locale.
- `article:published_time`, `article:modified_time` -- For post/page types.
- `article:author` -- Author display name or URL.

### R2: Twitter Card Meta Tags

Output the following Twitter Card tags in `wp_head`:

- `twitter:card` -- Use `Settings::get('titles', 'twitter_card_type')` (default: `summary_large_image`).
- `twitter:title` -- Use `_seo_maestro_twitter_title` post meta; fall back to OG title chain.
- `twitter:description` -- Use `_seo_maestro_twitter_description` post meta; fall back to OG description chain.
- `twitter:image` -- Use `_seo_maestro_twitter_image` post meta; fall back to OG image chain.
- Respect `_seo_maestro_twitter_use_facebook` -- When set, use Facebook values for all Twitter fields.

### R3: JSON-LD Schema Output

Output JSON-LD structured data in `wp_head` for:

- **WebSite** -- On all pages. Include `name`, `url`, `potentialAction` (SearchAction with sitelinks searchbox).
- **WebPage** -- On singular pages. Include `name`, `description`, `datePublished`, `dateModified`, `url`.
- **Article** (or BlogPosting) -- On single posts. Include `headline`, `description`, `datePublished`, `dateModified`, `author`, `image`, `publisher`.
- **BreadcrumbList** -- On all pages. Generate from page hierarchy (home > category > post). Use `_seo_maestro_breadcrumb_title` if available.
- **Organization** or **Person** -- Based on `Settings::get('titles', 'knowledgegraph_type')`.

### R4: Fallback Chain

For all social and schema fields, follow this fallback order:
1. Social-specific post meta (e.g., `_seo_maestro_facebook_title`)
2. SEO-specific post meta (e.g., `_seo_maestro_title`)
3. WordPress defaults (post title, excerpt, featured image)

### R5: Term and Archive Support

- Output appropriate OG tags on taxonomy archives using term meta.
- Output appropriate OG tags on author archives.
- Use `og:type` = `website` for archives.

---

## Acceptance Criteria

1. Viewing page source on a post shows complete Open Graph tags (`og:title`, `og:description`, `og:image`, `og:type`, `og:url`).
2. Facebook Sharing Debugger validates the OG tags without errors.
3. Twitter Card Validator validates the Twitter tags without errors.
4. Viewing page source shows JSON-LD `<script type="application/ld+json">` with valid structured data.
5. Google Rich Results Test validates the schema output.
6. Posts with custom Facebook/Twitter meta use those values instead of SEO defaults.
7. Posts without social-specific meta gracefully fall back to SEO title/description.
8. The `twitter_use_facebook` flag correctly mirrors Facebook values to Twitter.

---

## Out of Scope

- Social media preview in the editor (covered by 007-editor-panel-enhancements)
- Custom schema types beyond Article/WebPage/WebSite/BreadcrumbList/Organization/Person
- Schema for WooCommerce products
