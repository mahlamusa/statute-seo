# AI-Powered WordPress SEO Plugin - Technical Architecture

## Project Overview

A production-grade WordPress plugin that leverages AI to automatically optimize content (posts, pages, WooCommerce products, and custom post types) for SEO and geographic targeting. The plugin detects and migrates existing SEO plugin data, integrates with external SEO audit services, and uses LLMs to generate optimized content variations.

## Technology Stack

### Frontend
- **Framework**: Vue 3 (Composition API)
- **Build Tool**: Vite
- **UI Library**: Ant Design Vue 4.x
- **HTTP Client**: Axios
- **State Management**: Pinia (minimal state needed)
- **CSS**: Tailwind CSS or Ant Design default theming

### Backend
- **Language**: PHP 8.0+
- **CMS**: WordPress 6.4+
- **API**: WordPress REST API
- **Task Scheduling**: Action Scheduler (WP Action Scheduler library)
- **AI Provider**: OpenAI API (GPT-4 Turbo recommended)
- **External Services**: 
  - Ahrefs API (SEO audits)
  - SEMrush API (alternative)
  - Moz API (alternative)

### Database
- WordPress post_meta (for SEO data storage)
- Custom options table for plugin settings
- Action Scheduler jobs table (WP Action Scheduler)

---

## Directory Structure

```
ai-seo-optimizer/
├── plugin.php                          # Plugin entry point
├── composer.json                       # PHP dependencies
├── package.json                        # Node dependencies
├── webpack.config.js / vite.config.js  # Build config
├── .env.example                        # Environment variables template
├── assets/
│   ├── js/
│   │   ├── main.js                     # Vue app entry
│   │   ├── api.js                      # Axios REST client
│   │   └── utils.js                    # Helper functions
│   ├── styles/
│   │   └── main.css                    # Global styles
│   └── dist/                           # Built artifacts (gitignored)
├── src/
│   ├── Vue/
│   │   ├── pages/
│   │   │   ├── Dashboard.vue           # Main dashboard
│   │   │   ├── Settings.vue            # Plugin settings
│   │   │   ├── ContentOptimizer.vue    # Bulk optimization UI
│   │   │   ├── Migrations.vue          # Plugin migration status
│   │   │   └── Logs.vue                # Operation logs
│   │   ├── components/
│   │   │   ├── SEOScore.vue            # SEO score display
│   │   │   ├── OptimizationForm.vue    # Form for SEO inputs
│   │   │   ├── AuditResults.vue        # Display audit findings
│   │   │   └── ProgressBar.vue         # Job progress indicator
│   │   └── App.vue                     # Root component
│   └── PHP/
│       ├── Plugin.php                  # Main plugin class
│       ├── Loader.php                  # Hook registration
│       ├── REST/
│       │   ├── SettingsController.php
│       │   ├── ContentController.php
│       │   ├── AuditController.php
│       │   └── MigrationController.php
│       ├── Services/
│       │   ├── OpenAIService.php       # LLM integration
│       │   ├── AuditService.php        # External audit APIs
│       │   ├── DetectionService.php    # Detect competitor plugins
│       │   ├── MigrationService.php    # Data migration logic
│       │   ├── OptimizationService.php # Core SEO optimization
│       │   └── StorageService.php      # Post meta management
│       ├── Jobs/
│       │   ├── MigratePluginDataJob.php
│       │   ├── OptimizeContentJob.php
│       │   ├── AuditContentJob.php
│       │   └── ApplyOptimizationsJob.php
│       ├── Hooks/
│       │   ├── Admin.php               # Admin hooks
│       │   ├── Frontend.php            # Frontend hooks
│       │   └── Content.php             # Content post hooks
│       ├── Utils/
│       │   ├── Logger.php
│       │   ├── Sanitizer.php
│       │   └── Validator.php
│       └── Meta/
│           └── MetaFields.php          # Post meta registration
├── includes/
│       └── class-wp-action-scheduler.php  # External library or composer vendor
├── templates/
│   ├── app.php                         # Root template (empty div mount point)
│   ├── settings.php                    # Settings page template
│   ├── dashboard.php                   # Dashboard page template
│   └── empty-mount.php                 # Reusable mount template
├── languages/
│   └── ai-seo-optimizer.pot            # Translation file
├── README.md
├── LICENSE
└── .gitignore
```

---

## Core Components & Workflows

### 1. Plugin Initialization (`plugin.php`)

```php
<?php
/**
 * Plugin Name: AI SEO Optimizer
 * Description: AI-powered SEO optimization for WordPress content
 * Version: 1.0.0
 * Author: Your Company
 * Requires: WordPress 6.4+, PHP 8.0+
 * License: GPL-2.0+
 */

defined('ABSPATH') || exit;

const AI_SEO_OPTIMIZER_VERSION = '1.0.0';
const AI_SEO_OPTIMIZER_DIR = __DIR__;
const AI_SEO_OPTIMIZER_URL = plugin_dir_url(__FILE__);

// Composer autoload
require_once AI_SEO_OPTIMIZER_DIR . '/vendor/autoload.php';

// Initialize plugin on plugins_loaded
add_action('plugins_loaded', function() {
    \AISEOOptimizer\Plugin::getInstance()->boot();
});
```

### 2. REST API Endpoints

All endpoints require `manage_options` capability and valid nonce.

#### Settings Endpoints
```
GET/POST /wp-json/ai-seo/v1/settings
GET/POST /wp-json/ai-seo/v1/settings/keys
POST /wp-json/ai-seo/v1/settings/test-api
```

#### Content Optimization Endpoints
```
GET /wp-json/ai-seo/v1/posts
GET /wp-json/ai-seo/v1/posts/{id}/seo-score
POST /wp-json/ai-seo/v1/posts/{id}/audit
POST /wp-json/ai-seo/v1/posts/{id}/optimize
POST /wp-json/ai-seo/v1/posts/bulk-optimize
```

#### Migration Endpoints
```
POST /wp-json/ai-seo/v1/migrations/detect
POST /wp-json/ai-seo/v1/migrations/start
GET /wp-json/ai-seo/v1/migrations/status
```

#### Audit Webhook
```
POST /wp-json/ai-seo/v1/webhooks/audit-complete
```

### 3. Vue.js Application Architecture

#### Main Entry Point (`src/Vue/App.vue`)
- Handles authentication via REST nonce
- Routes between Settings, Dashboard, ContentOptimizer, Migrations, Logs
- Manages global state for notifications and user preferences
- Initializes REST API client with proper headers

#### Settings Page (`src/Vue/pages/Settings.vue`)
- API key input fields (OpenAI, Ahrefs/SEMrush/Moz)
- Plugin detection and migration triggers
- Optimization preferences (auto-apply, geo-targeting, keyword limits)
- Post type selector (posts, pages, products, custom types)
- Content audit service selection

#### Dashboard (`src/Vue/pages/Dashboard.vue`)
- Overall SEO score distribution
- Recent optimizations
- Active migration jobs
- System status (API keys validity, quota usage)

#### Content Optimizer (`src/Vue/pages/ContentOptimizer.vue`)
- Filterable table of all content
- Individual post audit and optimization
- Bulk operation controls
- Before/after comparison display

#### Migrations (`src/Vue/pages/Migrations.vue`)
- Detected plugins list
- Migration progress tracking
- Rollback options (if applicable)

### 4. Background Job System (Action Scheduler)

Jobs are queued asynchronously and processed independently of request cycles.

#### MigratePluginDataJob
```php
// Triggered when user clicks "Migrate" for a detected plugin
// Reads plugin meta, transforms to standardized format
// Stores in plugin post meta
// Handles plugin-specific schema variations
```

#### OptimizeContentJob
```php
// Triggered per-post or bulk
// 1. Calls external audit API
// 2. Stores audit data
// 3. Queues AuditCompleteJob if webhook-based
// 4. Calls OpenAI with optimization prompt
// 5. Queues ApplyOptimizationsJob
```

#### AuditContentJob
```php
// Receives webhook from external audit service
// Processes audit results
// Stores findings in post meta
```

#### ApplyOptimizationsJob
```php
// If auto-apply enabled:
//   - Update post title
//   - Update post excerpt
//   - Update meta description
//   - Add/update keywords
//   - Add schema markup
// Emit notification to Vue dashboard
```

### 5. Plugin Detection & Migration

#### Detection Logic
```php
// Check for installed plugins via get_plugins()
$plugins = get_plugins();

$target_plugins = [
    'wordpress-seo/wp-seo.php' => 'yoast',
    'all-in-one-seo-pack/all_in_one_seo_pack.php' => 'aio',
    'seo-by-rank-math/rank-math.php' => 'rankmath',
    'seopress/seopress.php' => 'seopress',
];

foreach ($target_plugins as $plugin_file => $plugin_key) {
    if (isset($plugins[$plugin_file])) {
        // Queue detection notification
    }
}
```

#### Migration Data Mapping
```php
// Yoast → Standard
'_yoast_wpseo_title' → '_ai_seo_title'
'_yoast_wpseo_metadesc' → '_ai_seo_meta_description'
'_yoast_wpseo_focuskw' → '_ai_seo_focus_keywords'
'_rank_math_title' → '_ai_seo_title'
'_rank_math_description' → '_ai_seo_meta_description'
```

### 6. OpenAI Integration

#### Secure API Setup
```php
// In wp-config.php or .env
define('AI_SEO_OPENAI_KEY', getenv('OPENAI_API_KEY'));

// Service class uses wp_remote_post() for HTTP calls
// Never exposes key to frontend
```

#### Optimization Prompt Structure
```
You are an SEO expert. Analyze this content and SEO audit, then provide optimized:
1. Title (60 characters max)
2. Meta description (160 characters max)
3. H1 heading
4. Focus keywords (5 max)
5. Internal link suggestions

Content: [post_content]
Current SEO: [current_metadata]
Audit Findings: [external_audit_data]
Geographic Target: [geo_location]

Format response as JSON.
```

### 7. External SEO Audit Service Integration

#### Ahrefs Example
```php
POST https://api.ahrefs.com/v3/site-audit/start
{
  "target": "domain.com/page-slug",
  "callback_url": "https://mysite.com/wp-json/ai-seo/v1/webhooks/audit-complete"
}

// Ahrefs calls webhook with audit results
// Plugin processes and stores findings
```

#### Service Selection (Settings)
- Ahrefs (most comprehensive)
- SEMrush (alternative)
- Moz (alternative)
- Built-in lightweight analyzer (free option)

---

## Database Schema

### Post Meta Keys (Standardized)

```php
// Core SEO metadata
_ai_seo_title              // Optimized title
_ai_seo_meta_description   // Optimized meta description
_ai_seo_focus_keywords     // Focus keywords (JSON array)
_ai_seo_h1_tag             // Optimized H1
_ai_seo_internal_links     // Suggested internal links (JSON)
_ai_seo_geo_target         // Geographic target
_ai_seo_score              // SEO score (0-100)
_ai_seo_last_audit         // Last audit timestamp
_ai_seo_audit_data         // Full audit results (JSON)
_ai_seo_optimization_log   // History of optimizations (JSON)

// Plugin-specific legacy data (preserved during migration)
_ai_seo_migrated_from      // 'yoast', 'rankmath', etc.
_ai_seo_original_data      // Backup of original metadata
```

### Plugin Options

```php
// Settings table
ai_seo_settings:
  openai_api_key (encrypted)
  audit_service: 'ahrefs' | 'semrush' | 'moz' | 'builtin'
  audit_api_key (encrypted)
  auto_apply_optimizations: boolean
  geo_targeting_enabled: boolean
  post_types: array
  excluded_posts: array

ai_seo_licenses:
  openai_credits_used
  audit_service_quota

ai_seo_migrations:
  detected_plugins: array with status
  migration_history: array
```

---

## Vue.js & REST API Communication

### Axios Instance Setup
```javascript
// src/js/api.js
import axios from 'axios';

const api = axios.create({
  baseURL: '/wp-json/ai-seo/v1',
  headers: {
    'X-WP-Nonce': window.aiSeoOptimizer.nonce,
    'Content-Type': 'application/json'
  }
});

// Error handling with user notifications
api.interceptors.response.use(
  response => response,
  error => {
    if (error.response?.status === 401) {
      // Redirect to login
    }
    return Promise.reject(error);
  }
);

export default api;
```

### Vue Component Example (Optimization)
```vue
<template>
  <div class="optimizer">
    <ant-table
      :columns="columns"
      :data-source="posts"
      :loading="loading"
    >
      <template #bodyCell="{ column, record }">
        <template v-if="column.key === 'actions'">
          <a-button @click="auditPost(record.id)">Audit</a-button>
          <a-button @click="optimizePost(record.id)">Optimize</a-button>
        </template>
      </template>
    </ant-table>
  </div>
</template>

<script setup>
import { ref, onMounted } from 'vue';
import api from '@/api';

const posts = ref([]);
const loading = ref(false);

onMounted(() => {
  loadPosts();
});

const loadPosts = async () => {
  loading.value = true;
  try {
    const { data } = await api.get('/posts');
    posts.value = data;
  } finally {
    loading.value = false;
  }
};

const auditPost = async (postId) => {
  const { data } = await api.post(`/posts/${postId}/audit`);
  // Show audit results
};

const optimizePost = async (postId) => {
  const { data } = await api.post(`/posts/${postId}/optimize`);
  // Show optimization results
  loadPosts(); // Refresh
};
</script>
```

---

## Security Implementation

### 1. API Key Protection
- Store in wp-config.php or environment variables
- Never log or display API keys
- Encrypt sensitive options in database
- Rotate keys periodically

### 2. REST API Security
```php
// Every endpoint validates:
register_rest_route('ai-seo/v1', '/settings', [
    'methods' => 'POST',
    'callback' => [$this, 'update_settings'],
    'permission_callback' => function() {
        return current_user_can('manage_options');
    },
    'args' => [
        'openai_key' => [
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field'
        ]
    ]
]);
```

### 3. Nonce Verification
```php
// Server-side generation
wp_enqueue_script('ai-seo-app', ..., [], false, true);
wp_localize_script('ai-seo-app', 'aiSeoOptimizer', [
    'nonce' => wp_create_nonce('wp_rest'),
    'restUrl' => rest_url('ai-seo/v1/')
]);

// Client-side automatic inclusion (via axios headers)
```

### 4. Input Validation
```php
// Title: max 60 chars, no HTML
// Keywords: JSON array, max 5 items
// Descriptions: max 160 chars, no HTML
// Post IDs: integer, must own post or admin

// Use WordPress sanitization functions:
sanitize_text_field()
sanitize_textarea_field()
wp_kses_post()
```

### 5. Rate Limiting (AI API calls)
```php
// Track usage per user/post
// Implement transient-based throttling:
$key = "ai_seo_calls_{$user_id}";
$count = get_transient($key);
if ($count > HOURLY_LIMIT) {
    wp_die('API limit exceeded');
}
```

---

## Build & Deployment

### Development Setup
```bash
# Install PHP dependencies
composer install

# Install Node dependencies
npm install

# Build Vue app
npm run dev  # Watch mode
npm run build  # Production build

# Create plugin directory
mkdir -p wp-content/plugins/ai-seo-optimizer
cp -r ./* wp-content/plugins/ai-seo-optimizer/
```

### Production Build
```bash
npm run build
# Creates:
# - assets/dist/js/app.min.js
# - assets/dist/css/app.min.css
```

### Enqueue Built Assets
```php
wp_enqueue_script('ai-seo-app', 
    AI_SEO_OPTIMIZER_URL . 'assets/dist/js/app.min.js',
    [],
    AI_SEO_OPTIMIZER_VERSION,
    true
);

wp_enqueue_style('ai-seo-app',
    AI_SEO_OPTIMIZER_URL . 'assets/dist/css/app.min.css',
    [],
    AI_SEO_OPTIMIZER_VERSION
);
```

---

## Monitoring & Logging

### Job Execution Logging
```php
// Log all job completions and failures
// Store in custom table or file
// Display in UI via Logs page

// Action Scheduler provides hooks:
do_action('action_scheduler_after_execution', $action_id);
do_action('action_scheduler_failed_execution', $action_id);
```

### Error Tracking
- Log API errors (OpenAI, Ahrefs, etc.)
- Track failed migrations
- Monitor webhook timeouts
- Alert on quota exhaustion

---

## Performance Considerations

1. **Caching**: Cache SEO scores for 24 hours (use transients)
2. **Pagination**: Limit post listings to 50 per page
3. **Async Jobs**: All AI calls and audits run asynchronously
4. **Queue Batching**: Process bulk optimizations in batches of 10
5. **Lazy Loading**: Vue components lazy-loaded by route
6. **API Response Limiting**: Only fetch needed post fields

---

## Testing Strategy

### Unit Tests (PHPUnit)
- Migration data mapping
- OpenAI prompt generation
- Meta field validation
- Security checks (nonce, capabilities)

### Integration Tests
- REST endpoint functionality
- Action Scheduler job processing
- Database interactions

### E2E Tests (Playwright/Cypress)
- Vue app flow (settings → audit → optimize)
- Migration workflow
- Error handling

---

## Future Enhancement Roadmap

1. **Batch Processing**: Queue 100+ posts for overnight optimization
2. **A/B Testing**: Compare variations before applying
3. **Custom Models**: Train plugin-specific LLM fine-tunes
4. **Marketplace**: Premium optimization templates
5. **Analytics**: SEO performance tracking over time
6. **Multi-site**: Centralized dashboard for network optimization
7. **CLI**: WP-CLI commands for headless WordPress
8. **Mobile App**: Dedicated dashboard app
9. **White Label**: Reseller/agency branding options
10. **Webhooks**: External app integration via REST hooks

---

## References

- [WordPress Plugin Development](https://developer.wordpress.org/plugins/)
- [WordPress REST API Handbook](https://developer.wordpress.org/rest-api/)
- [Vue 3 Composition API](https://vuejs.org/guide/extras/composition-api-faq.html)
- [Ant Design Vue](https://www.antdv.com/docs/vue/introduce)
- [Action Scheduler for WordPress](https://github.com/woocommerce/action-scheduler)
- [OpenAI API Reference](https://platform.openai.com/docs/api-reference)
- [WordPress Data Validation](https://developer.wordpress.org/plugins/security/data-validation/)
