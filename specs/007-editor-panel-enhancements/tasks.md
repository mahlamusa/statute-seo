# 007 - Editor Panel Enhancements: Tasks

**Depends on:** 003-frontend-meta-output, 006-social-og-schema
**Blocks:** 013-onboarding-wizard

## Meta Registration

- [ ] Register new meta keys in MetaFields.php: `_seo_maestro_canonical_url`, `_seo_maestro_robots_noindex`, `_seo_maestro_robots_nofollow`, `_seo_maestro_schema_type` with sanitization and `show_in_rest` (wp-block-development) **[S]**
- [ ] Verify OG/Twitter meta keys from 006 are registered with `show_in_rest: true` for useEntityProp compatibility (wp-block-development) **[S]**

## Tab System

- [ ] Refactor `SeoMaestroSidebarContent` to use `wp.components.TabPanel` with General, Social, Advanced, Schema tabs (wp-block-development) **[M]**
- [ ] Move existing snippet preview, focus keywords, SEO score, and audit sections into General tab (wp-block-development) **[M]**
- [ ] Update meta hydration to include all new meta keys from server on load (wp-block-development) **[S]**

## Character Counts

- [ ] Create `CharacterCount` inline component with value/min/max props and green/yellow/red color coding (wp-block-development) **[S]**
- [ ] Attach character count to SEO title field (target 60) (wp-block-development) **[S]**
- [ ] Attach character count to meta description field (target 160) (wp-block-development) **[S]**

## SERP Snippet Preview

- [ ] Replace current basic snippet preview with Google SERP-style rendering: favicon, site name, breadcrumb URL, blue title, grey description (polish) **[M]**
- [ ] Add title truncation at 60 chars and description truncation at 160 chars with ellipsis (polish) **[S]**
- [ ] Add mobile/desktop preview toggle button (adapt) **[S]**
- [ ] Add CSS for SERP preview matching Google's current desktop styling (polish) **[S]**

## Social Preview Tab

- [ ] Build `SocialPreviewTab` component with Facebook OG preview card (polish) **[M]**
- [ ] Build Twitter card preview component (polish) **[S]**
- [ ] Add editable fields for OG title, OG description, OG image URL (wp-block-development) **[S]**
- [ ] Add editable fields for Twitter title, Twitter description, Twitter image URL (wp-block-development) **[S]**
- [ ] Implement fallback: show SEO title/description when social fields are empty (wp-block-development) **[S]**

## Advanced Tab

- [ ] Add canonical URL text input with placeholder showing post permalink (wp-block-development) **[S]**
- [ ] Add URL validation on blur for canonical URL field (harden) **[S]**
- [ ] Add robots meta checkboxes: noindex, nofollow (wp-block-development) **[S]**
- [ ] Add visual warning banner when noindex is checked (adapt) **[S]**
- [ ] Move existing H1 Tag and Geo Target fields into Advanced tab (wp-block-development) **[S]**

## Schema Tab

- [ ] Build schema type selector dropdown with options: Article, NewsArticle, BlogPosting, Product, FAQPage, HowTo, Recipe, Event, LocalBusiness, Person, Organization, WebPage, None (wp-block-development) **[M]**
- [ ] Build read-only JSON-LD preview that updates based on selected schema type and post data (wp-block-development) **[M]**

## Styling & Polish

- [ ] Add CSS for tab interface, character counts, social cards, schema preview, warning banners (polish) **[M]**
- [ ] Verify keyboard navigation works for tabs (arrow keys, tab key) (harden) **[S]**

## Verification

- [ ] Test all tabs save/restore meta correctly across page reloads (harden) **[M]**
- [ ] Verify no regressions to existing SEO score, audit criteria, or focus keyword functionality (harden) **[S]**
