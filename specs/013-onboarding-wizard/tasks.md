# 013 - Onboarding Wizard: Tasks

**Depends on**: 007-editor-panel-enhancements, 008-dashboard-redesign

## Backend

- [ ] Add hidden admin page for onboarding wizard in `Admin.php` (no sidebar menu item) (`wp-plugin-development`) - **S**
- [ ] Add redirect logic in `Admin.php` to send first-time admins to the wizard page (`wp-plugin-development`) - **S**
- [ ] Register `seo_maestro_onboarding_complete` option on plugin activation in `Plugin.php` (`wp-plugin-development`) - **S**
- [ ] Add API key validation endpoint or client-side proxy for testing OpenAI connection (`wp-plugin-development`) - **M**

## Frontend - Setup

- [ ] Create `assets/js/entries/onboarding.js` Vite entry point (`frontend-design`) - **S**
- [ ] Add onboarding entry to `vite.config.js` build configuration (`frontend-design`) - **S**
- [ ] Create `assets/js/pages/OnboardingWizard.vue` main container with step navigation and progress indicator (`frontend-design`, `onboard`) - **M**

## Frontend - Steps

- [ ] Create `assets/js/pages/onboarding/WelcomeStep.vue` - introduction copy, plugin overview, get-started CTA (`frontend-design`, `marketing-skills:copywriting`, `delight`) - **M**
- [ ] Create `assets/js/pages/onboarding/ApiKeyStep.vue` - API key input field, "Test Connection" button with success/error feedback (`frontend-design`, `onboard`) - **M**
- [ ] Create `assets/js/pages/onboarding/PostTypesStep.vue` - checkbox list of public post types, fetched from REST API (`frontend-design`, `onboard`) - **S**
- [ ] Create `assets/js/pages/onboarding/MigrationStep.vue` - auto-detect installed SEO plugins, offer one-click migration, skip if none found (`frontend-design`, `onboard`) - **M**
- [ ] Create `assets/js/pages/onboarding/DoneStep.vue` - summary of configured settings, link to dashboard (`frontend-design`, `delight`, `marketing-skills:copywriting`) - **S**

## UX & Navigation

- [ ] Implement step indicator component showing current step out of total (`frontend-design`) - **S**
- [ ] Implement Back/Next button navigation with per-step validation (`frontend-design`) - **S**
- [ ] Add "Skip Setup" button on every step that sets completion flag and redirects to dashboard (`frontend-design`, `onboard`) - **S**
- [ ] Save settings incrementally on each "Next" click via existing REST endpoints (`frontend-design`) - **M**
- [ ] Ensure responsive layout for mobile admin screens (`frontend-design`) - **S**

## Testing

- [ ] Verify fresh activation triggers wizard redirect (`wp-plugin-development`) - **S**
- [ ] Verify re-activation with existing settings skips wizard (`wp-plugin-development`) - **S**
- [ ] Verify skip button sets completion flag correctly (`wp-plugin-development`) - **S**
