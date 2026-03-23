# 019 - UI/UX Comprehensive Redesign

**Priority:** P1
**Depends on:** All previous specs (uses existing pages)
**Blocks:** none

---

## Problem Statement

The plugin's admin UI was built incrementally across multiple implementation phases. While functional, the pages lack visual consistency, polish, and modern design patterns. This spec covers a comprehensive UI/UX audit and redesign of ALL admin pages using frontend design best practices.

---

## Pages to Audit & Redesign

1. **Dashboard** (`assets/js/pages/Dashboard.vue`) - Score charts, health metrics, timeline
2. **Site Auditor** (`assets/js/pages/SiteAuditor.vue`) - Audit results, issue lists
3. **Status & Tools** (`assets/js/pages/StatusTools.vue`) - Tabs: Migrations, Logs, Scheduled Actions
4. **Migrations** (`assets/js/pages/Migrations.vue`) - Plugin detection, migration history
5. **Logs** (`assets/js/pages/Logs.vue`) - Activity log table
6. **Scheduled Actions** (`assets/js/pages/ScheduledActions.vue`) - Job queue view
7. **Role Manager** (`assets/js/pages/RoleManager.vue`) - Role/capability matrix
8. **Settings** (`assets/js/pages/Settings.vue`) - Multi-section settings form
9. **Onboarding Wizard** (`assets/js/pages/OnboardingWizard.vue`) - Setup wizard
10. **Block Editor Panel** (`assets/js/editor-seo-panel.js`) - SEO sidebar with tabs

---

## Design Skills to Apply

Each page should be improved using these design quality passes:

### /critique
- Evaluate visual hierarchy, information architecture, emotional resonance
- Identify what's working and what needs improvement

### /polish
- Fix alignment, spacing, consistency issues
- Ensure pixel-perfect details

### /typeset
- Improve font choices, hierarchy, sizing, weight consistency
- Ensure readability

### /arrange
- Improve layout, spacing, visual rhythm
- Fix monotonous grids, create intentional compositions

### /colorize
- Add strategic color for visual interest
- Ensure proper color contrast (WCAG AA)
- Create a cohesive color palette

### /harden
- Error states, loading states, empty states for all components
- Text overflow handling, responsive breakpoints
- Edge case resilience

### /adapt
- Responsive design across screen sizes
- Consistent experience on desktop, tablet widths

### /delight
- Subtle animations, micro-interactions
- Moments of joy in the interface

### /audit (accessibility)
- WCAG AA compliance
- Keyboard navigation
- Screen reader compatibility
- Focus management
- Color contrast ratios

---

## Requirements

### R1: Design System Consistency
- Establish a consistent color palette, typography scale, spacing system
- All pages use the same visual language
- Ant Design Vue components used consistently (no custom HTML tables where Ant Table fits)

### R2: Dashboard Excellence
- Score distribution chart should be visually impactful
- Health metrics should use clear data visualization
- Timeline should feel alive and informative

### R3: Settings Page UX
- Clear visual hierarchy between setting groups
- Inline help text and validation feedback
- Unsaved changes indicator

### R4: Editor Panel Polish
- Compact, scannable layout
- Clear visual distinction between tabs
- Smooth transitions between states

### R5: Empty & Error States
- Every page has a designed empty state (not just "no data")
- Error states are helpful and actionable
- Loading states use skeleton screens where appropriate

### R6: Responsive Design
- All pages work at 768px and 480px breakpoints
- Tables become cards on mobile
- Sidebar navigation collapses gracefully

### R7: Accessibility
- All interactive elements keyboard accessible
- Focus indicators visible
- Color contrast meets WCAG AA (4.5:1 for text, 3:1 for large text)
- ARIA labels on all non-text interactive elements

---

## Acceptance Criteria

- [ ] All 10 pages/components have been audited and improved
- [ ] Consistent color palette applied across all pages
- [ ] Typography hierarchy is consistent (headings, body, labels, captions)
- [ ] Spacing system is consistent (8px grid)
- [ ] All pages have empty states, loading states, error states
- [ ] Responsive at 768px and 480px breakpoints
- [ ] WCAG AA color contrast on all text
- [ ] Keyboard navigation works on all interactive elements
