# 019 - UI/UX Comprehensive Redesign - Plan

---

## Approach

Use the frontend design skills in a structured pipeline:

1. **Critique first** - Understand what's broken before fixing
2. **Establish system** - Colors, type, spacing before individual pages
3. **Redesign systematically** - Apply polish, arrange, adapt to each page
4. **Harden** - Add missing states (empty, error, loading)
5. **Delight** - Add micro-interactions and animations last

## Files to Modify

All Vue pages in `assets/js/pages/`:
- Dashboard.vue, Settings.vue, SiteAuditor.vue, RoleManager.vue
- Logs.vue, Migrations.vue, StatusTools.vue, ScheduledActions.vue
- OnboardingWizard.vue

Editor panel:
- assets/js/editor-seo-panel.js
- assets/css/editor-seo-panel.css

## Files to Create

- `assets/css/design-system.css` - CSS custom properties for colors, typography, spacing
- This file is imported by all Vue entry points and the editor panel

## Design Principles

1. **Consistency over novelty** - Use Ant Design Vue components as intended, don't fight the framework
2. **Information density** - SEO tools need to show lots of data; use progressive disclosure (expandable sections, tabs)
3. **Actionable UI** - Every data point should lead to an action (score -> audit, issue -> fix link)
4. **WordPress harmony** - The plugin should feel like a natural extension of WordPress admin, not a foreign app
