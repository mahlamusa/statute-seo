# 008 - Dashboard Redesign

## Overview

Redesign the SEO Maestro admin dashboard to provide actionable SEO insights including score distribution charts, content health overview, site audit summary, quick actions, and an improved activity timeline.

## Dependencies

- **Depends on:** 005-site-auditor (site audit summary card consumes auditor results)
- **Blocks:** 013-onboarding-wizard

## Requirements

### R1: SEO Score Distribution Chart

- Display a bar or pie chart showing the distribution of SEO scores across all posts
- Score ranges: 0-20 (Critical), 21-40 (Poor), 41-60 (Needs Work), 61-80 (Good), 81-100 (Excellent)
- Each range shows count of posts and is color coded (red, orange, yellow, green, dark green)
- Chart updates when navigating to the dashboard

### R2: Content Health Overview

- Summary cards or gauges showing:
  - % of posts optimized (have been through AI optimization at least once)
  - % of posts with missing meta (no SEO title or no meta description)
  - % of posts with low SEO scores (below 40)
  - Total number of posts tracked
- Each metric links to a filtered view in Content Optimizer (009)

### R3: Site Audit Summary Card

- Card showing the most recent site-wide audit results from 005-site-auditor
- Displays: total issues found, critical issues count, warnings count, passed checks count
- Shows date of last audit
- "Run Site Audit" button that triggers a new audit
- "View Full Report" link to the Site Auditor page

### R4: Quick Actions Panel

- Action buttons:
  - "Bulk Audit All Posts" - triggers audit for all unaudited posts
  - "View Warnings" - navigates to Content Optimizer filtered by low-score posts
  - "Generate Missing Meta" - triggers AI optimization for posts with empty SEO title/description
- Each button shows a confirmation before execution
- Buttons are disabled while the related action is in progress

### R5: Recent Activity Timeline

- Replace the current basic table with a vertical timeline layout
- Each entry shows: icon (audit/optimize/migrate), post title, action type, status (success/fail), timestamp
- Shows the last 20 activities
- Relative timestamps (e.g., "2 hours ago") with full date on hover
- Color-coded status indicators

### R6: Responsive Design

- All dashboard components stack vertically on mobile screens (<768px)
- Charts resize proportionally
- Cards use full width on small screens
- Quick actions collapse into a dropdown or vertical button group on mobile

## Acceptance Criteria

1. Score distribution chart renders correctly with real data from the REST API
2. Content health percentages are mathematically correct
3. Site audit summary shows data from the most recent completed audit
4. Quick action buttons execute their actions and show progress feedback
5. Activity timeline loads within 2 seconds for up to 100 entries
6. Dashboard is fully usable on screens down to 375px wide
7. All new API endpoints return correct data with proper capability checks
