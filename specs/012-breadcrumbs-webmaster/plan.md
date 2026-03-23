# 012 - Breadcrumbs & Webmaster Tools: Plan

## Approach

### Breadcrumbs

Create a dedicated `Breadcrumbs` class that builds the trail array based on the current WordPress query, then renders both HTML and JSON-LD output.

The breadcrumb trail is built by inspecting `is_singular()`, `is_archive()`, `is_search()`, etc. and constructing an ordered list of `[label, url]` pairs. The class reads settings from `Settings::get('general', ...)` for separator, home URL, and home label.

### Webmaster Tags

Output verification meta tags in `wp_head` by reading `general.google_verify` and `general.bing_verify` from settings. This hooks into the same `wp_head` action used by 003-frontend-meta-output (priority 1 for verification tags to appear early).

### Link Modifier

Filter `the_content` to parse anchor tags and add `rel="nofollow"` and/or `target="_blank" rel="noopener"` to external links based on settings. Uses DOM parsing (regex on `<a>` tags) to avoid breaking existing attributes.

### Strip Category Base

Hook into `category_rewrite_rules` and `request` filters to remove `/category/` prefix from URLs and handle redirects from old URLs.

## Files to Create/Modify

### New Files
```
src/PHP/Frontend/Breadcrumbs.php     - Breadcrumb trail builder, shortcode handler, JSON-LD output
src/PHP/Frontend/WebmasterTags.php   - Google/Bing verification meta tag output
src/PHP/Frontend/LinkModifier.php    - Nofollow external links, new window external links
src/PHP/Frontend/CategoryBase.php    - Strip category base rewrite rules
```

### Modified Files
```
src/PHP/Plugin.php                   - Register shortcode, hook Frontend classes into wp_head/the_content
```

## Architecture

```
Plugin.php
  ├── new Breadcrumbs()        → hooks: init (register shortcode), wp_head (JSON-LD)
  ├── new WebmasterTags()      → hooks: wp_head (verification meta tags)
  ├── new LinkModifier()       → hooks: the_content (modify external links)
  └── new CategoryBase()       → hooks: init (rewrite rules), template_redirect (old URL redirect)
```

### Breadcrumb Trail Building Logic

1. Always start with Home item (label/URL from settings)
2. For singular posts: Home > Primary Category > Post Title
3. For singular pages: Home > Parent Page(s) > Page Title
4. For singular CPT: Home > CPT Archive > Post Title
5. For category archive: Home > Parent Category(s) > Category
6. For tag archive: Home > Tag
7. For CPT archive: Home > CPT Archive Label
8. For search: Home > "Search: {query}"
9. For 404: Home > "Not Found"

### JSON-LD Schema

```json
{
  "@context": "https://schema.org",
  "@type": "BreadcrumbList",
  "itemListElement": [
    {
      "@type": "ListItem",
      "position": 1,
      "name": "Home",
      "item": "https://example.com/"
    }
  ]
}
```
