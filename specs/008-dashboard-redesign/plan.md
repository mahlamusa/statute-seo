# 008 - Dashboard Redesign: Technical Plan

## Current State

The dashboard (`assets/js/pages/Dashboard.vue`) is minimal:
- Three `a-statistic` cards: posts optimized, average SEO score, active jobs
- A basic `a-table` for recent activity (Post, Action, Status, Date columns)
- Data fetched from `GET /dashboard/stats` returning `{ stats, recent }`
- Uses Ant Design Vue components (`a-row`, `a-col`, `a-card`, `a-statistic`, `a-table`, `a-tag`)

The backend (`src/PHP/REST/DashboardController.php`) provides the stats endpoint.

## Architecture Decisions

- **Chart library**: Use Chart.js via `vue-chartjs` (lightweight, well-maintained, compatible with Vue 3). Alternative: custom SVG charts using `<svg>` elements directly for zero-dependency approach. Decision: use Chart.js for reliability and maintainability.
- **Stay with Ant Design Vue**: Continue using `a-*` components for consistency with the rest of the admin UI.
- **New REST endpoint**: Add `GET /dashboard/score-distribution` and `GET /dashboard/content-health` to keep data fetching granular and cacheable.

## Files to Modify

### `assets/js/pages/Dashboard.vue`
- Complete redesign of the template
- Add chart component for score distribution (bar chart)
- Add content health section with stat cards and progress rings
- Add site audit summary card (consumes 005 audit data)
- Add quick actions panel with confirmation modals
- Replace table with timeline component for recent activity
- Add responsive CSS with media queries

### `src/PHP/REST/DashboardController.php`
- Add `GET /dashboard/score-distribution` endpoint
  - Query: `SELECT meta_value as score FROM wp_postmeta WHERE meta_key = '_seo_maestro_score'`
  - Group into ranges: 0-20, 21-40, 41-60, 61-80, 81-100
  - Return: `{ ranges: [ { label, count, color } ] }`
- Add `GET /dashboard/content-health` endpoint
  - Query posts with/without `_seo_maestro_title`, `_seo_maestro_meta_description`
  - Calculate optimized count (posts with `_seo_maestro_optimized_at` meta)
  - Return: `{ total, optimized, missingMeta, lowScore, percentages: { optimized, missingMeta, lowScore } }`
- Modify existing `/dashboard/stats` to include the new data or keep separate

### `assets/css/admin.css` (or scoped in Dashboard.vue)
- Chart container sizing
- Timeline component styles
- Responsive breakpoints
- Quick actions button group

### `package.json`
- Add `chart.js` and `vue-chartjs` as dependencies

## Component Structure

```
Dashboard.vue
  ScoreDistributionChart (bar chart)
  ContentHealthOverview
    HealthStatCard x4 (optimized, missing meta, low score, total)
  SiteAuditSummary (card with audit results from 005)
  QuickActionsPanel
    ActionButton x3 with confirmation modal
  ActivityTimeline
    TimelineEntry (icon, title, action, status, timestamp)
```

## API Response Shapes

### GET /dashboard/score-distribution
```json
{
  "ranges": [
    { "label": "Critical (0-20)", "min": 0, "max": 20, "count": 5, "color": "#d63638" },
    { "label": "Poor (21-40)", "min": 21, "max": 40, "count": 12, "color": "#e65100" },
    { "label": "Needs Work (41-60)", "min": 41, "max": 60, "count": 25, "color": "#dba617" },
    { "label": "Good (61-80)", "min": 61, "max": 80, "count": 30, "color": "#00a32a" },
    { "label": "Excellent (81-100)", "min": 81, "max": 100, "count": 8, "color": "#006b1f" }
  ]
}
```

### GET /dashboard/content-health
```json
{
  "total": 80,
  "optimized": 45,
  "missingMeta": 15,
  "lowScore": 17,
  "percentages": { "optimized": 56.25, "missingMeta": 18.75, "lowScore": 21.25 }
}
```

## Key Implementation Details

1. **Score distribution query**: Single query using `wp_postmeta` joined to `wp_posts` (only published posts), grouped with CASE/WHEN for ranges
2. **Content health**: Multiple count queries with `meta_query` or direct SQL for performance
3. **Timeline**: Reuse existing `recent` data from `/dashboard/stats` but add icon mapping and relative timestamp formatting using `dayjs` or simple relative time helper
4. **Quick actions**: POST requests to existing bulk endpoints; show `a-modal` confirmation before each action; use loading states per button
5. **Chart.js config**: Horizontal bar chart, no legend (labels on Y axis), tooltip with count

## Testing Strategy

- Verify chart renders with zero data (empty state)
- Verify percentages are correct with known data sets
- Test responsive layout at 375px, 768px, 1024px, 1440px
- Test quick actions with confirmation dismiss (should not trigger)
- Verify timeline entries display correct relative timestamps
