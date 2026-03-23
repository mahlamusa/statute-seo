# 013 - Onboarding Wizard

## Overview

First-time setup wizard shown after plugin activation when no settings have been configured. Guides users through essential configuration steps.

## Requirements

### Wizard Trigger

- [ ] Show wizard when plugin is activated and `seo_maestro_onboarding_complete` option is not set
- [ ] Redirect from main plugin admin page to wizard page on first visit
- [ ] Do not show wizard if settings already exist (existing installation / re-activation)
- [ ] Store `seo_maestro_onboarding_complete` option when wizard finishes or is skipped

### Wizard Steps

1. **Welcome** - Brief introduction to SEO Maestro, what it does, and what the wizard will configure
2. **API Key Setup** - Input field for OpenAI API key with a "Test Connection" button that validates the key against the OpenAI API; show success/error feedback
3. **Post Type Selection** - Checkboxes for which post types to enable SEO optimization on (populated from registered public post types); default: post, page
4. **Migration Detection** - Auto-detect installed SEO plugins (Rank Math, Yoast, AIO SEO) and offer one-click migration; show "No SEO plugins detected" if none found; allow skip
5. **Done** - Confirmation screen with summary of configured settings and link to dashboard

### UX

- [ ] Step indicator showing current position (e.g., step 2 of 5)
- [ ] Back/Next navigation between steps
- [ ] "Skip Setup" button visible on every step to go directly to the dashboard
- [ ] Settings saved incrementally per step (not all-or-nothing at the end)
- [ ] Responsive layout that works on mobile admin screens

### Technical

- [ ] Wizard is a hidden admin page (not visible in the sidebar menu)
- [ ] Separate Vite entry point (`assets/js/entries/onboarding.js`) to avoid loading wizard JS on other pages
- [ ] Reuse existing REST endpoints for settings save and migration where possible
- [ ] API key test can reuse `OpenAIService` or call a lightweight OpenAI endpoint (e.g., list models)

## Dependencies

- **Depends on**: 007-editor-panel-enhancements, 008-dashboard-redesign (wizard configures settings surfaced in dashboard and editor)
- **Blocks**: none

## Acceptance Criteria

1. Fresh plugin activation redirects admin to the onboarding wizard
2. Each step saves its data independently via REST API
3. API key validation provides clear success/error feedback
4. Migration detection correctly identifies Rank Math, Yoast, and AIO SEO
5. Completing or skipping the wizard sets the completion flag and redirects to dashboard
6. Re-activating the plugin with existing settings does not trigger the wizard
7. Wizard renders correctly on desktop and mobile admin screens
