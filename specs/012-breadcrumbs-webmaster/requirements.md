# 012 - Breadcrumbs & Webmaster Tools

## Overview

Breadcrumb trail output with structured data, webmaster verification tag output, and link modifier features (nofollow external links, open in new window).

## Requirements

### Breadcrumbs

- [ ] Shortcode `[seo_maestro_breadcrumbs]` outputs breadcrumb trail HTML
- [ ] PHP function `seo_maestro_breadcrumbs()` for use in theme templates
- [ ] Respect `general.breadcrumbs` setting (enabled/disabled) - do not output if disabled
- [ ] Use `general.breadcrumbs_separator` setting as the separator between items (default: `-`)
- [ ] Use `general.breadcrumbs_home` setting as the home URL (default: site home URL)
- [ ] Use `general.breadcrumbs_home_label` setting as the home link text (default: `Home`)
- [ ] Support trail patterns:
  - Home > Category > Post
  - Home > Page (nested pages show full ancestor chain)
  - Home > Custom Post Type Archive > Post
  - Home > Taxonomy > Term > Post (for custom taxonomies)
- [ ] Output `BreadcrumbList` JSON-LD schema alongside the visual breadcrumb HTML
- [ ] Apply `seo_maestro/breadcrumbs/items` filter to allow theme/plugin customization of the trail
- [ ] Wrap output in `<nav class="seo-maestro-breadcrumbs">` with appropriate ARIA attributes

### Webmaster Verification Tags

- [ ] Output Google verification meta tag in `wp_head` when `general.google_verify` is set
  - Format: `<meta name="google-site-verification" content="{value}" />`
- [ ] Output Bing verification meta tag in `wp_head` when `general.bing_verify` is set
  - Format: `<meta name="msvalidate.01" content="{value}" />`

### Link Modifier

- [ ] Add `rel="nofollow"` to external links in post content when `general.nofollow_external_links` is enabled
- [ ] Add `target="_blank"` and `rel="noopener"` to external links when `general.new_window_external_links` is enabled
- [ ] Both settings can be active simultaneously (combine attributes)
- [ ] Do not modify internal links (same domain)
- [ ] Do not modify links that already have the respective attributes

### Strip Category Base

- [ ] Remove `/category/` from category URLs when `general.strip_category_base` is enabled
- [ ] Add rewrite rules so old `/category/slug` URLs redirect to `/slug`

## Dependencies

- **Depends on**: 003-frontend-meta-output (uses the frontend `wp_head` hook system)
- **Blocks**: none

## Acceptance Criteria

1. `[seo_maestro_breadcrumbs]` renders correct trail on single posts, pages, archives, and custom post types
2. JSON-LD BreadcrumbList schema validates in Google Rich Results Test
3. Verification tags appear in page source when configured
4. External links get nofollow/new-window attributes when respective settings enabled
5. Internal links remain unmodified
6. All features respect their corresponding settings toggles
