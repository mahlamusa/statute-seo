# 009 - Content Optimizer UX: Tasks

**Depends on:** 003-frontend-meta-output
**Blocks:** none

## Backend - Filter & Sort API

- [ ] Extend `GET /posts` in ContentController.php with `search`, `post_type`, `score_min`, `score_max`, `optimization_status`, `orderby`, `order` query params (frontend-design) **[L]**
- [ ] Add input validation and sanitization for all new query params (polish) **[S]**
- [ ] Add `GET /posts/{id}/audit-details` endpoint returning full audit criteria for a post (frontend-design) **[M]**

## Backend - Optimization Comparison & Revert

- [ ] Modify OptimizeContentJob to snapshot current meta into transient before optimization (optimize) **[M]**
- [ ] Modify `POST /posts/{id}/optimize` response to return `{ before, after }` comparison data (optimize) **[M]**
- [ ] Add `POST /posts/{id}/revert-optimization` endpoint to restore pre-optimization meta from transient (optimize) **[M]**

## Backend - Bulk Progress

- [ ] Add bulk operation transient tracking: store total/completed/failed counts during bulk optimize (optimize) **[M]**
- [ ] Add `GET /posts/bulk-status` endpoint returning current bulk operation progress (optimize) **[S]**
- [ ] Add cancellation support: `POST /posts/bulk-cancel` sets a flag checked by the job before processing each post (optimize) **[S]**

## Backend - CSV Export

- [ ] Add `GET /posts/export` endpoint returning CSV data respecting current filter params (frontend-design) **[M]**
- [ ] Include columns: ID, Title, Type, SEO Score, SEO Title, Meta Description, Focus Keywords, Optimized, Last Audit Date (frontend-design) **[S]**

## Frontend - Filter Bar

- [ ] Add search input with 300ms debounce above the table (frontend-design) **[S]**
- [ ] Add post type dropdown filter (frontend-design) **[S]**
- [ ] Add SEO score range filter (preset ranges: All, 0-40, 41-70, 71-100) (frontend-design) **[S]**
- [ ] Add optimization status filter (All, Optimized, Not Optimized) (frontend-design) **[S]**
- [ ] Add "Clear Filters" button (polish) **[S]**
- [ ] Sync filter state with URL query params; restore on page load (polish) **[M]**

## Frontend - Sorting

- [ ] Add sortable column headers for Title, SEO Score, Date, Type (frontend-design) **[S]**
- [ ] Pass orderby/order params to API and update table on sort change (frontend-design) **[S]**

## Frontend - Expandable Audit Details

- [ ] Add expandable row to table using `expandedRowRender` slot (frontend-design) **[M]**
- [ ] Fetch audit details lazily when row is expanded (optimize) **[S]**
- [ ] Display audit criteria grouped by section with pass/fail/warning icons (polish) **[M]**

## Frontend - Before/After Comparison

- [ ] Build comparison drawer component using `a-drawer` (frontend-design) **[M]**
- [ ] Display side-by-side before/after values with diff highlighting (delight) **[M]**
- [ ] Add "Accept" button that closes the drawer (polish) **[S]**
- [ ] Add "Revert" button that calls revert endpoint and refreshes row (polish) **[S]**

## Frontend - Bulk Progress

- [ ] Build bulk progress modal with progress bar showing X of Y completed (frontend-design) **[M]**
- [ ] Add polling (3s interval) to update progress in real time (optimize) **[S]**
- [ ] Add per-post status list (pending/in progress/completed/failed) (polish) **[S]**
- [ ] Add cancel button and completion summary (polish) **[S]**

## Frontend - CSV Export

- [ ] Add "Export CSV" button to filter bar (frontend-design) **[S]**
- [ ] Fetch filtered data from export endpoint and trigger browser download via Blob (optimize) **[S]**

## Verification

- [ ] Test filter combinations produce correct results (polish) **[S]**
- [ ] Test URL persistence: apply filters, reload, verify restored (polish) **[S]**
- [ ] Test before/after comparison and revert flow end-to-end (delight) **[M]**
- [ ] Test bulk progress with multiple posts (optimize) **[M]**
- [ ] Test CSV export matches displayed data (polish) **[S]**
