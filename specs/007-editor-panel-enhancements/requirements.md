# 007 - Editor Panel Enhancements

## Overview

Enhance the block editor SEO sidebar panel with character count indicators, social preview tabs, schema type selection, canonical URL, robots meta controls, and an improved Google SERP-style snippet preview.

## Dependencies

- **Depends on:** 003-frontend-meta-output (meta fields must be rendered on frontend), 006-social-og-schema (OG/Twitter fields and schema types must exist in post meta)
- **Blocks:** 013-onboarding-wizard

## Requirements

### R1: Character Count Indicators

- Display live character count for the SEO title field with target of 60 characters
- Display live character count for the meta description field with target of 160 characters
- Color coding:
  - Green: within optimal range (title: 30-60, description: 120-160)
  - Yellow: slightly over (title: 61-70, description: 161-180)
  - Red: significantly over (title: >70, description: >180) or too short (title: <30, description: <120)
- Count updates in real time as the user types

### R2: OG/Twitter Preview Tab

- Add a tabbed interface to the sidebar: General | Social | Advanced | Schema
- Social tab shows:
  - Facebook OG preview card (title, description, image thumbnail)
  - Twitter card preview (title, description, image thumbnail)
  - Editable fields for OG title, OG description, OG image
  - Editable fields for Twitter title, Twitter description, Twitter image
- Fields read/write from meta keys established in 006-social-og-schema (`_seo_maestro_og_title`, `_seo_maestro_og_description`, `_seo_maestro_og_image`, `_seo_maestro_twitter_title`, `_seo_maestro_twitter_description`, `_seo_maestro_twitter_image`)
- Fallback: if social fields are empty, preview shows SEO title/description

### R3: Schema Type Selector

- Schema tab contains a dropdown to select schema type for the post
- Options: Article, NewsArticle, BlogPosting, Product, FAQPage, HowTo, Recipe, Event, LocalBusiness, Person, Organization, WebPage, None
- Stores value in `_seo_maestro_schema_type` post meta
- Shows a read-only JSON-LD preview of what will be output based on selection

### R4: Canonical URL Field

- Advanced tab contains a canonical URL text input
- Stores value in `_seo_maestro_canonical_url` post meta
- Placeholder shows the default canonical (post permalink)
- Validates as a valid URL on blur

### R5: Robots Meta Checkboxes

- Advanced tab contains checkboxes:
  - noindex - Prevent search engines from indexing this page
  - nofollow - Prevent search engines from following links on this page
- Stores values in `_seo_maestro_robots_noindex` and `_seo_maestro_robots_nofollow` post meta (boolean)
- Visual warning when noindex is checked: "This page will not appear in search results"

### R6: Improved Snippet Preview

- Replace the current basic snippet preview with a Google SERP-style rendering
- Show favicon + site name row, breadcrumb-style URL, blue title link, grey description
- Match current Google desktop SERP styling (font sizes, colors, spacing)
- Title truncation at ~60 chars with ellipsis, description at ~160 chars
- Mobile SERP preview toggle (narrower width, adjusted font sizes)

## Acceptance Criteria

1. All character counts update in real time without performance lag
2. Tab navigation works with keyboard (arrow keys, tab)
3. Social preview cards visually resemble actual Facebook/Twitter card layouts
4. Schema selector persists across saves and page reloads
5. Canonical URL field validates input and shows error for malformed URLs
6. Robots meta checkboxes save correctly and trigger a warning banner for noindex
7. Snippet preview matches Google SERP styling within reasonable fidelity
8. All new fields use `useEntityProp` for meta persistence (consistent with existing pattern)
9. No regressions to existing SEO score, audit criteria, or focus keyword functionality
