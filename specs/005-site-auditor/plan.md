# 005 - Site Auditor: Plan

---

## Architecture

Create a `SiteAuditService` that orchestrates site-wide crawling using Action Scheduler for background processing. Results are stored in a WordPress option. REST endpoints expose audit control and results. The Vue SiteAuditor page consumes these endpoints.

---

## Files to Create

### 1. `src/PHP/Services/SiteAuditService.php`

- **Class:** `SeoMaestro\Services\SiteAuditService`
- **Methods:**
  - `start_audit()` -- Query all published posts, store total count, schedule batch processing via Action Scheduler.
  - `process_batch($offset, $batch_size)` -- Process a batch of posts using `AuditService::run_quick_audit()`, update progress, schedule next batch.
  - `cancel_audit()` -- Mark audit as cancelled, unschedule pending batches.
  - `get_status()` -- Return current state: idle/running/complete, posts processed/total.
  - `get_results()` -- Return stored audit results.
  - `detect_site_issues()` -- Run site-level checks (SSL, duplicate titles, missing descriptions, thin content, missing alt text).
  - `calculate_health_score($per_post_results, $site_issues)` -- Weighted scoring algorithm.
- **Storage:** `seo_maestro_site_audit_results` option for results, `seo_maestro_site_audit_status` option for progress state.
- **Batch size:** 20 posts per batch to avoid memory issues.

### 2. `src/PHP/REST/SiteAuditController.php`

- **Class:** `SeoMaestro\REST\SiteAuditController`
- **Routes:**
  - `POST /site-audit/run` -- Calls `SiteAuditService::start_audit()`.
  - `GET /site-audit/results` -- Returns `SiteAuditService::get_results()`.
  - `GET /site-audit/status` -- Returns `SiteAuditService::get_status()`.
  - `POST /site-audit/cancel` -- Calls `SiteAuditService::cancel_audit()`.
- **Permission:** `manage_options` for all routes.

### 3. `src/PHP/Jobs/SiteAuditBatchJob.php`

- **Class:** `SeoMaestro\Jobs\SiteAuditBatchJob`
- **Hook:** `seo_maestro_site_audit_batch`
- **Method:** `execute($offset, $batch_size)` -- Calls `SiteAuditService::process_batch()`, schedules next batch if more posts remain.

### 4. `assets/js/pages/SiteAuditor.vue` (rewrite existing stub)

- Replace the stub with a full audit dashboard:
  - **Idle state:** "Run Audit" button, last results summary if available.
  - **Running state:** Progress bar, current post being processed, cancel button.
  - **Results state:** Health score gauge, issue categories (critical/warning/info), expandable issue lists with post links.
- Polls `/site-audit/status` every 3 seconds while running.
- Uses Ant Design Vue components: Progress, Card, Collapse, Tag, Button, Statistic.

---

## Files to Modify

### `src/PHP/Plugin.php`

- Register `SiteAuditController` in `register_rest_routes()`.
- Register `seo_maestro_site_audit_batch` action hook for the batch job.

---

## Key Design Decisions

1. **Action Scheduler batching** -- Processing hundreds of posts synchronously would timeout. Batches of 20 posts per scheduled action keep memory and time under control.

2. **Option-based storage** -- Site audit results are a single aggregate dataset, not per-post data. An option is appropriate and simpler than a custom table.

3. **Polling over WebSockets** -- WordPress environments rarely support WebSockets. Simple 3-second polling of the status endpoint is reliable and sufficient.

4. **Weighted health score** -- Critical issues (missing meta, duplicate titles) weigh more than warnings (thin content). Score formula: `100 - (critical_count * 5 + warning_count * 2 + info_count * 0.5)`, clamped to 0-100.

---

## Site Issue Detection Queries

- **Duplicate titles:** `SELECT meta_value, COUNT(*) FROM wp_postmeta WHERE meta_key = '_seo_maestro_title' GROUP BY meta_value HAVING COUNT(*) > 1`
- **Missing descriptions:** Count posts in target types where `_seo_maestro_meta_description` is empty or not set.
- **Thin content:** `SELECT ID FROM wp_posts WHERE post_status = 'publish' AND LENGTH(post_content) < threshold`
- **Missing alt text:** Parse `post_content` for `<img>` tags without `alt` attribute.
