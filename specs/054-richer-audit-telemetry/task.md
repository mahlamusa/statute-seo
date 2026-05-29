# 054 — Tasks

## Reconciliation (2026-05-29)
- No hub heartbeat sender exists — this spec builds the foundation
  (enroll + credentials + HMAC + client + daily job) AND the telemetry.
- Broken-links count uses `WHERE is_resolved = 0` (no `status` column).
- `seo_score` is sourced from the latest snapshot `avg_score`.

## Pre-work
- [x] Confirm `ScoreHistoryService` latest-snapshot read: `get_series(1)`
  then `end()`; snapshot keys `avg_score`, `posts_audited`,
  `missing_meta`, `low_score`.
- [x] Confirm `{$wpdb->prefix}statute_seo_broken_links` schema — broken =
  `is_resolved = 0` (tinyint); no `status` column.
- [x] Cross-reference statute-connect `C14-hub-audit-telemetry-receive`
  for the field names + types it expects.
- [x] `telemetry_version` bump — no (additive nullable fields).

## Foundation — transport + credentials
- [ ] Reuse `STATUTE_SEO_API_BASE_URL`; add `statute_seo_hub_base_url`
  filter (default `{api}/hub/v1`).
- [ ] `src/PHP/Cloud/Hub/HubCredentials.php` — `save()`, `get_site_id()`,
  `get_shared_secret()` (decrypt), `is_enrolled()`, `clear()`; secret via
  `Encryption::encrypt()`; option `statute_seo_hub_site`.
- [ ] `src/PHP/Cloud/Hub/HubSigner.php` — `sign($body, $secret)` →
  `{timestamp, nonce, signature='sha256='.hash_hmac(...)}` (injectable
  timestamp/nonce for tests).

## HubClient
- [ ] `src/PHP/Cloud/Hub/HubClient.php`.
- [ ] `enroll()` — POST `{hub}/sites/register` w/ Bearer; store creds;
  idempotent.
- [ ] `build_telemetry()` — read latest snapshot (`get_series(1)`/`end()`):
    - [ ] `seo_score` from `avg_score` → `(int)` or `null`.
    - [ ] `missing_meta_count` from `missing_meta` → `(int)` or `null`.
    - [ ] `low_score_count` from `low_score` → `(int)` or `null`.
    - [ ] `posts_with_audits` from `posts_audited` → `(int)` or `null`.
    - [ ] `broken_links_count` from the guarded COUNT helper.
    - [ ] PHPDoc + `@since 1.0.0`.
- [ ] Broken-links helper — `Database::table_exists()` guard;
  `$wpdb->prepare("… WHERE is_resolved = %d", 0)`; missing table → `null`.
- [ ] `send_heartbeat()` — no-op if not connected; auto-`enroll()`;
  build body once with `wp_json_encode`; sign that exact string; POST to
  `{hub}/sites/{site_id}/heartbeat` with Bearer + three HMAC headers;
  retry once on 404; never fatal (return `WP_Error` + log).

## Scheduling + wiring
- [ ] `src/PHP/Jobs/HubHeartbeatJob.php` — `extends AbstractJob implements
  RecurringJobInterface`; hook `statute_seo_hub_heartbeat`; group
  `statute-seo-hub`; `DAY_IN_SECONDS` / `HOUR_IN_SECONDS`; `with_lock`.
- [ ] `JobDispatcher::PLUGIN_GROUPS` — add `'statute-seo-hub'`.
- [ ] `Plugin.php` — wire `HubClient`; register `HubHeartbeatJob`;
  schedule in `schedule_recurring_jobs()` only when cloud connected.

## Tests
- [ ] Five fields populate when snapshot + table exist.
- [ ] No-snapshot path: the four snapshot-derived fields are `null`;
  `broken_links_count` still populates (or `null` if table missing).
- [ ] Missing-table path: `broken_links_count` is `null`; others
  unaffected.
- [ ] `HubSigner` golden-vector matches Connect's scheme.
- [ ] HTTP integration: capture the heartbeat POST args and assert the
  five `data.*` keys + three HMAC headers + Bearer are present.

## Quality gates
- [ ] phpcs green (WordPress-Core + WordPress-Docs).
- [ ] PHPUnit green.
- [ ] No fatal on WP 6.x / PHP 8.x.
- [ ] Spec marked `Status: Verified`.

## Out of scope (defer)
- New audit computations.
- Per-post telemetry detail.
- Cadence changes.
- Pro-only telemetry tier.
- Historical snapshot backfill.
