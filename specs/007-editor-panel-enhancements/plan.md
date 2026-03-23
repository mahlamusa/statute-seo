# 007 - Editor Panel Enhancements: Technical Plan

## Current State

The editor panel (`assets/js/editor-seo-panel.js`) is a single vanilla JS file using `wp.element.createElement` (no JSX). It contains:
- `HeaderScoreBadge` - injects score into editor header
- `SeoMaestroSidebarContent` - main sidebar with preview, snippet edit, focus keywords, SEO score, collapsible audit sections, and an Advanced panel (H1, Geo Target)
- All meta is read/written via `useEntityProp('postType', postType, 'meta')`

The CSS lives in `assets/css/editor-seo-panel.css`.

Meta field registration is in `src/PHP/Meta/MetaFields.php`.

## Architecture Decisions

- **Keep vanilla JS + wp.element**: The file is already established in this pattern. Converting to JSX/build would be a separate effort. Continue using `el()` calls.
- **Tab system**: Use `wp.components.TabPanel` for the General | Social | Advanced | Schema tabs. This is a standard Gutenberg component.
- **No new npm dependencies**: Use only `wp.components` and `wp.element` APIs.

## Files to Modify

### `assets/js/editor-seo-panel.js`
- Refactor `SeoMaestroSidebarContent` to use `TabPanel` with 4 tabs
- **General tab**: Move existing snippet preview, snippet edit, focus keywords, SEO score, audit sections here
- **Social tab**: New `SocialPreviewTab` component
  - `OGPreviewCard` - Facebook-style card preview
  - `TwitterPreviewCard` - Twitter-style card preview
  - Editable fields for OG/Twitter title, description, image
- **Advanced tab**: Expand existing Advanced panel
  - Keep H1 Tag and Geo Target fields
  - Add canonical URL field with URL validation
  - Add robots meta checkboxes (noindex, nofollow) with warning notice
- **Schema tab**: New `SchemaTab` component
  - Schema type `SelectControl` dropdown
  - Read-only JSON-LD preview textarea
- Add `CharacterCount` helper component used by SEO title and meta description fields
- Refactor snippet preview to use Google SERP styling with favicon, breadcrumb URL, proper fonts
- Add mobile/desktop toggle button for snippet preview

### `assets/css/editor-seo-panel.css`
- Add styles for tabbed interface
- Add styles for character count indicators (green/yellow/red)
- Add styles for Google SERP snippet preview (`.seo-maestro-serp-title`, `.seo-maestro-serp-url`, `.seo-maestro-serp-desc`)
- Add styles for social preview cards (Facebook card, Twitter card)
- Add styles for schema JSON-LD preview
- Add warning banner style for noindex

### `src/PHP/Meta/MetaFields.php`
- Register new meta keys (if not already registered by 006):
  - `_seo_maestro_canonical_url` (string)
  - `_seo_maestro_robots_noindex` (boolean)
  - `_seo_maestro_robots_nofollow` (boolean)
  - `_seo_maestro_schema_type` (string)
  - `_seo_maestro_og_title`, `_seo_maestro_og_description`, `_seo_maestro_og_image` (string) - from 006
  - `_seo_maestro_twitter_title`, `_seo_maestro_twitter_description`, `_seo_maestro_twitter_image` (string) - from 006
- Add sanitization callbacks for each new field
- Ensure `show_in_rest` is true for all fields so `useEntityProp` works

## Component Hierarchy (after refactor)

```
SeoMaestroPlugin
  HeaderScoreBadge
  PluginSidebar
    SeoMaestroSidebarContent
      TabPanel
        GeneralTab
          SerpSnippetPreview (enhanced)
            SnippetEditFields
              CharacterCount (title)
              CharacterCount (description)
          FocusKeywordBlock
          SeoScorePanel
          CollapsibleAuditSection x4
        SocialTab
          OGPreviewCard
          OGEditFields
          TwitterPreviewCard
          TwitterEditFields
        AdvancedTab
          CanonicalUrlField
          RobotsMetaCheckboxes
          H1TagField
          GeoTargetField
        SchemaTab
          SchemaTypeSelector
          JsonLdPreview
```

## Key Implementation Details

1. **Character count**: Simple inline component that takes `value`, `min`, `max` props and renders `{length}/{max}` with color styling
2. **SERP preview**: Uses CSS to replicate Google's current desktop SERP layout (as of 2024). Favicon placeholder, site name from `window.seoMaestroEditor.siteName`, breadcrumb URL
3. **Social previews**: Static mockup cards styled to match Facebook's link preview and Twitter's summary card layouts. Image shown as thumbnail if URL available.
4. **Schema JSON-LD preview**: Generated client-side from selected schema type + post title/description. Read-only `<pre>` block.
5. **Meta hydration**: Extend the existing `hydratedRef` pattern to also fetch the new meta keys from the server on load.

## Testing Strategy

- Manual testing in block editor for each tab
- Verify meta persistence by saving, reloading, and checking values
- Test character count color transitions at boundary values
- Verify snippet preview truncation at correct lengths
- Test keyboard navigation through tabs
- Verify no regressions in SEO score or audit functionality
