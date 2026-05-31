# 055 — Tasks

## Pre-work
- [ ] Confirm `AuditEngine` criterion registration mechanism from spec 039 implementation (array push, DI container, method call) before writing the three CWV criteria.
- [ ] Confirm the plugin's module registry API for registering `PageSpeedModule` (alongside `GscModule`, `BrokenLinkModule`).
- [ ] Verify the dev-mock (`statute-connect` WP plugin) `POST /v1/jobs/audit` handler does not fatal when `enrichments` key is present in request body.
- [ ] Confirm `statute_seo_edit_post` capability name is registered (or use the correct capability from spec 039 / spec 005 convention).
- [ ] Confirm `ApiClient` base URL filter name (`statute_seo_cloud_base_url`) for the `pagespeed-refresh` endpoint.

## `ApiClient` changes (`src/PHP/Cloud/ApiClient.php`)
- [ ] Add `pagespeed_analyze( string $url, int $post_id ): array` method that POSTs to `/v1/jobs/pagespeed-analyze` with `{ url, strategies: ['mobile', 'desktop'], post_id }`. Returns decoded JSON response.
- [ ] Modify `audit()` to append `'enrichments' => [ 'pagespeed' ]` to the request body when Cloud is connected. No change to method signature.
- [ ] Update PHPDoc for both methods with `@since` pointing to current version.

## CWV audit criteria
- [ ] `src/PHP/Audit/Criteria/CwvLcpPass.php`:
  - Implements `CriterionInterface`. ID: `cwv_lcp_pass`. Weight: 8. Section: `technical`.
  - Reads `_statute_seo_cwv_data['mobile']['lab_data']`; returns `na` when the meta or the mobile lab value is absent.
  - Thresholds from `apply_filters('statute_seo_cwv_thresholds', [...])`: good ≤ 2500 ms, warning ≤ 4000 ms, fail > 4000 ms.
  - Note text template per spec §4 status table.
  - PHPDoc on class and `evaluate()` method.
- [ ] `src/PHP/Audit/Criteria/CwvClsPass.php`:
  - ID: `cwv_cls_pass`. Weight: 7. Section: `technical`.
  - Thresholds: good ≤ 0.10, warning ≤ 0.25.
  - PHPDoc.
- [ ] `src/PHP/Audit/Criteria/CwvInpPass.php`:
  - ID: `cwv_inp_pass`. Weight: 7. Section: `technical`.
  - Thresholds: good ≤ 200 ms, warning ≤ 500 ms.
  - PHPDoc.
- [ ] Register all three criteria in `AuditEngine`'s criterion registry (match existing pattern from spec 039 implementation).

## `PageSpeedAnalyzedHandler` (`src/PHP/Cloud/Jobs/PageSpeedAnalyzedHandler.php`)
- [ ] Implements the handler interface used by `WebhookReceiver` (match `ExternalAuditHandler` pattern from spec 053).
- [ ] `handle( $job_type, $payload, $pending_job ): bool`:
  - If `$payload['error']` is set: log `"PageSpeed webhook error for job {job_id}: {code}"` at info level; do NOT overwrite existing meta; return `true` (webhook received, not an error we should retry).
  - If `$payload['result']` absent: log and return `false`.
  - Resolve `$post_id` from `$payload['post_id']`; return `false` if post does not exist.
  - Call `PageSpeedModule::persist_cwv( $post_id, $payload['result'] )`.
  - Fire `do_action( 'statute_seo_cwv_data_updated', $post_id )`.
  - Return `true`.
- [ ] PHPDoc on class and `handle()`.

## `WebhookReceiver` (`src/PHP/Cloud/WebhookReceiver.php`)
- [ ] Add `case 'pagespeed_analyzed':` to the dispatch switch/map.
- [ ] Instantiate and call `PageSpeedAnalyzedHandler`.
- [ ] Update PHPDoc `@since` for the method where dispatch occurs.

## `AuditJobHandler` (`src/PHP/Cloud/Jobs/AuditJobHandler.php`)
- [ ] After the standard audit result processing, add:
  ```php
  if ( isset( $result['enrichments'] ) ) {
      do_action( 'statute_seo_audit_enrichments_received', $post_id, $result['enrichments'] );
  }
  ```
- [ ] Do NOT add any direct CWV logic here; `PageSpeedModule` hooks the action.
- [ ] Update PHPDoc `@since` on the modified method.

## `PageSpeedModule` (`src/PHP/Modules/PageSpeedModule.php`)
- [ ] Class registered in the plugin module registry.
- [ ] `register()` method hooks:
  - `add_action( 'statute_seo_audit_enrichments_received', [ $this, 'on_enrichments_received' ], 10, 2 )`.
  - `add_action( 'wp_trash_post', [ $this, 'delete_cwv_meta' ] )`.
  - `add_action( 'before_delete_post', [ $this, 'delete_cwv_meta' ] )`.
  - REST route registration (`pagespeed-refresh` endpoint).
- [ ] `on_enrichments_received( int $post_id, array $enrichments )`: checks `$enrichments['pagespeed']['status'] === 'complete'`; calls `self::persist_cwv( $post_id, $enrichments['pagespeed'] )`; logs other statuses at info level without overwriting.
- [ ] `persist_cwv( int $post_id, array $block )` — `$block` is either
  `$payload['result']` (direct path) or `$enrichments['pagespeed']`
  (enriched path; carries an extra optional `status`):
  - Stores **both** `mobile` and `desktop` strategies (C15 always
    delivers both), field names verbatim from C15 §4 — no renames.
  - Sanitizes each field: numeric via `absint()` / `floatval()` with
    range validation; strings via `sanitize_text_field()`; `opportunities`
    limited to top 5 items per strategy; `diagnostics` not persisted (v1).
  - Stamps top-level `analyzed_at` (from block) + `received_at`
    (`current_time('mysql', true)`).
  - Writes `_statute_seo_cwv_data` via `update_post_meta()`.
- [ ] `delete_cwv_meta( int $post_id )`: deletes `_statute_seo_cwv_data`.
- [ ] PHPDoc on all public methods.

## REST endpoint (`pagespeed-refresh`)
- [ ] Register `POST /wp-json/statute-seo/v1/posts/(?P<id>\d+)/pagespeed-refresh` in `PageSpeedModule::register()`.
- [ ] `permission_callback`: `current_user_can( 'statute_seo_edit_post' )` (or the project's capability constant).
- [ ] Handler:
  - Check Cloud connected; return `WP_Error` `400 cloud_not_connected` if not.
  - Verify post exists; return `404` if not.
  - Call `ApiClient::pagespeed_analyze( get_permalink( $id ), $id )`.
  - On success: return `202 { job_id, status: 'queued' }`.
  - On Connect `429` response: forward `429` to caller.
- [ ] PHPDoc on handler method.

## Editor drawer Vue component
- [ ] Add "Core Web Vitals" section below the audit score section in the drawer component.
- [ ] State: data available — render performance score bar (color token by range: 90–100 success, 50–89 warning, 0–49 error); render LCP / CLS / INP badges with pass/warning/fail color; render top opportunities list (max 5); show "Analysed {n} ago" timestamp; stale (> 7 days) → amber timestamp + highlighted Refresh button.
- [ ] State: no data — render "No performance data yet" + "Analyse PageSpeed ↺" button.
- [ ] State: not connected — render "Connect Statute Cloud to analyse Core Web Vitals." + "Connect →" link to `admin.php?page=statute-seo-cloud`.
- [ ] Refresh button calls `POST /wp-json/statute-seo/v1/posts/{id}/pagespeed-refresh`; shows spinner; re-renders on `statute_seo_cwv_data_updated` WordPress JS event (or polling of the post meta REST endpoint — match the drawer's existing reactive pattern).
- [ ] Section is collapsible (same disclosure pattern as other drawer sections).

## Site auditor integration
- [ ] Add "CWV" column to the site auditor posts table (spec 005 column registration mechanism).
- [ ] Badge logic: all three criteria `pass` → `✓ Good` (green); any `warning` → `⚠ Issues` (amber); any `fail` → `✗ Poor` (red); no meta → `—` (grey).
- [ ] Column hideable via Screen Options.
- [ ] "Refresh PageSpeed" per-row action → calls `pagespeed-refresh` endpoint for that post row.
- [ ] CWV summary card on site auditor overview: % Good / Issues / Poor / No data — computed from all posts with stored `_statute_seo_cwv_data` via a single meta query, no API call.

## Tests
- [ ] Unit test: `CwvLcpPass` — pass (LCP ≤ 2500), warning (2501–4000), fail (> 4000), na (no meta).
- [ ] Unit test: `CwvClsPass` — pass (CLS ≤ 0.10), warning (0.11–0.25), fail (> 0.25), na.
- [ ] Unit test: `CwvInpPass` — pass (INP ≤ 200), warning (201–500), fail (> 500), na.
- [ ] Unit test: na criteria do not alter score formula output (score is same as without them).
- [ ] Unit test: `PageSpeedAnalyzedHandler::handle()` — success path: meta written, action fired. Error payload: existing meta NOT overwritten, action NOT fired. Missing `post_id`: returns false. Malformed payload (no `result` and no `error`): returns false.
- [ ] Unit test: `PageSpeedModule::persist_cwv()` — stores both `mobile` and `desktop` with C15 §4 field names verbatim; numeric fields sanitized; opportunities capped at 5 items; string fields sanitized; `diagnostics` not persisted.
- [ ] Integration test: `AuditJobHandler` — webhook with `enrichments.pagespeed.status = 'complete'` triggers `statute_seo_audit_enrichments_received`; meta written. Webhook with `status = 'timeout'` does NOT overwrite existing meta.
- [ ] Integration test: `pagespeed-refresh` REST endpoint — connected + valid post → 202. Not connected → 400. Unauthenticated → 401/403.
- [ ] Integration test: `ApiClient::audit()` request body includes `enrichments: ['pagespeed']` when Cloud connected.

## Quality gates
- [ ] phpcs (WordPress-Core + WordPress-Docs) green.
- [ ] PHPUnit green.
- [ ] No fatal on WP 6.x / PHP 8.x.
- [ ] Spec marked `Status: Verified`.

## Out of scope (defer)
- Running PSI locally without Statute Cloud.
- Historical CWV trend charts.
- Mobile vs. desktop toggle in the editor drawer.
- GSC field data display (spec 046).
- Batch-refresh all posts action (`061-bulk-cwv-refresh`).
- Monthly orphaned-meta sweep cron.
- Multisite-aware meta storage.
