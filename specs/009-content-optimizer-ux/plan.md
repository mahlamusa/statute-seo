# 009 - Content Optimizer UX: Technical Plan

## Current State

The Content Optimizer (`assets/js/pages/ContentOptimizer.vue`) is a basic page:
- Table with columns: Title, Type, SEO Score, Actions (Audit/Optimize buttons)
- Row selection for bulk optimize
- Data from `GET /posts` returning `{ posts, total }`
- No filtering, searching, sorting, or detailed views
- Uses Ant Design Vue: `a-card`, `a-table`, `a-button`, `a-space`, `a-tag`

The backend (`src/PHP/REST/ContentController.php`) provides the posts endpoint.

## Architecture Decisions

- **Server-side filtering/sorting**: All filter and sort operations happen server-side via query params to handle large post counts efficiently.
- **URL-based filter state**: Use Vue Router query params to persist filters. On mount, read from `route.query` to restore state.
- **Polling for bulk progress**: Use `setInterval` polling (3s) against a bulk operation status endpoint rather than SSE, for simplicity and WordPress compatibility.
- **Before/after data**: Store pre-optimization meta snapshot in a transient keyed by post ID before optimization runs. The optimize endpoint returns both old and new values.

## Files to Modify

### `assets/js/pages/ContentOptimizer.vue`
- Add filter bar above table: search input, post type select, score range select, status select
- Add sort controls via table column header click handlers
- Add expandable row for inline audit details
- Add before/after comparison drawer (Ant Design `a-drawer`)
- Add bulk progress modal with progress bar
- Add CSV export button and generation logic
- Add URL query param sync for filters

### `src/PHP/REST/ContentController.php`
- Extend `GET /posts` endpoint with query params:
  - `search` (string) - title search with `LIKE`
  - `post_type` (string) - filter by type
  - `score_min`, `score_max` (int) - SEO score range filter
  - `optimization_status` (string) - optimized/not_optimized/needs_reoptimization
  - `orderby` (string) - title/score/date/type
  - `order` (string) - asc/desc
- Add `GET /posts/{id}/audit-details` endpoint returning full audit criteria
- Modify `POST /posts/{id}/optimize` to return `{ before: {...}, after: {...} }` comparison data
- Add `POST /posts/{id}/revert-optimization` endpoint to restore pre-optimization meta
- Add `GET /posts/bulk-status` endpoint returning progress of current bulk operation
- Add `GET /posts/export` endpoint returning CSV-formatted data

### `src/PHP/Jobs/OptimizeContentJob.php`
- Before optimization, snapshot current meta into a transient: `seo_maestro_pre_optimize_{post_id}`
- After optimization, store completion status in bulk operation transient

## Component Structure

```
ContentOptimizer.vue
  FilterBar
    SearchInput (debounced)
    PostTypeSelect
    ScoreRangeSelect
    StatusSelect
    ClearFiltersButton
    ExportCsvButton
  PostsTable (a-table with expandable rows)
    ExpandedAuditDetails (per row)
  ComparisonDrawer (a-drawer)
    BeforeAfterDiff
    AcceptButton / RevertButton
  BulkProgressModal (a-modal)
    ProgressBar
    PerPostStatusList
    CancelButton
```

## Key Implementation Details

1. **Debounced search**: Use a `watchDebounced` or manual `setTimeout`/`clearTimeout` on the search input with 300ms delay before triggering API call
2. **URL sync**: On filter change, push to `router.replace({ query: { ...filters } })`. On mount, read `route.query` to initialize filter state.
3. **Expandable rows**: Use Ant Design's `expandedRowRender` slot on `a-table`. Fetch audit details lazily when row is expanded.
4. **Before/after diff**: Simple string comparison; wrap changed portions in `<span class="diff-added">` / `<span class="diff-removed">` using a word-level diff
5. **CSV export**: Fetch all matching posts from `GET /posts/export?...filters`, construct CSV string client-side, trigger download via `Blob` + `URL.createObjectURL`
6. **Bulk progress**: On bulk optimize start, store a transient `seo_maestro_bulk_{user_id}` with `{ total, completed, failed, post_statuses }`. Poll `GET /posts/bulk-status` every 3s until done.

## Testing Strategy

- Test filter combinations: search + type + score range
- Test URL persistence: apply filters, reload page, verify filters restored
- Test bulk optimize with 5 posts: verify progress updates and final summary
- Test revert: optimize a post, verify before/after, click revert, verify meta restored
- Test CSV export: verify column headers and data match displayed table
- Test with 0 results (empty state)
- Test expandable audit row loads correct data
