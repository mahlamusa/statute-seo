# SEO Maestro – Build Plan (001-initial)

**Specs:** `specs/001-initial/arch-doc.md`, `specs/001-initial/impl-guide.md`

**Conventions:** Plugin name **SEO Maestro**. Slug **seo-maestro**. Text domain **seo-maestro**. PHP namespace **SeoMaestro**. REST namespace **seo-maestro/v1**. Options **seo_maestro_***. Post meta **\_seo_maestro_*** (or keep **\_ai_seo_*** from spec for compatibility; prefer **\_seo_maestro_*** and map in migration).

---

## Phase 1 – Bootstrap & structure (Agent 1)
- `seo-maestro.php` (or `plugin.php`): header, constants, Composer autoload, `plugins_loaded` → `SeoMaestro\Plugin::getInstance()->boot()`, admin menu (Dashboard, Settings, Content Optimizer, Migrations, Logs), enqueue script/style for admin pages (Vue mount point `#seo-maestro-app`), localize `seoMaestroConfig` (nonce, restUrl, homeUrl, settings).
- `composer.json`: PSR-4 `SeoMaestro\` → `src/PHP/`, require PHP 8.0+, `woocommerce/action-scheduler` (or document that Action Scheduler must be present).
- `src/PHP/Plugin.php`: singleton, `boot()`, `registerHooks()`, `registerRESTRoutes()`, `initializeServices()`; register save_post (optional auto-optimize) and cron/maintenance hook.
- Activation: default options `seo_maestro_settings` (openai_api_key, audit_service, auto_apply, post_types, geo_targeting). Deactivation: clear scheduled hooks. No custom DB tables unless spec requires.

---

## Phase 2 – PHP services & data (Agent 2)
- **Meta:** `src/PHP/Meta/MetaFields.php` – register post meta for SEO (title, meta_description, focus_keywords, h1_tag, internal_links, geo_target, score, last_audit, audit_data, optimization_log, migrated_from).
- **Services:**  
  - `OpenAIService`: getSecureApiKey (env/constant/option), `optimizeContent($post_id, $auditData)`, build prompt, `wp_remote_post` to OpenAI, parse JSON response, sanitize.  
  - `AuditService`: `runQuickAudit($post_id)` (built-in lightweight analyzer), stub for Ahrefs/SEMrush/Moz.  
  - `MigrationService`: `detectInstalledPlugins()` (Yoast, RankMath, All in One SEO), `migrateFrom($plugin_key)` with meta key mapping, store in plugin meta.  
  - `StorageService` (or inline in jobs): read/write SEO post meta.  
  - `OptimizationService` (optional): orchestrate audit + OpenAI + apply.  
- **Utils:** `Logger`, `Sanitizer`, `Validator` (title 60 chars, description 160, keywords array max 5).
- **Action Scheduler:** Ensure job hooks are registered (Agent 3 will implement jobs); Agent 2 only provides services that jobs call. If Database class is in spec, add minimal `Database::install()` for any options/cache; arch-doc uses options + post_meta only.

---

## Phase 3 – REST API & jobs (Agent 3)
- **REST:** All endpoints under `seo-maestro/v1`, permission_callback `current_user_can('manage_options')`.  
  - SettingsController: GET/POST settings, GET/POST keys (masked), POST test-api.  
  - ContentController: GET posts (paginated), GET post by id, GET seo-score, POST audit, POST optimize, POST bulk-optimize.  
  - MigrationController: POST detect, POST start, GET status.  
  - AuditController or webhook: POST webhooks/audit-complete (validate, store audit data).  
- **Jobs:**  
  - `OptimizeContentJob`: hook `seo_maestro_optimize_post`; get/run audit, call OpenAIService, store optimizations, optionally apply if auto_apply.  
  - `MigratePluginDataJob`: hook `seo_maestro_migrate_plugin`; call MigrationService.  
  - `AuditContentJob`: handle webhook or internal audit completion.  
  - `ApplyOptimizationsJob`: apply stored optimizations to post (title, excerpt, meta).  
- Wire Plugin to register all REST controllers and add_action for each job hook.

---

## Phase 4 – Frontend (Vue 3 + Vite) (Agent 4)
- **Build:** `package.json` (Vue 3, Vue Router, Pinia, Ant Design Vue 4, Axios, Vite, @vitejs/plugin-vue). `vite.config.js`: alias `@` → `assets`, outDir `assets/dist`, entry/chunk/asset names per impl-guide (js/*.min.js, css/*.min.css).
- **Entry:** `assets/js/main.js` (createApp, Pinia, router, Antd, mount `#seo-maestro-app`). `assets/js/api.js`: axios instance, baseURL from `seoMaestroConfig.restUrl`, X-WP-Nonce, 401 → login redirect.
- **Router:** Hash history; routes: `/` Dashboard, `/settings`, `/optimizer`, `/migrations`, `/logs`.
- **App.vue:** Layout with sider menu (Dashboard, Content Optimizer, Migrations, Logs, Settings), header, router-view; use “SEO Maestro” branding.
- **Pages:** Dashboard (stats cards, recent optimizations table; call GET dashboard/stats or derive from posts/logs), Settings (API keys, audit service, auto-apply, post types, geo-targeting; GET/POST settings), ContentOptimizer (table of posts, audit/optimize per row, bulk optimize), Migrations (detect, start, status), Logs (table of logs from option or API).
- **Config:** Enqueue built `assets/dist/js/main.min.js` and `assets/dist/css/main.min.css`; localize `seoMaestroConfig` (restUrl, nonce, homeUrl, settings). Ensure admin menu only loads script on plugin pages.

---

## Execution order
- Agents 1, 2, 3, 4 run **in parallel**. Agent 1 creates bootstrap and Plugin.php; Agent 2 creates services used by Agent 3; Agent 3 depends on Agent 1 (routes) and Agent 2 (services); Agent 4 is independent. After all complete: run `composer install`, `npm install`, `npm run build`, fix any missing REST routes or dashboard/stats endpoint, and verify in WordPress admin.

---

## File layout (target)
```
seo-maestro/
├── seo-maestro.php
├── composer.json
├── package.json
├── vite.config.js
├── PLAN.md
├── specs/
├── src/PHP/
│   ├── Plugin.php
│   ├── REST/
│   ├── Services/
│   ├── Jobs/
│   ├── Meta/
│   └── Utils/
├── assets/
│   ├── js/
│   ├── styles/
│   └── dist/
└── languages/
```
