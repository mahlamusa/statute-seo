# 055 — Implementation Plan

## Goal

Consume Connect's C15 (PageSpeed proxy) and C17 (enriched audit) in
the free plugin. Wire Core Web Vitals into the audit score, persist CWV
data as post meta, render it in the editor drawer, surface it in the
site auditor, and provide a standalone per-post refresh action.

## Sequence

1. **`ApiClient::audit()` enrichment flag.** Add
   `'enrichments' => ['pagespeed']` to the request body in
   `ApiClient::audit()`. This is the smallest possible change: one
   array entry appended to the existing body array. Confirm the dev-mock
   (`statute-connect` WP plugin) does not fatal on unknown request keys
   before rolling out. A missing `enrichments` block in the webhook
   response is already handled gracefully once step 3 is in place.

2. **Three CWV audit criteria.** Add to `AuditEngine`'s criterion set
   following the existing `CriterionInterface` pattern from spec 039:
   - `src/PHP/Audit/Criteria/CwvLcpPass.php`
   - `src/PHP/Audit/Criteria/CwvClsPass.php`
   - `src/PHP/Audit/Criteria/CwvInpPass.php`

   Each reads `_statute_seo_cwv_data` for the current post. When the
   meta key is absent, returns `status = 'na'` so the criterion is
   excluded from the score formula. Weights: LCP = 8, CLS = 7, INP = 7,
   section = `technical`. Thresholds filterable via
   `apply_filters('statute_seo_cwv_thresholds', [...])`.
   Register all three in `AuditEngine`'s criterion registry — confirm
   the registration mechanism (array, DI, method call) from the spec 039
   implementation before writing.

3. **`PageSpeedAnalyzedHandler`.** 
   `src/PHP/Cloud/Jobs/PageSpeedAnalyzedHandler.php` — follows the
   `ExternalAuditHandler` pattern (spec 053). Validates payload structure
   (must have `result` or `error`), resolves post from `post_id`,
   sanitizes and persists `_statute_seo_cwv_data` via
   `PageSpeedModule::persist_cwv()`, fires
   `do_action('statute_seo_cwv_data_updated', $post_id)`. On error
   payload: log at info level, do not overwrite existing meta.

4. **`WebhookReceiver` dispatch case.** Add `case 'pagespeed_analyzed'`
   to `WebhookReceiver::dispatch()` that instantiates and calls
   `PageSpeedAnalyzedHandler`. This is the on-demand path (direct C15
   job, not from an enriched audit).

5. **`AuditJobHandler` enrichment dispatch.** Add a block to
   `AuditJobHandler::handle()` that, after the standard audit result
   processing, checks for `$result['enrichments']['pagespeed']` in the
   webhook payload. When present and `status === 'complete'`, calls
   `PageSpeedModule::persist_cwv($post_id, $pagespeed_block)`.
   On non-complete status: log at info level, do not overwrite. Fire
   `do_action('statute_seo_audit_enrichments_received', $post_id, $enrichments)`
   regardless of status, so Pro can hook the action.

6. **`PageSpeedModule`.** `src/PHP/Modules/PageSpeedModule.php` — module
   entry point registered in the plugin's module registry:
   - `persist_cwv($post_id, $block)` (static or instance) — the single
     sink for both the direct webhook (`$payload['result']`) and the
     enriched path (`$enrichments['pagespeed']`, with optional `status`).
     Stores **both** `mobile` + `desktop` with C15 §4 field names
     verbatim, sanitizes, and writes `_statute_seo_cwv_data` post meta.
     See spec §0/§5/§6 for the canonical cross-repo contract.
   - Hooks `statute_seo_audit_enrichments_received` at priority 10 to
     call `persist_cwv`.
   - Registers `PageSpeedAnalyzedHandler` as the handler for
     `pagespeed_analyzed` webhooks (called by `WebhookReceiver`).
   - Registers the `pagespeed-refresh` REST endpoint.
   - Hooks `wp_trash_post` and `before_delete_post` to delete
     `_statute_seo_cwv_data` on post removal.

7. **REST endpoint.** Register
   `POST /wp-json/statute-seo/v1/posts/{id}/pagespeed-refresh` in
   `PageSpeedModule`. Capability check: `statute_seo_edit_post`. Calls
   `ApiClient::pagespeed_analyze(get_permalink($id), $id)`. Returns 202
   on success, `400 cloud_not_connected` if not connected, forwards
   `429` from Connect on rate-limit.

8. **`ApiClient::pagespeed_analyze()`.** New method on `ApiClient`:
   wraps `POST /v1/jobs/pagespeed-analyze` with `url`, `post_id`. No
   changes to existing methods.

9. **Editor drawer CWV section.** Add a "Core Web Vitals" section to the
   SEO editor drawer Vue component. Three states: data available (score
   bar + per-metric badges + opportunities + Refresh button), no data
   (Analyse button), not connected (Connect prompt). Stale data
   (> 7 days) flagged with amber timestamp. Refresh button calls the
   `pagespeed-refresh` REST endpoint and shows a spinner until
   `statute_seo_cwv_data_updated` event received.

10. **Site auditor CWV column.** Add a "CWV" column to the site auditor
    posts table (spec 005). Badge: `✓ Good` / `⚠ Issues` / `✗ Poor` /
    `—`. Hidden via Screen Options. Refresh action per row calls the
    `pagespeed-refresh` endpoint. Summary card on the overview screen
    shows % distribution across Good / Issues / Poor / No data —
    computed from stored meta, no API call on render.

11. **Tests + quality gates.** PHPUnit: CWV criteria (pass/warning/fail/na
    for each metric), `PageSpeedAnalyzedHandler` (success, error payload,
    missing post, malformed payload), `AuditJobHandler` enrichment
    dispatch (complete status → persists, timeout status → no overwrite),
    `pagespeed-refresh` endpoint (connected, disconnected, rate-limited).
    phpcs + PHPUnit green.

## Dependencies

- spec 039 — `AuditEngine`, `CriterionInterface`, criterion registry,
  score formula (na exclusion). Criterion implementation must follow
  the existing pattern exactly.
- spec 053 — `WebhookReceiver::dispatch()`, `ExternalAuditHandler` pattern.
- spec 005 — site auditor table, column registration mechanism.
- Connect C15 + C17 — must be live or dev-mock must accept `enrichments`
  field in the audit submission without fatalling.
- `ApiClient.php` — source of truth for the wire contract. All new
  methods go here.

## Risk areas

| Risk | Likelihood | Impact | Mitigation |
|------|------------|--------|------------|
| Dev-mock `AuditController` fatals on `enrichments` field | Medium | Medium | Add a note to the mock; suppress via `json_decode` + key existence check before step 1 ships |
| CWV criteria registered before C15 data ever arrives (always na) | Low | Low | Acceptable — `na` is excluded from score; the drawer shows "no data" state |
| `AuditJobHandler` enrichment block detection breaks on old webhook shape | Low | High | Guard with `isset($result['enrichments'])` before any access — never assume key presence |
| `persist_cwv` meta sanitization too strict (truncates valid data) | Low | Medium | PHPUnit fixture test with a real PSI response; validate each field's sanitization function |
| Site auditor CWV column slows down table load for large post lists | Medium | Low | Read directly from post meta cache (WordPress caches get_post_meta per request); no extra DB query per row |

## Acceptance criteria

Mirrors spec §12: audit submission includes `enrichments: ['pagespeed']`;
enriched webhook updates `_statute_seo_cwv_data`; CWV criteria score
correctly; `na` on missing data does not alter score; drawer renders all
three states; stale flag; `pagespeed-refresh` endpoint works; site auditor
column + summary card correct; phpcs + phpunit green; no fatals on
WP 6.x / PHP 8.x.

## Out of scope

- Running PSI locally without Statute Cloud.
- Historical CWV trend charts.
- Mobile vs. desktop toggle in the drawer (v1: mobile only in drawer).
- GSC field data display (spec 046).
- Batch-refresh all posts (`061-bulk-cwv-refresh`).
- Multisite-aware meta storage.
