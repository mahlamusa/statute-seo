# SEO Maestro — Wiring, Drift & Dead-Code Audit

Date: 2026-05-12
Scope: deeper audit on the mpmf checkout of `seo-maestro/` — modules, settings, REST surface, jobs, front-end output, near-duplicates, architectural drift, hot-path performance. 76 PHP files under `src/PHP/`.

This codebase is significantly more mature than a stand-alone plugin would suggest: it already has dedicated `Frontend/*Output.php` classes, `Jobs/`, `Services/`, `REST/`, and a `ModuleRegistry`. The audit therefore focuses on **drift between the parts** (registries vs. consumers, defaults vs. UI, schema vs. code), **orphaned wiring**, **partial gating**, and **hot-path bloat** — not on missing functionality.

Findings are ordered HIGH → MEDIUM → LOW.

---

## HIGH — `RealtimeController` registered nowhere

`src/PHP/REST/RealtimeController.php` (8.6 KB, ~270 lines, defines `/realtime`, `/broadcast`, `/bulk-status`, `/bulk-cancel`) is **never imported or instantiated** in `src/PHP/Plugin.php`. Verified:

```
grep "RealtimeController" src/PHP/Plugin.php   →  no matches
```

Two consequences:
1. Every route in `RealtimeController` is unreachable. Anything in the SPA that points at `/realtime` is dead.
2. `/bulk-status` and `/bulk-cancel` are also registered by `ContentController` (`src/PHP/REST/ContentController.php`). Even if `RealtimeController` were registered, the duplicate routes would race — REST routes register on `rest_api_init`, and whichever fires last wins per HTTP method.

**Fix options:** delete the file if SSE/realtime work was abandoned; otherwise add `new RealtimeController()` to `Plugin::register_rest_routes()` (line 252) and remove the duplicate `bulk-status`/`bulk-cancel` definitions from one of the two controllers.

---

## HIGH — `instant_indexing` settings group is missing from the schema

`Settings::get_schema()` (`src/PHP/Settings.php:21-185+`) declares groups: `api`, `optimization`, `audit`, `llms_txt`, `bbpress`, etc. **`instant_indexing` is not declared.** Yet:

- `Plugin.php:404` reads `Settings::get('instant_indexing', 'enabled', true)`
- `Plugin.php:412` reads `Settings::get('instant_indexing', 'auto_submit_post_types', ...)`
- `IndexNowKeyFile.php` reads `instant_indexing/api_key`
- `IndexNowService.php` reads `instant_indexing/api_key`
- `Settings.php:1007-1008` does `if ( isset( $schema['instant_indexing']['fields']['auto_submit_post_types'] ) ) {...}` — this `isset` is permanently false.

**Impact:** the admin UI cannot render IndexNow controls (Settings is filled from the schema). Admins must set the API key via wp_options direct manipulation or a constant. All `Settings::get()` callers fall back to their hard-coded defaults forever.

**Fix:** add an `'instant_indexing' => array( 'fields' => array( 'enabled' => …, 'api_key' => …, 'auto_submit_post_types' => …, … ) )` entry to the schema array and let the existing `isset` at line 1007 populate `auto_submit_post_types` options.

---

## HIGH — Hot-path bloat in `wp_head`

The `MetaOutput`, `OpenGraphOutput`, and `SchemaOutput` callbacks run on every front-end request. Hot-path observations:

1. `OpenGraphOutput::get_og_image()` (~line 266) calls `get_post_thumbnail_id() → wp_get_attachment_url() → wp_get_attachment_metadata()` (3 lookups, no cache) for every singular page.
2. `MetaOutput::replace_title_vars()` (`MetaOutput.php` ~line 242) instantiates `WooCommerce::get_product()` for WC pages — fully hydrates a product object (with full meta) for a single string substitution. Multiple `get_bloginfo()` calls on every page.
3. `SchemaOutput::get_breadcrumb_schema()` (~line 314) calls `Breadcrumbs::build_items()` which traverses the full taxonomy ancestry on every singular page, no cache.
4. `LlmsTxtOutput::generate_llms_txt()` uses a `meta_query` over up to 20 posts per post type with a 12-hour transient — but it busts on every `save_post`, so high-edit sites pay the query cost on most page loads.

**Fix:** add a per-request memoisation layer (static cache keyed by `get_queried_object_id()`) for `get_og_image`, `Breadcrumbs::build_items`, and the product lookup. Increase or stabilise the llms-txt cache key so it doesn't bust on every save.

---

## MEDIUM — `ModuleRegistry` declares modules nobody gates on

`Services/ModuleRegistry.php` declares **18 modules** (lines 18-154). `Plugin::register_hooks()` (lines 181-219) calls `ModuleRegistry::is_enabled()` for **8** of them: `amp`, `bbpress`, `buddypress`, `web-stories`, `woocommerce`, `rich-snippet`, `local-seo`, `404-monitor`.

Declared but never gated in the orchestrator: `content-ai`, `acf`, `analytics`, `image-seo`, `instant-indexing`, `link-counter`, `redirections`, `role-manager`, `seo-analysis`, `sitemap`.

Some of these *do* perform their own gating inside the class — e.g. `LinkCounter::register_hooks()`, `ImageSeo::register_hooks()`, `AcfIntegration::register_hooks()` each check a setting/module flag before doing real work. That works, but the inconsistency means:
- The `ModuleRegistry` is no longer the single source of truth.
- A user toggling "image-seo" off in the modules UI doesn't stop `ImageSeo` from being instantiated (only from doing work — still pays the construction + early-return cost).
- "redirections", "analytics", "seo-analysis" appear to be declared module slots with no implementation at all (no class in `src/PHP/Frontend/` matches). Either ship them or remove them from `ModuleRegistry`.

**Fix:** decide on one model. Either:
- (a) Gate every optional module at the orchestrator (single source of truth), or
- (b) Drop unused entries from `ModuleRegistry` and let always-on classes self-gate, with a comment explaining why.

---

## MEDIUM — Schema output partially gated

`SchemaOutput::get_graph()` (`src/PHP/Frontend/SchemaOutput.php:60-90`) always emits `WebSite` (line 62), `Organization` / `Person` publisher (lines 64-68), and `WebPage` (line 71). Only the `Article` variant is gated on `RichSnippet::is_module_enabled()` (line 76). If a user disables the rich-snippet module expecting "stop emitting JSON-LD", they only stop the Article variant — the rest still ships.

Two readings:
- **Intentional:** `WebSite`/`Organization`/`WebPage` are minimum-viable JSON-LD and should always emit. Then the module name/toggle is misleading.
- **Bug:** rich-snippet=off should silence all JSON-LD.

**Fix:** either rename the module to clarify intent (e.g. "rich-snippet = Article schema only"), or add a top-level "JSON-LD output" toggle and gate `SchemaOutput::output_schema()` on it.

---

## MEDIUM — All REST routes use `manage_options` despite a granular role system

Every active REST controller hardcodes its `permission_callback` to `current_user_can('manage_options')` (verified in `SettingsController.php:171`, `DashboardController.php:266`, `ContentController.php:1026`, and others). Meanwhile, `RoleManager/CapabilityManager.php:40-47` registers six dedicated caps:

```
seo_maestro_dashboard
seo_maestro_optimizer
seo_maestro_site_auditor
seo_maestro_status_tools
seo_maestro_role_manager
seo_maestro_settings
```

These caps are presumably assigned to non-admin roles via the role-manager UI, but no REST route honours them. Result: granting an editor "Optimizer" access does nothing — they still need `manage_options`. The role-manager feature is non-functional as a delegation mechanism.

Exception: `ContentController::check_ai_audit_permission()` allows a filter override (`seo_maestro_ai_audit_allow_callback`), so a custom plugin can bypass — but that's not how it's supposed to work for first-party users.

**Fix:** introduce a small mapping from controller → capability and replace `check_permission()` with `current_user_can( $this->capability )`. Keep a `manage_options` fallback for sites that never use the role manager.

---

## MEDIUM — Deactivation leaves Action Scheduler jobs behind

`seo_maestro_deactivate()` in `seo-maestro.php:66-69`:

```php
wp_clear_scheduled_hook( 'seo_maestro_hourly_maintenance' );
flush_rewrite_rules();
```

It clears the WP-cron event but does nothing for these Action Scheduler hooks (registered as listeners in `Plugin::register_hooks()` lines 238-245):

- `seo_maestro_run_audit_post`
- `seo_maestro_optimize_post`
- `seo_maestro_migrate_plugin`
- `seo_maestro_site_audit_batch`
- `seo_maestro_indexnow_batch_submit`

If the plugin is deactivated mid-batch, the queued actions persist; reactivation re-arms the listeners and the queue resumes. That may be the intended user experience for some hooks (you don't want to lose a long-running audit) but is almost certainly wrong for `migrate_plugin`.

**Fix:** in `seo_maestro_deactivate`, call `as_unschedule_all_actions()` for the hooks that should not survive a deactivate / reactivate cycle (at minimum `migrate_plugin`).

---

## LOW — `OpenAIService` builds the prompt before checking the API key

`Services/OpenAIService.php` constructs the chat prompt (~line 81) before `call_chat()` checks `if ( ! $this->api_key ) return false;` (~line 127). On sites without an API key this wastes CPU building a 100+ line prompt that gets discarded. Cheap to fix:

```php
public function call_chat(...) {
    if ( ! $this->api_key ) { return false; }
    // … existing logic …
}
```

…and move the early-return above the prompt builder where it's currently below.

---

## LOW — `AuditService` vs `SiteAuditService`: confusing names, distinct purposes

- `Services/AuditService.php` — single-post audit, stores in `_seo_maestro_audit_data` post meta.
- `Services/SiteAuditService.php` — site-wide crawl, stores in option `seo_maestro_site_audit_results`.

They are not duplicates. But the names suggest they could be the same thing. New maintainers will get this wrong. Consider renaming `AuditService` → `PostAuditService` or `SingleAuditService`.

---

## LOW — Custom hooks defined but no listeners

A handful of `apply_filters` / `do_action` calls have no `add_filter` / `add_action` counterpart inside this codebase:

- `seo_maestro/audit/power_words` — filter applied, no internal listener (presumably user-extension).
- `seo_maestro/audit/sentiment_words` — same.
- `seo_maestro/breadcrumbs/items` — same.
- `seo_maestro_ai_audit_allow_callback` — filter exposed for third-party permission overrides.

These are likely intentional extension points. Worth documenting them in `docs/` so external developers find them.

---

## LOW — No stray `error_log()` calls — Logger discipline is good

`Utils/Logger.php` is the canonical logging facility (500-entry append-only, trimmed to 300 by the hourly maintenance hook in `Plugin::run_maintenance()` lines 441-447). No direct `error_log()` calls were found in `src/PHP/`. Keep it that way.

---

## Things that look fine

- All 22 `Frontend/*` classes are instantiated; no orphan front-end output.
- All four jobs (`MigratePluginDataJob`, `OptimizeContentJob`, `RunAuditJob`, `SiteAuditBatchJob`) have correct `execute(...)` signatures for Action Scheduler's `array_values()` arg unpacking.
- No `MetaOutput` vs `OpenGraphOutput` vs `TwitterCardOutput` vs `SchemaOutput` tag overlap — each owns its prefix (`name="…"` vs `property="og:…"` vs `name="twitter:…"` vs JSON-LD script).
- `MetaFields.php` registers post meta keys consistently; every key is read by a REST endpoint or frontend output.
- `Database.php` keeps a single custom table (`wp_seo_maestro_404_logs`) with a schema-version constant. Activation appears coherent.
- Logger trimming via hourly maintenance works as intended.

---

## Priority recommendations

1. **Register or delete `RealtimeController`.** Pick one. Today it is pure dead weight that also collides with `ContentController`.
2. **Add `instant_indexing` to `Settings::get_schema()`** so the admin UI exposes the IndexNow API key field. Until this lands, the feature is functionally hidden.
3. **Decide the gating model for `ModuleRegistry`** — either gate every declared module at the orchestrator, or prune the registry to the modules that are actually pluggable.
4. **Tighten REST permission callbacks** to use the granular `seo_maestro_*` capabilities from `CapabilityManager`, falling back to `manage_options`.
5. **Memoise the per-request hot-path lookups** (`OpenGraphOutput::get_og_image`, `Breadcrumbs::build_items`, the WooCommerce product hydration in `MetaOutput::replace_title_vars`).
6. **Clean up Action Scheduler jobs on deactivation** for at least the `migrate_plugin` hook.
7. **Cheap polish:** early-return in `OpenAIService::call_chat` when no API key; rename `AuditService` → `PostAuditService`; document the extension filters under `docs/`.
