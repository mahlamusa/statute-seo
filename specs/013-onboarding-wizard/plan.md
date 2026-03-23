# 013 - Onboarding Wizard: Plan

## Approach

### Frontend

Build the wizard as a Vue 3 single-page app with a step-based UI. Each step is a component that manages its own form state and saves via existing REST endpoints.

Use a separate Vite entry point so the wizard JS/CSS only loads on the onboarding page, not on every admin page.

### Backend

Add a hidden admin page (no menu item) that loads the onboarding Vue app. Modify `Admin.php` to check for the `seo_maestro_onboarding_complete` option and redirect to the wizard page if not set.

Reuse existing REST endpoints where possible:
- Settings save: `POST /seo-maestro/v1/settings`
- Migration detect: `GET /seo-maestro/v1/migration/detect`
- Migration run: `POST /seo-maestro/v1/migration/migrate`

Add one new lightweight endpoint for API key validation (or handle client-side).

## Files to Create/Modify

### New Files
```
assets/js/pages/OnboardingWizard.vue          - Main wizard container with step management
assets/js/pages/onboarding/WelcomeStep.vue    - Step 1: Welcome introduction
assets/js/pages/onboarding/ApiKeyStep.vue     - Step 2: OpenAI API key input + test
assets/js/pages/onboarding/PostTypesStep.vue  - Step 3: Post type selection
assets/js/pages/onboarding/MigrationStep.vue  - Step 4: SEO plugin detection + migrate
assets/js/pages/onboarding/DoneStep.vue       - Step 5: Summary + go to dashboard
assets/js/entries/onboarding.js               - Vite entry point for onboarding page
```

### Modified Files
```
src/PHP/Admin.php          - Add hidden admin page, add redirect logic for first-time users
src/PHP/Plugin.php         - Register onboarding completion option on activation
vite.config.js             - Add onboarding entry point
```

## Architecture

### Step Flow

```
Welcome → API Key → Post Types → Migration Detection → Done
   ↑                                                      |
   └──────────── Skip (any step) ─────────────────────────┘
```

### State Management

Each step saves independently via REST API on "Next" click:
- Step 2 saves `api.openai_api_key` via settings endpoint
- Step 3 saves `optimization.post_types` via settings endpoint
- Step 4 triggers migration via migration endpoint (optional)
- Step 5 sets `seo_maestro_onboarding_complete` option

### Redirect Logic in Admin.php

```php
add_action('admin_init', function() {
    if (current_user_can('manage_options')
        && !get_option('seo_maestro_onboarding_complete')
        && !wp_doing_ajax()
        && !isset($_GET['page']) === 'seo-maestro-onboarding'
    ) {
        wp_safe_redirect(admin_url('admin.php?page=seo-maestro-onboarding'));
        exit;
    }
});
```

### API Key Validation

The API Key step sends a test request to OpenAI (e.g., `GET /v1/models` with the provided key) to verify it works before saving. This can be done client-side or via a small REST endpoint proxy.
