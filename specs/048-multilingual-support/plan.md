# 048 — Multilingual Support — Architecture Plan

## 1. Technical Decisions

| Decision | Choice | Rationale |
|----------|--------|-----------|
| Integration Pattern | Bridge classes mapped in a `ProviderRegistry` | Isolates dependency logic so core doesn't break if a third-party plugin updates |
| Sitemap output | `<xhtml:link>` nodes inline with parent `<url>` | Google's recommended way for multilingual sitemaps |
| Filterable output | `statute_seo_hreflang_links` | Allows edge cases or custom translation plugins to hook in |

## 2. Directory Structure

```
src/PHP/Multilingual/
├── MultilingualService.php    ← Bootstrapper and output orchestrator
├── ProviderInterface.php      ← Interface: get_translations($post_id), get_current_language()
├── PolylangProvider.php       ← Polylang logic
├── WpmlProvider.php           ← WPML logic
└── TranslatePressProvider.php ← TranslatePress logic
```

## 3. Core Logic Flow

### Frontend Hreflang
1. `FrontendController` fires its standard meta hook.
2. `MultilingualService` hooks in at priority 90.
3. Checks active provider.
4. Calls `$provider->get_translations( get_the_ID() )`.
5. Iterates over result `[ 'en-US' => 'https://...', 'fr-FR' => 'https://...' ]`.
6. Echos `<link rel="alternate" hreflang="xx" href="..." />`.

### Sitemap Hreflang
1. `Sitemap\UrlBuilder` generates a `<url>` block for a post.
2. Filters `statute_seo_sitemap_url_nodes`.
3. `MultilingualService` intercepts this filter.
4. Checks `$provider->get_translations( $post_id )`.
5. Injects `xhtml:link` nodes into the XML structure.

## 4. Testing Strategy
- Mock `$provider->get_translations()` locally to verify HTML and XML output.
- Install actual Polylang free in local env to verify `pll_get_post_translations` mapping.
