# 060 — Implementation Plan

## Goal

Make `statute_seo_pending_jobs` self-bounded: every row carries a
submission timestamp, expires after 7 days (inline + scheduled),
surfaces a stalled-jobs admin notice at 48h, and exposes a small
REST endpoint for dashboard polling. No more orphan rows
accumulating forever; no more silent webhook outages.

## Sequence

1. **Add `submitted_at` to writes.** Update
   `ApiClient::store_pending_job()` to stamp every new row with
   `time()`. Legacy rows without the field are treated as expired
   on the next prune pass.
2. **Extract a prune helper.** Single private function that walks
   the option, drops rows older than the TTL, logs each removed
   id at info level, returns the count removed. Used by both the
   inline path and the scheduled path.
3. **Inline prune.** Call the helper at the top of every
   `store_pending_job()` invocation, before appending the new row.
4. **Scheduled cleanup.** Register a daily Action Scheduler job
   `statute_seo_pending_jobs_cleanup` (activation hook). Fallback
   to `wp_schedule_event()` if AS is unavailable. Unregister on
   deactivation. Optionally register a one-shot
   `upgrader_process_complete` listener (Open Q3).
5. **Stalled-jobs notice.** Admin notice handler that counts rows
   older than 48h, renders the dismissible notice with the count,
   throttles per user via user-meta timestamp (7-day cooldown).
6. **REST endpoint.** Register `GET
   /wp-json/statute-seo/v1/pending-jobs/stalled-count`
   (capability `manage_options`, `permission_callback`). Returns
   `{ stalled_count, oldest_age_seconds }`.
7. **Tests.** TTL unit test, cleanup cron integration test,
   admin-notice Mockery test, REST endpoint auth + shape test.
8. **Quality gates.** phpcs + PHPUnit.

## Dependencies

- `src/PHP/Cloud/ApiClient.php` `store_pending_job()`.
- Action Scheduler (with `wp_schedule_event()` fallback).
- WordPress admin notice surface + user-meta storage.
- Existing REST namespace conventions in the plugin.
- Filter `statute_seo_pending_job_ttl` (new, exposed for power
  users).

## Risk areas

| Risk | Likelihood | Impact | Mitigation |
|------|------------|--------|------------|
| Lost updates from concurrent `store_pending_job()` writers | Medium | Medium | Accept the small window for v1 (option storage); future custom-table migration would close it |
| Action Scheduler not loaded | Low | Medium | Defensive check + `wp_schedule_event()` fallback |
| Legacy rows without `submitted_at` fatal on prune | Low | High | Treat absent `submitted_at` as expired (lazy migration); covered by test |
| Notice fatigue (admins ignore it) | Medium | Low | 7-day per-user throttle balances signal vs noise; revisit if support feedback says otherwise |
| REST endpoint scraped or polled aggressively | Low | Low | Capability-gated; single integer read; no rate-limit needed for v1 |
| Cron prune deletes a row that a webhook is about to resolve | Low | Low | 7-day TTL is well past any reasonable webhook delivery window; webhook arriving after prune logs a benign warning |

## Acceptance criteria

Mirrors spec §6: every row has `submitted_at`; inline + cron prune
removes rows older than 7d; admin notice fires for ≥1 row older
than 48h (throttled per user); REST endpoint returns the count
with capability gating; PHPUnit + Mockery tests cover TTL,
cleanup, notice, and endpoint; phpcs + PHPUnit green; no fatals
on WP 6.x / PHP 8.x.

## Migration note

No proactive migration script. Legacy rows (no `submitted_at`)
are treated as expired on the next prune pass — they will be
removed within 24 hours of upgrade by the daily cleanup, or
sooner if a new submission triggers the inline prune.

## Out of scope

- Custom-table migration for pending jobs.
- Webhook retry / queue.
- Per-job-type TTL.
- Multisite-aware notice surfacing.
- Full automated "Resubmit" flow.
- Unrelated autoloaded-option cleanup.
