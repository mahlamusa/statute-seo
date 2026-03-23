# 009 - Content Optimizer UX

## Overview

Redesign the Content Optimizer page to add search/filtering, before/after comparison views, bulk operation progress tracking, inline expandable audit details, sorting, and CSV export of SEO data.

## Dependencies

- **Depends on:** 003-frontend-meta-output (optimizer shows meta output status)
- **Blocks:** none

## Requirements

### R1: Search and Filter

- Text search by post title (debounced, 300ms)
- Filter by post type (dropdown: All, Post, Page, custom post types)
- Filter by SEO score range (slider or preset: All, 0-40, 41-70, 71-100)
- Filter by optimization status (All, Optimized, Not Optimized, Needs Re-optimization)
- Filters persist in URL query params so they survive page reloads
- Clear all filters button

### R2: Before/After Comparison View

- When an optimization completes for a post, show a comparison drawer/modal
- Side-by-side display:
  - Before: previous SEO title, meta description, focus keywords, SEO score
  - After: new SEO title, meta description, focus keywords, new SEO score
- Diff highlighting: changed text highlighted in green (new) / red (old)
- "Accept" and "Revert" buttons (revert restores pre-optimization meta)
- Comparison data stored temporarily in post meta or returned from the optimize endpoint

### R3: Bulk Optimize Progress

- When bulk optimize is triggered, show a progress indicator
- Progress bar showing: X of Y posts completed
- Real-time updates via polling (every 3 seconds) or SSE
- Per-post status: pending, in progress, completed, failed
- Cancel button to abort remaining items
- Summary when complete: X succeeded, Y failed

### R4: Inline SEO Score with Expandable Audit Details

- Each row shows the SEO score inline (color-coded tag, as currently)
- Clicking the score or an expand icon reveals audit details for that post
- Expanded view shows: audit criteria grouped by section (basic_seo, additional, title_readability, content_readability) with pass/fail/warning status per criterion
- Collapsible back to the row

### R5: Sorting

- Sort by: Title (A-Z, Z-A), SEO Score (high-low, low-high), Date (newest, oldest), Post Type
- Default sort: Date newest first
- Sort indicator arrows on column headers
- Server-side sorting via REST API params

### R6: CSV Export

- "Export CSV" button exports all posts matching current filters
- CSV columns: ID, Title, Type, SEO Score, SEO Title, Meta Description, Focus Keywords, Optimized (Yes/No), Last Audit Date
- Export respects current filter/search state
- Download triggers a browser file download (no server file storage)

## Acceptance Criteria

1. Search results update within 500ms of typing (after 300ms debounce)
2. Filters are reflected in the URL and restored on page load
3. Before/after comparison correctly shows the diff between old and new values
4. Revert button restores previous meta values via API
5. Bulk progress indicator accurately reflects completion count
6. Expanded audit details match the audit results for that post
7. CSV export contains correct data for all visible/filtered posts
8. Table handles 500+ posts without performance degradation (pagination, lazy loading)
