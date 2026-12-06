# 063 Abilities API for AI agents - Technical Specification

## Overview

Statute SEO registers its features as WordPress abilities, so AI agents can manage a site's SEO through the WordPress MCP Adapter. Agents can:

- read SEO data and audit posts;
- fix meta;
- manage redirects;
- run Statute Cloud AI tools within an explicit credit budget.

## Verified facts (checked 2026-11-22)

- **Core API.** WordPress core has the Abilities API since 6.9 (`wp-includes/abilities-api.php`), and Statute SEO requires 6.9 (`readme.txt`). The local site runs 7.1.3, so no polyfill is needed.
  - Registration happens on `wp_abilities_api_categories_init` and `wp_abilities_api_init`. Registering outside them fails (`abilities-api.php:291`, `:646`).
  - The callback argument is `execute_callback` (`class-wp-ability.php:302`).
  - Annotations are `readonly`, `destructive` and `idempotent` (`class-wp-ability.php:46`).
- **Lazy init.** `wp_abilities_api_init` fires the first time the abilities registry is used (`class-wp-abilities-registry.php:313`), not on every page load.
- **Listing is open; running is checked.** `GET /wp-abilities/v1/abilities` lists every ability with `show_in_rest` to any user with the `read` capability (`class-wp-rest-abilities-v1-list-controller.php:88-110`, `:180`). Permission is checked only when an ability runs. Labels, descriptions and schemas must therefore never contain site data or secrets.
- **MCP.** WordPress core has no MCP server. The WordPress MCP Adapter (v0.7.2 at the time of writing, https://github.com/WordPress/mcp-adapter):
  - treats abilities as private unless `meta.mcp.public` (or `meta.public`) is `true`;
  - runs a default server at `/wp-json/mcp/mcp-adapter-default-server`, which exposes abilities through three meta-tools: `mcp-adapter/discover-abilities`, `mcp-adapter/get-ability-info` and `mcp-adapter/execute-ability`.

  So Statute SEO needs no server of its own.
- **Current state of Statute SEO.**
  - It registers no abilities today.
  - It has 41 REST controllers and 126 routes in `src/PHP/REST/`.
  - Permission checks are per controller, usually `current_user_can( '<statute cap>' ) || current_user_can( 'manage_options' )`, or `edit_post` / `edit_term` / `edit_user` for object routes.
  - `statute_seo_ai_actions` is a meta capability: it maps to `statute_seo_optimizer`, or to `manage_options` (`RoleManager/AiActionsCapability.php`).
- **Logging today.** `Utils\Logger` keeps the last 500 entries in one option shared by every feature (`Logger.php:11-12`), so it is not used for agent logs.
- **Version.** 1.0.0 is the version in development and is not yet released: milestone 1.0.0 is open, there are no git tags, and the wp.org plugin API returned 404 for the slug. Every `@since` is a bare `@since 1.0.0`.

## Goals

1. Let an MCP-connected agent do the day-to-day Statute SEO work through 49 task-shaped abilities.
2. Make every ability safe by default:
   - the same permission check as its REST route;
   - annotated;
   - logged when it writes;
   - unable to spend more credits than the budget stated on the call.
3. One code path: abilities and REST controllers call the same services and the same permission checks.
4. A stable category and filter for Statute SEO Pro and other add-ons.

## Non-Goals

- **MCP adapter or server.** Not bundled or shipped. Users install the WordPress MCP Adapter.
- **Mirroring every REST route.** Internal UI routes are excluded: drawer lazy checks, polling, chat, history paging, writing tickets and streams, OG image previews, onboarding and test email.
- **Most of Content AI.** Inline commands, chat, the 45 writing tools, product copy and voice profiles stay UI-only. Only the article wizard is exposed.
- **Approving AI suggestions.** Agents cannot approve suggestions waiting for review. That stays a human action.
- **Other surfaces.** No streaming, no `@wordpress/abilities` use in Statute SEO's own admin UI, and no new SEO features.
- **Anonymous runs.** None.

## Decisions (interview, 2026-11-22)

| Topic | Decision |
|---|---|
| Primary consumer | External AI agents over MCP. Task-shaped abilities with full input and output schemas and agent-oriented descriptions. |
| Granularity | Curated set of 49 abilities, below. |
| MCP | Rely on the separate MCP Adapter. Every ability sets `meta.mcp.public = true`. |
| On/off | New module **AI Agent Access** (`ai-agent-access`), on by default. Off means no Statute SEO abilities are registered. |
| Architecture | Callbacks call services. Logic that lives in a REST controller is extracted into a service the controller and ability share. Permission checks are shared the same way. |
| Long-running work | Start abilities return a `job_id`. `get-job-status` reports progress and results. A start that finds the same run already going sends and charges nothing and answers a success with `already_running: true` and a `job_id` that follows that run. For `keyword-research` and `create-content-brief` that is the user's run already in progress, which may have other input. The abilities that follow a running job this way are `keyword-research`, `create-content-brief`, `generate-faq`, `suggest-internal-links`, `run-cloud-audit` and `start-site-audit`. While another request is still starting the run, the research abilities wait up to 10 seconds and follow it only if it is still running then; a run that already finished means a new, charged run with `already_running: false`. `generate-titles-descriptions`, `optimize-posts` and `generate-alt-text` instead skip each item already in progress, listed in `skipped` with reason `in_progress`. |
| Credits | Every credit-spending ability requires `max_credits`. It computes a worst-case estimate and refuses when that exceeds `max_credits` or the site ceiling (default 50 per call). `dry_run: true` returns the estimate only. |
| Destructive changes | Allowed, annotated `destructive: true`, behind the settings or status-tools permission. Site-wide indexing changes also need `confirm: true`. |
| Meta writes | Values the agent gives overwrite, like a drawer edit, and the response returns the previous values. AI-generated suggestions keep the existing rule (empty field filled, a field with a value waits for review). |
| Review queue | Agents may list and dismiss suggestions, never apply them. |
| Content AI | Article wizard drafts only. It never publishes. |
| Logging | Every non-readonly run goes to a dedicated table with 90-day retention, shown as an **AI agent** tab in **Status & Tools > Logs**. Reads are not logged. |
| Extensibility | Category `statute-seo`, filter `statute_seo_abilities`. Pro registers `statute-seo-pro/*` in the same category. |

## Ability catalogue

### Legend

| Mark | Meaning |
|---|---|
| R | `readonly: true`, `idempotent: true` |
| W | Writes, `destructive: false` |
| D | `destructive: true` |
| $ | Spends credits; requires `max_credits`, supports `dry_run` |
| J | Returns a `job_id` |
| C | Needs `confirm: true` for site-wide indexing changes (see Security) |

- **Permission:** the ability runs the same check as the REST route named, extracted into a shared callable where it is inline today. The capabilities shown were read from the controllers on 2026-11-22. "‖ admin" means `|| manage_options`.
- **Module:** the ability is registered only while that module is on. "–" means no module gate, matching the UI.

### Content SEO

| Ability | Type | Permission (REST source) | Module | Notes |
|---|---|---|---|---|
| `get-post-seo` | R | `PostAccess::can_read` (ContentController) | – | Title, description, focus keywords (max 5), canonical, robots, schema type, social fields, score, failing checks with ids. |
| `update-post-seo` | W | `edit_post` (PostSettingsController) | – | Partial update. Returns `previous` and `current`, and uses the drawer's validation. |
| `find-posts` | R | `statute_seo_optimizer` ‖ admin (ContentController list) | – | Filters: post type, status, score range, missing title, description or focus keyword, noindex, failing check id. Max 100 per page. Uses `SeoFilterQuery`. Password-protected posts are hidden as in the list (`PostAccess::hidden_password_post_ids`). |
| `audit-post` | W | `PostAccess::can_edit` (ContentController audit) | – | Re-runs the checks, stores the score and returns the checks. Idempotent. |
| `get-term-seo` / `update-term-seo` | R / W | `edit_term` (TermSettingsController) | – | |
| `get-author-seo` / `update-author-seo` | R / W | `edit_user` (UserSettingsController) | – | |
| `get-post-links` | R | `PostAccess::can_read` (ContentController links) | `link-counter` | Gated like `ContentController.php:248`. |
| `get-schema-preview` | R | `edit_post` | – | The JSON-LD graph the post outputs. Per-post types are included only while `rich-snippet` is on, as on the front end. |

### Site health

| Ability | Type | Permission | Module | Notes |
|---|---|---|---|---|
| `get-site-overview` | R | `statute_seo_dashboard` ‖ admin (DashboardController) | – | Authority Score, action items, score distribution, issue counts. |
| `start-site-audit` | W, J | `statute_seo_site_auditor` ‖ admin (SiteAuditController) | `seo-analysis` | If an audit is running, returns its job instead of starting another. Gated like the Site Auditor menu (`Admin.php:181`). |
| `get-site-audit` | R | same | `seo-analysis` | Critical, Warning and Info, paginated. |
| `start-bulk-audit` | W, J | `edit_post` per post (BulkAuditController) | – | Post IDs (max 500) or a `find-posts` filter. Posts the user can't edit go in `skipped`. In the job result, a null score has a `reason`: `not_audited`, or `no_access` when the reader cannot edit the post or it no longer exists (this wins, so the answer never tells whether such a post was audited). |
| `get-job-status` | R | the starting user or `manage_options` | – | Any `job_id` from a J ability. |
| `list-broken-links` | R | BrokenLinksController dashboard check | – | Paginated, filter by post and status. |
| `recheck-broken-links` | W | BrokenLinksController recheck check (`edit_post` per post) | – | |

### Indexing

| Ability | Type | Permission | Module | Notes |
|---|---|---|---|---|
| `get-robots-txt` | R | `statute_seo_status_tools` ‖ admin (RobotsTxtController) | – | Content, mode (Virtual, Physical file present, Site is private) and the lines Statute SEO and other plugins append. |
| `update-robots-txt` | D, C | same | – | |
| `get-sitemap-info` | R | `statute_seo_settings` ‖ admin | `sitemap` | Index URL, included types, exclusions, llms.txt status. |
| `submit-indexnow-urls` | W | `statute_seo_settings` ‖ admin (InstantIndexingController) | `instant-indexing` | Max 10,000 URLs, as in the UI. |

### Redirects and 404s

| Ability | Type | Permission | Module | Notes |
|---|---|---|---|---|
| `list-redirects` | R | `manage_options` (RedirectionsController:178) | `redirections` | Paginated, search by source or target. |
| `create-redirect` | W | same | `redirections` | Types 301, 302, 307, 410 and 451. A duplicate source returns the existing rule with `created: false`, logged as an `error` row with `duplicate_source`. |
| `update-redirect` | W | same | `redirections` | Partial update. Returns previous values. |
| `delete-redirects` | D | same | `redirections` | IDs, max 100. Returns the deleted rows. |
| `list-404s` | R | `statute_seo_status_tools` ‖ admin (Monitor404Controller) | `404-monitor` | Top missing URLs with hits. |
| `resolve-404` | W | `redirect`: `manage_options` (`Monitor404Access::can_redirect`). `ignore`: `statute_seo_status_tools` ‖ admin, or `manage_options` when the entry is redirected (`Monitor404Access::can_write_entries`) | `404-monitor` | `redirect` (target, type 301 or 302, as the monitor's redirect action) or `ignore`. Redirect also needs `redirections` on. |

### Settings, modules and migrations

| Ability | Type | Permission | Module | Notes |
|---|---|---|---|---|
| `get-settings` | R | `statute_seo_settings` ‖ admin (SettingsController) | – | By section. Secrets (tokens, keys) are never returned. |
| `update-settings` | D, C | same | – | Partial, by section. Returns previous values. Keys that control credit spending can't be changed by this ability (see Security). |
| `list-modules` | R | `statute_seo_settings` ‖ admin (ModulesController) | – | Id, label, on or off, dependency state. |
| `toggle-module` | D | same | – | Refuses to turn off `ai-agent-access`. Turning off `sitemap` needs `confirm`. |
| `detect-migrations` | R | `statute_seo_settings` ‖ admin (MigrationController) | – | |
| `run-migration` | D, J | same | – | Same rules as the UI importer: it fills empty fields only. |

### AI tools (Statute Cloud)

| Ability | Type | Permission | Module | Worst-case estimate |
|---|---|---|---|---|
| `get-credit-balance` | R | `edit_posts` (CloudContextController) | – | Not applicable. Returns connection, plan, balance and the action costs from `CloudContext`. |
| `generate-titles-descriptions` | $, J | `statute_seo_optimizer` ‖ admin, and `edit_post` each (BulkMetaController) | – | Cost per post × posts. Max 50 posts. Existing rule: empty fields are filled, others go to review. |
| `optimize-posts` | $, J | `statute_seo_optimizer` ‖ admin, and `PostAccess::can_edit` each (OptimizeController) | – | 10 per post (the per-post maximum) × posts. The real charge is usually lower. |
| `generate-alt-text` | $, J | `upload_files` and the matching REST route check | – | 1 per image × images without alt. Images with alt are skipped at no cost. |
| `generate-faq` | $, J | `edit_post` (FaqController) | – | Flat FAQ price. |
| `suggest-internal-links` | $, J | `edit_post` (InternalLinksController) | – | Flat price. The required plan is taken from `pricing.required_plans`. |
| `keyword-research` | $, J | `statute_seo_optimizer` ‖ admin (KeywordResearchController) | – | Flat price of the source, whatever the limit: Statute Cloud charges each run its flat price, and the limit (at most 200) is not sent and only trims the list the run returned. |
| `create-content-brief` | $, J | `statute_seo_optimizer` ‖ admin and `edit_posts` (ContentBriefController) | – | Flat price. |
| `create-article-draft` | $, J | `statute_seo_optimizer` ‖ admin and `edit_posts` (ArticleDraftController) | `content-writer` | The word limit × per-word rate for the chosen quality (`WritingPricing`), plus the fixed prices of the research, outline, FAQ and image steps requested. The run's word limit is set to the requested limit, so the charge can't exceed the estimate. |
| `run-cloud-audit` | $, J | `CloudAuditTool::CAPABILITY` (`manage_options`) | `seo-analysis` | Flat price. |
| `list-meta-suggestions` | R | `statute_seo_optimizer` ‖ admin | – | Not applicable. Lists suggestions waiting for review (`_statute_seo_meta_suggestion`). |
| `dismiss-meta-suggestion` | W | `edit_post` | – | Not applicable. Dismisses per field. Applying stays in the drawer. |

### Search data

| Ability | Type | Permission | Module | Notes |
|---|---|---|---|---|
| `get-rankings` | R | `statute_seo_optimizer` ‖ admin (RankTrackingController) | – | Tracked keywords, positions and change. Like the panel, each read refreshes the plugin's local copy of the tracked-keyword list from Statute Cloud. |
| `track-keywords` | $ | same, and `PostAccess::can_edit` for post-linked keywords | – | Estimate: the `rank_check` price per batch of keywords × 30 days, stated as a 30-day estimate. Adding stays within the plan keyword limit (`rankings.keyword_limit`). Logged without object IDs, as keywords are not IDs. |
| `get-search-performance` | R | `statute_seo_settings` ‖ admin (GscController) | – | Clicks, impressions, CTR and position by query or page, date presets. |
| `get-index-coverage` | R | same | – | The GSC index coverage sample. |

**Total: 49 abilities.** While Statute Cloud is not connected, these return `not_connected` with the connect URL: the $ abilities, `get-credit-balance`, `get-rankings`, `get-search-performance` and `get-index-coverage`.

## User stories and acceptance criteria

1. **Agent fixes a post.**
   - `get-post-seo` returns the failing checks.
   - `update-post-seo` saves the title and description and returns `previous`.
   - `audit-post` returns the new score.
   - The change shows in the SEO drawer and in the **AI agent** log tab, with the user and the ability.
2. **Agent finds weak content.** `find-posts` with `score_max: 50, post_type: post` returns at most 100 per page, with a total matching the posts list filter.
3. **Credits only within budget.** Example: `optimize-posts` with 20 posts has a worst-case estimate of 200.
   - With `max_credits: 150`, it returns `credit_budget_exceeded` with `estimate: 200` and the balance, and charges nothing.
   - With `max_credits: 300` and a ceiling of 50, it returns `credit_ceiling_exceeded`.
   - With `dry_run: true`, it returns the estimate.
   - Refusals are not logged as runs.
4. **No accidental de-indexing.**
   - `update-settings` that adds `noindex` to the default robots meta without `confirm: true` returns `confirmation_required` with the reason, and saves nothing.
   - `update-settings` that changes `abilities.max_credits_per_call` returns `forbidden_setting`.
5. **Long work returns quickly.** `start-site-audit` returns in under 2 seconds with a `job_id`. `get-job-status` moves `queued` → `running` → `complete`, and its final result matches `get-site-audit`.
6. **Permissions match the UI.**
   - An Editor without `statute_seo_settings` gets `rest_forbidden` running `update-settings`. As core allows, the Editor still sees the ability in the list.
   - An Editor can't run `create-redirect`, which requires `manage_options` like its REST route.
   - Role Manager changes apply to abilities immediately.
7. **Module off means gone.**
   - With **Redirections** off, no redirect abilities are listed.
   - With **AI Agent Access** off, `/wp-abilities/v1/abilities?category=statute-seo` returns none.
8. **Over MCP.** With the MCP Adapter active, `mcp-adapter/discover-abilities` on the default server returns the Statute SEO abilities, and `mcp-adapter/execute-ability` runs `get-site-overview`.
9. **Pro extends.** A `statute-seo-pro/*` ability appears under category `statute-seo`. The `statute_seo_abilities` filter can remove `delete-redirects`.

## Technical architecture

### File structure

```
src/PHP/Abilities/
  AbilitiesModule.php          hooks, module gate, category
  AbilityRegistrar.php         collects definitions, applies filter, registers
  AbilityDefinition.php        value object (name, label, description, schemas, annotations, permission, module, callback, credit estimator)
  Support/
    CreditGuard.php            worst-case estimate vs max_credits, ceiling, dry_run, balance
    ConfirmGuard.php           detects site-wide indexing changes
    SettingsGuard.php          blocks credit-spending setting keys in update-settings
    JobRegistry.php            job_id <-> type, underlying id, user
    AbilityError.php           error codes and data
  Log/
    AbilityLogRepository.php   table reads and writes
    AbilityLogPruneJob.php     daily prune older than 90 days (JobDispatcher recurring)
    AbilityLogController.php   REST list for the Logs tab
  Definitions/
    ContentSeoAbilities.php  SiteHealthAbilities.php  IndexingAbilities.php
    RedirectAbilities.php    SettingsAbilities.php    CloudAiAbilities.php
    SearchDataAbilities.php
```

- **Definitions only describe.** Each `Definitions/*` class returns `AbilityDefinition[]` with no business logic.
- **Permission checks are shared.** Where a REST controller checks permission inline, move the check to a shared callable (for example a static method on a small `*Access` class, like `PostAccess`) and use it in both places.

### Registration flow

1. `AbilitiesModule` hooks `wp_abilities_api_categories_init`. While `ai-agent-access` is on, it registers category `statute-seo`.
2. On `wp_abilities_api_init`, `AbilityRegistrar` collects definitions and drops those whose module is off.
3. It applies `statute_seo_abilities`.
4. It calls `wp_register_ability( 'statute-seo/<name>', ... )` with:
   - `label`, `description` and `category`;
   - `input_schema` (`additionalProperties: false`) and `output_schema`;
   - `permission_callback`;
   - `execute_callback` (wrapped);
   - `meta`: `annotations`, `show_in_rest => true` and `mcp => [ 'public' => true ]`.

### Execute wrapper order

1. Core validates the input against `input_schema`, then semantic validation runs (the object exists and is the right type).
   1a. The input is cast to the types of `input_schema` (`"12"` to 12, `"true"` to true), as the REST route of WordPress 7.1 does and WordPress 6.9 and direct calls do not. The permission callback, the guards and the service get the cast input. Input that cannot be cast is refused with `invalid_input` and not logged.
2. `ConfirmGuard` and `SettingsGuard`, for C abilities and `update-settings`, and the other guards of an ability (for example `start-site-audit` refuses a site with no published post).
3. `CreditGuard`, for $ abilities. It estimates from `CloudContext`: `pricing.actions` for flat prices, `rank_check` for the object prices, `required_plans` for plan gates, and `WritingPricing` for drafts. Then it applies `max_credits`, the ceiling, `dry_run` and the balance. If prices are unknown, it refuses with `pricing_unavailable` and never guesses.
4. Service call. Bulk calls check permission per item and report items they couldn't process in `skipped`, each with a reason. A call that starts a job stores its cast input with the job. A callback that throws, or returns something else than an outcome or an error, is answered with `exception`.
5. `AbilityLogRepository::record()` for non-readonly abilities, on success or failure (not for guard refusals). A row that cannot be saved is written to the PHP error log while `WP_DEBUG` is on.
6. The output is shaped to `output_schema`.

### Services and extraction

- **Existing services.** Abilities call `RedirectionService`, `SeoFilterQuery`, `BulkAuditService`, `BulkOptimizeService`, `GscService`, `IndexNowService`, `MigrationService`, `KeywordResearch/`, `ContentBrief/`, `RankTracking/`, `SiteAuditEngine` and `CloudContext`.
- **Extract first.** These areas get their logic and permission checks moved out of the controllers before their abilities are built:
  - post SEO read and write (`ContentController`, `PostSettingsController`);
  - term and user settings;
  - the 404 monitor (`Monitor404Controller`);
  - robots.txt (`RobotsTxtController`);
  - settings read and write with sanitisation (`SettingsController`);
  - module toggling (`ModulesController`).
- **Extractions change nothing.** Each one preserves behaviour, and REST tests pass before and after.

### Database

New table `{prefix}statute_seo_ability_log`, created in `Database.php` with the other tables:

| Column | Type | Notes |
|---|---|---|
| `id` | bigint unsigned PK | |
| `created_at` | datetime (UTC) | indexed |
| `user_id` | bigint unsigned | indexed |
| `ability` | varchar(100) | indexed |
| `object_type` | varchar(20) | post, term, user, redirect, 404_entry, setting, job, none |
| `object_ids` | text | JSON array, capped at 500 ids |
| `credits` | int unsigned | credits charged, 0 when free |
| `credit_estimate` | int unsigned | nullable; the credit guard's estimate for runs that spend credits. Runs billed as they finish charge nothing by the time the row is saved, so the tab shows "up to" this value when `credits` is 0. Null for free and failed runs, and for a job run that started no job or followed a run already running (`already_running` true), as it sent nothing to charge for. |
| `result` | varchar(20) | success, error, partial |
| `error_code` | varchar(50) | nullable |
| `job_id` | char(36) | nullable |

- Pruned daily after 90 days.
- Dropped on uninstall when **Delete all data on uninstall** is on.
- Included in WordPress personal data export and erasure, by `user_id`.

### Jobs

`JobRegistry` stores `job_id` (UUID v4), type, underlying id (batch id, Action Scheduler action, audit run, writing job), the user id and the input of the start call in an option keyed by job, with a 7-day expiry and pruned with the log. `get-job-status` maps each type to its existing status source. It answers only the user who started the job or a user with `manage_options`, and only while the permission check of the start ability still allows the stored input for that user; anyone else gets `job_not_found`. Revoking access cuts off old results, and a job started for a post that was then permanently deleted is not found for anyone.

### Settings

New `abilities` section:

| Key | Default | Purpose |
|---|---|---|
| `max_credits_per_call` | 50 | Site ceiling on any one ability call. |

### Error codes

| Code | Data returned |
|---|---|
| `not_connected` | `connect_url` |
| `pricing_unavailable` | none |
| `credit_budget_exceeded` | `estimate`, `max_credits`, `balance` |
| `credit_ceiling_exceeded` | `estimate`, `ceiling` |
| `insufficient_credits` | `estimate`, `balance` |
| `plan_required` | `plan` |
| `confirmation_required` | `reason` |
| `forbidden_setting` | `keys` |
| `module_inactive` | none |
| `job_not_found` | none |
| `job_running` | none. Another request is still starting the same run after a wait of about 10 seconds, so nothing was sent or charged: the agent calls again shortly to follow that run. A run already going is not an error: see Long-running work. |
| `not_found` | none |
| `invalid_input` | `reason` |
| `exception` | none (HTTP 500). The callback failed unexpectedly; what it threw is not sent to the agent and is written to the PHP error log while `WP_DEBUG` is on. |
| `db_error` | none (HTTP 500). A database write of a redirect or 404 entry failed, so nothing was changed. |

Statute Cloud refusals that have no code above pass through unchanged, with their own code, message and HTTP status and no other data (`CloudFailure`), such as Statute Cloud's `site_locked`. Service refusals pass through the same way, such as `no_content` for a post without content. The table is therefore not exhaustive for those.

Messages are translatable and written so an agent can relay them to a person.

### Integration points

- **`ModuleRegistry`:** add `ai-agent-access` (on by default, no dependencies).
- **`RoleManager`:** no new capabilities.
- **Status & Tools > Logs:** a new **AI agent** tab fed by `AbilityLogController`.
- **`uninstall.php` and the privacy exporter and eraser:** the new table.
- **`readme.txt`:** a short "AI agents (Abilities API)" section. No new external service: abilities run locally, and the AI abilities use the Statute Cloud requests already disclosed.
- **Docs:** a new article, "Connect an AI agent". It covers installing the MCP Adapter, application passwords, the ability list, credit budgets and the log.

## User interface

- **Statute SEO > Modules:** an **AI Agent Access** card with a docs link, the **Max credits per agent call** setting and, for users who may open Status & Tools, a **View agent log** link.
- **Status & Tools > Logs > AI agent:** a table of time, user, ability, objects, credits and result, filterable by user and ability. Credits are the credits charged, or the most the run could charge for runs billed as they finish. Posts the viewer may edit link to their edit screen; a run with a job and no objects shows its short job ID. The sub-tab is in the URL hash (`#logs/agent`).

## Security considerations

- **Authentication.** Core REST auth (application passwords, cookie plus nonce), and MCP Adapter auth. No anonymous runs.
- **Authorisation.** The same checks as the REST routes, plus per-item checks for bulk inputs.
- **Listing is public to `read` users.** Labels, descriptions and schemas contain no site data.
- **Confirm required (C).**
  - `update-settings` that adds `noindex` or `nofollow` to the default robots meta, or noindexes a whole post type or taxonomy.
  - `update-robots-txt` producing `Disallow: /` for `*` or Googlebot.
  - `toggle-module` turning off `sitemap`.
- **Credit settings can't be changed by agents.** `update-settings` refuses (`forbidden_setting`) the `abilities` section and any setting that makes Statute SEO spend credits automatically, such as **Generate a missing title and description on publish**. These change only in the UI.
- **Credit guard.** `max_credits` is required (integer ≥ 0). The estimates are worst case, and the server enforces the ceiling. For runs priced per word, the word limit is fixed to the estimate.
- **No secrets in output.** `get-settings` drops tokens and keys, including the IndexNow key.
- **Input limits.** 50 items for AI calls, 100 for redirect deletes, 500 for bulk audits and 10,000 IndexNow URLs. All strings are length-limited in the schemas.
- **Sanitisation.** The same sanitisers as REST, through shared services.

## Performance requirements

- **Read speed.** Read abilities respond in under 1 second on a site with 10,000 posts. `find-posts` uses the existing meta queries with pagination.
- **Start speed.** Start abilities respond in under 2 seconds, with the work queued.
- **Registration.** It runs no database queries and reads module state once from settings. It runs only when the abilities registry is first used.
- **Log writes.** One insert per write ability run. The prune runs daily in batches of 1,000.

## Implementation phases

1. **Foundation (1 ability).**
   - The module, category, registrar, definition object and filter.
   - `AbilityError` and `JobRegistry`, the log table, repository, prune job and Logs tab.
   - `get-job-status`.
   - Done when the module toggles registration, a sample read ability is listed at `/wp-abilities/v1`, and the ability is discoverable through the MCP Adapter default server.
2. **Read-only (15).**
   - `get-post-seo`, `find-posts`, `get-term-seo`, `get-author-seo`, `get-post-links`, `get-schema-preview`;
   - `get-site-overview`, `get-site-audit`, `list-broken-links`, `get-robots-txt`, `get-sitemap-info`;
   - `list-redirects`, `list-404s`, `get-settings`, `list-modules`.
3. **Content writes and site health (9).**
   - Extract the post, term and user SEO services first.
   - `update-post-seo`, `update-term-seo`, `update-author-seo`, `audit-post`;
   - `start-site-audit`, `start-bulk-audit`, `recheck-broken-links`;
   - `list-meta-suggestions`, `dismiss-meta-suggestion`.
4. **Redirects, indexing, settings, search data (12).**
   - Extract the 404 monitor, robots.txt, settings and modules services first. Build `ConfirmGuard` and `SettingsGuard`.
   - `create-redirect`, `update-redirect`, `delete-redirects`, `resolve-404`;
   - `update-robots-txt`, `submit-indexnow-urls`;
   - `update-settings`, `toggle-module`, `detect-migrations`, `run-migration`;
   - `get-search-performance`, `get-index-coverage`.
5. **Credit-spending (12).**
   - Build `CreditGuard` and the `max_credits_per_call` setting.
   - `get-credit-balance`, `generate-titles-descriptions`, `optimize-posts`, `generate-alt-text`, `generate-faq`, `suggest-internal-links`;
   - `keyword-research`, `create-content-brief`, `create-article-draft`, `run-cloud-audit`;
   - `get-rankings`, `track-keywords`.
6. **Docs and readme.**
   - The "Connect an AI agent" docs article, readme section and module card copy.
   - An end-to-end test with the MCP Adapter and an MCP client.

Counts: 1 + 15 + 9 + 12 + 12 = 49.

## Testing requirements

- **PHPUnit, per ability:**
  - registered only with its module on;
  - permission denied and allowed, matching the REST route's check;
  - unknown or invalid input rejected;
  - output matches `output_schema`;
  - the service is called with the expected arguments.
- **Guards:**
  - `CreditGuard`: missing `max_credits`, budget below the estimate, the ceiling, `dry_run`, unknown pricing, low balance, plan required. Nothing is charged on any refusal. Mock the Cloud client.
  - `ConfirmGuard` and `SettingsGuard`: every case, with and without `confirm`.
- **Extractions:** REST controller tests pass unchanged before and after each one.
- **REST:**
  - the `/wp-abilities/v1/abilities?category=statute-seo` list for an administrator and an editor;
  - `/run` for one ability per group, allowed and denied.
- **Jobs:** start, then status, through to complete, for the site audit and bulk Optimize, with Action Scheduler run in the tests.
- **Log:**
  - one row per write run and none for reads or refusals;
  - the 90-day prune;
  - uninstall cleanup;
  - personal data export and erasure.
- **Manual:** the MCP Adapter on the local site with an MCP client, one user story per group.
- **Clean runs:** phpcs, phpcbf and phpstan pass.

## Open questions

1. **AI alt text gating.** Whether AI alt text from the Media Library is gated by the `image-seo` module. `Plugin.php:329` gates only `ImageSeo`, the free fill-in. Check the AI alt text controller in phase 5 and match it.
2. **Adapter changes.** The MCP Adapter is pre-1.0 (v0.7.2). If its public meta key changes, update `AbilityRegistrar` in one place.
