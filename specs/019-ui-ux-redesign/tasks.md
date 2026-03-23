# 019 - UI/UX Comprehensive Redesign - Tasks

**Skills to use:** critique, polish, typeset, arrange, colorize, harden, adapt, delight, audit

---

## Phase 1: Audit (use /critique and /audit skills)

- [ ] Run /critique on Dashboard.vue - evaluate visual hierarchy, data visualization, layout (`critique`) **[M]**
- [ ] Run /critique on Settings.vue - evaluate form UX, navigation, feedback patterns (`critique`) **[M]**
- [ ] Run /critique on SiteAuditor.vue - evaluate results presentation, scannability (`critique`) **[M]**
- [ ] Run /critique on editor-seo-panel.js - evaluate sidebar UX, tab structure, density (`critique`) **[M]**
- [ ] Run /critique on RoleManager.vue, Logs.vue, Migrations.vue, OnboardingWizard.vue (`critique`) **[M]**
- [ ] Run /audit on all pages for accessibility: WCAG AA, keyboard nav, ARIA, focus management (`audit`) **[L]**

## Phase 2: Design System (use /colorize and /typeset skills)

- [ ] Establish color palette: primary, secondary, success, warning, error, neutral scale (`colorize`) **[M]**
- [ ] Define typography scale: h1-h6, body, caption, label sizes and weights (`typeset`) **[M]**
- [ ] Define spacing system: 4px/8px grid, standard padding/margin tokens (`arrange`) **[S]**
- [ ] Create CSS custom properties (variables) for the design system (`frontend-design`) **[M]**

## Phase 3: Redesign Pages (use /polish, /arrange, /adapt, /delight, /harden skills)

- [ ] Redesign Dashboard.vue - improve charts, health metrics, timeline, quick actions (`frontend-design`, `polish`, `arrange`) **[L]**
- [ ] Redesign Settings.vue - improve form layout, add validation feedback, unsaved indicator (`polish`, `harden`) **[L]**
- [ ] Redesign SiteAuditor.vue - improve results display, issue cards, progress (`polish`, `arrange`) **[M]**
- [ ] Redesign RoleManager.vue - improve table with Ant Design Table, better mobile (`polish`, `adapt`) **[M]**
- [ ] Redesign Logs.vue - improve log display, add filtering, better data formatting (`polish`, `arrange`) **[M]**
- [ ] Redesign Migrations.vue - improve detection display, progress, history (`polish`) **[M]**
- [ ] Redesign StatusTools.vue - improve tab layout, consistent styling (`polish`) **[S]**
- [ ] Redesign OnboardingWizard.vue - improve step visuals, add illustrations, smooth transitions (`delight`, `polish`) **[M]**
- [ ] Polish editor-seo-panel.js - improve tab transitions, compact layout, visual hierarchy (`polish`, `typeset`) **[L]**
- [ ] Polish editor-seo-panel.css - add CSS custom properties, improve consistency (`colorize`) **[M]**

## Phase 4: States & Responsiveness (use /harden and /adapt skills)

- [ ] Add empty states to all pages (Dashboard no data, Logs empty, Site Auditor never run, etc.) (`harden`) **[M]**
- [ ] Add error states with helpful messages and retry actions (`harden`) **[M]**
- [ ] Add skeleton loading states where appropriate (Dashboard cards, tables) (`harden`) **[M]**
- [ ] Implement responsive breakpoints: 768px tablet, 480px mobile (`adapt`) **[L]**
- [ ] Tables convert to cards on mobile (`adapt`) **[M]**
- [ ] Test and fix keyboard navigation on all interactive elements (`audit`) **[M]**

## Phase 5: Delight (use /delight and /animate skills)

- [ ] Add subtle transitions on page load (fade-in for cards) (`delight`) **[S]**
- [ ] Add micro-interactions on buttons (hover, active states) (`delight`) **[S]**
- [ ] Add smooth transitions between settings sections (`delight`) **[S]**
- [ ] Add success animations on save/optimize actions (`delight`) **[S]**
