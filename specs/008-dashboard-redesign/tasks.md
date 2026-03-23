# 008 - Dashboard Redesign: Tasks

**Depends on:** 005-site-auditor
**Blocks:** 013-onboarding-wizard

## Backend - REST Endpoints

- [ ] Add `GET /dashboard/score-distribution` endpoint to DashboardController.php with SQL query grouping scores into 5 ranges (frontend-design) **[M]**
- [ ] Add `GET /dashboard/content-health` endpoint with optimized/missingMeta/lowScore counts and percentages (frontend-design) **[M]**
- [ ] Add capability checks (`manage_options` or `seo_maestro_view_dashboard`) to new endpoints (critique) **[S]**

## Frontend - Chart Setup

- [ ] Add `chart.js` and `vue-chartjs` dependencies to package.json (frontend-design) **[S]**
- [ ] Create score distribution bar chart component using vue-chartjs (colorize) **[M]**
- [ ] Handle empty state (no posts with scores yet) with placeholder message (frontend-design) **[S]**

## Frontend - Content Health Overview

- [ ] Build content health section with 4 stat cards: optimized %, missing meta %, low score %, total posts (typeset) **[M]**
- [ ] Add progress ring or gauge visualization for each percentage (colorize) **[M]**
- [ ] Make each health card clickable, linking to Content Optimizer with appropriate filter (arrange) **[S]**

## Frontend - Site Audit Summary

- [ ] Build site audit summary card showing total/critical/warning/passed issue counts from 005 data (frontend-design) **[M]**
- [ ] Add last audit date and "Run Site Audit" button (frontend-design) **[S]**
- [ ] Add "View Full Report" link navigating to Site Auditor page (arrange) **[S]**

## Frontend - Quick Actions Panel

- [ ] Build quick actions panel with 3 action buttons: Bulk Audit, View Warnings, Generate Missing Meta (frontend-design) **[M]**
- [ ] Add confirmation modal before each action executes (critique) **[S]**
- [ ] Add loading/disabled states per button while action is in progress (frontend-design) **[S]**

## Frontend - Activity Timeline

- [ ] Replace basic table with vertical timeline component for recent activity (frontend-design) **[M]**
- [ ] Add icon mapping per action type (audit, optimize, migrate) (colorize) **[S]**
- [ ] Add relative timestamp display with full date on hover tooltip (typeset) **[S]**
- [ ] Add color-coded status indicators (green/red) (colorize) **[S]**

## Responsive Design

- [ ] Add responsive CSS: stack components vertically on mobile (<768px) (arrange) **[M]**
- [ ] Ensure chart resizes proportionally on all screen sizes (arrange) **[S]**
- [ ] Collapse quick actions into vertical layout on mobile (arrange) **[S]**

## Integration & Verification

- [ ] Wire all new components into Dashboard.vue with data fetching on mount (frontend-design) **[M]**
- [ ] Test dashboard with zero data (fresh install state) (critique) **[S]**
- [ ] Test dashboard with realistic data volumes (100+ posts) (critique) **[S]**
- [ ] Verify all responsive breakpoints render correctly (critique) **[S]**
