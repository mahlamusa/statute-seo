# 060 — Tasks

## Pre-work
- [ ] Decide `[Resubmit]` link target (Open Q1). Spec defaults to the dashboard overview.
- [ ] Confirm Action Scheduler is loaded; plan `wp_schedule_event()` fallback if not.
- [ ] Confirm existing REST namespace conventions in the plugin (`statute-seo/v1` or similar).

## Stamping `submitted_at`
- [ ] Update `ApiClient::store_pending_job()` to write `submitted_at => time()` on every new row.
- [ ] Update PHPDoc + `@since` to current version.
- [ ] Ensure hydration tolerates legacy rows without `submitted_at` (treat absent as expired on prune).

## Prune helper
- [ ] Add a private helper (e.g. `ApiClient::prune_expired_pending_jobs(): int`) that reads the option, drops rows older than `STATUTE_SEO_PENDING_JOB_TTL`, logs each removed id at info level, returns count removed.
- [ ] Define `STATUTE_SEO_PENDING_JOB_TTL = 7 * DAY_IN_SECONDS` (filterable via `apply_filters( 'statute_seo_pending_job_ttl', ... )`).
- [ ] Log format: `[statute-seo] pruning expired pending job_id=X type=Y age=Zd` — never include payload or PII.

## Inline prune
- [ ] Call the helper at the top of `store_pending_job()` before appending the new row.

## Scheduled cleanup
- [ ] Register a daily Action Scheduler job `statute_seo_pending_jobs_cleanup` on plugin activation.
- [ ] Unregister on plugin deactivation.
- [ ] Fall back to `wp_schedule_event()` if Action Scheduler is unavailable.
- [ ] Hook handler calls the shared prune helper.
- [ ] Optionally register a one-shot `upgrader_process_complete` run for the plugin's own slug (Open Q3 — default yes).

## Stalled-jobs admin notice
- [ ] Admin notice handler hooked on `admin_notices`.
- [ ] Capability check: `manage_options`.
- [ ] Condition: at least one pending job with `submitted_at < ( time() - 48 * HOUR_IN_SECONDS )`.
- [ ] Throttle: per-user meta `_statute_seo_stalled_jobs_notice_dismissed_at` — skip notice if dismissed within last 7 days.
- [ ] Render copy: "X AI jobs have been pending more than 48 hours. The Hub webhook may be unreachable. [Resubmit] [Dismiss]" — translatable via `__()` / `_n()`.
- [ ] `[Dismiss]` records `time()` to the user meta key (nonce-guarded).
- [ ] `[Resubmit]` links to the dashboard overview (Open Q1 default) — nonce-guarded.

## REST endpoint
- [ ] Register `GET /wp-json/statute-seo/v1/pending-jobs/stalled-count` (match existing namespace).
- [ ] `permission_callback` returns `current_user_can( 'manage_options' )`.
- [ ] Response: `{ "stalled_count": int, "oldest_age_seconds": int|null }`.
- [ ] Unauthenticated callers receive 401 / 403.

## Tests
- [ ] Unit test: row with `submitted_at` older than 7 days is pruned on next `store_pending_job()` call (and logged).
- [ ] Unit test: legacy row without `submitted_at` is pruned on next pass.
- [ ] Integration test: daily cleanup cron prunes expired rows without a fresh submission.
- [ ] Mockery test: admin notice condition fires when ≥1 row is older than 48h; does NOT fire when all rows younger.
- [ ] Mockery test: per-user throttle suppresses the notice for 7 days after dismissal.
- [ ] REST test: endpoint returns the correct shape; unauthenticated request rejected.
- [ ] Concurrency note: two cleanup passes colliding do not fatal or double-count (best-effort idempotency).

## Quality gates
- [ ] phpcs green (WordPress-Core + WordPress-Docs).
- [ ] PHPUnit green.
- [ ] No fatal on WP 6.x / PHP 8.x.
- [ ] Spec marked `Status: Verified`.

## Out of scope (defer)
- Custom-table migration for pending jobs.
- Webhook retry / queue.
- Per-job-type TTL.
- Multisite-aware notice surfacing.
- Full automated `[Resubmit]` flow.
- Unrelated autoloaded-option cleanup.
