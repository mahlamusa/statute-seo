# 060 — Pending Jobs Lifecycle (TTL, cleanup, stalled-job notice)

> **Priority:** P1 — BLOCKER for long-running sites
> **Effort:** Medium | **Est.:** 3–4 days
> **Tier:** Free (foundation)
> **Status:** Not started
> **Paired with:** none

---

## 0. Design tenet

**Pending state must be terminal-or-bounded.** Every pending job is
either resolved by an inbound webhook (terminal) or pruned by time
(bounded). Without a TTL or cleanup path, a single unreachable
webhook leaks a row forever, and long-running sites accumulate
thousands of orphans in a single `wp_options` row.

The site admin also deserves to *know* when jobs are stalling, so a
broken webhook doesn't silently degrade the product.

---

## 1. Problem

`src/PHP/Cloud/ApiClient.php:340-359` `store_pending_job()` appends
to the `statute_seo_pending_jobs` option with:

- no upper bound on row count,
- no TTL on individual rows,
- no submission timestamp recorded against each row,
- no cleanup path anywhere else in the codebase.

If a webhook never arrives — Hub URL unreachable, HMAC signature
mismatch, server crash, Connect outage, mis-configured firewall —
the pending row lingers forever. Long-running sites accumulate
orphans inside a single autoloaded option, bloating
`alloptions` and silently degrading every request.

Worse: the site admin has no signal. The job appears to have been
submitted, never resolves, and the admin only notices weeks later
when the AI feature "stops working" — when in fact it never
recovered.

Spec 053 fixes the leak for `external_*` job types specifically.
This spec is the broader lifecycle: TTL, scheduled cleanup, admin
visibility for stalled jobs, and a polling endpoint for the
dashboard.

---

## 2. Goals

- Record `submitted_at` (unix timestamp) on every pending job row.
- On every `store_pending_job()` call, prune any row older than 7
  days. Log expired job_ids at info level.
- Schedule a daily Action Scheduler job
  `statute_seo_pending_jobs_cleanup` that runs the same prune
  logic — so sites with no new submissions still get cleaned.
- Render a dismissible admin notice (throttled to once per week
  per admin user) when any pending job is older than 48 hours:
  *"X AI jobs have been pending more than 48 hours. The Hub
  webhook may be unreachable. [Resubmit] [Dismiss]"*.
- Expose a small REST endpoint (capability `manage_options`) the
  dashboard can poll for the stalled-jobs count.

## 3. Non-goals

- Re-architecting pending jobs into a custom table (option storage
  stays for v1; future work could migrate).
- A queue / retry system for failed webhooks (Connect retries; the
  plugin just expires).
- Per-job-type TTL (one global 7-day TTL).
- The `[Resubmit]` button itself actually re-submitting (v1: the
  button is a link to the relevant module's UI; full re-submit
  flow is a follow-up).
- Cleaning up other autoloaded-option bloat unrelated to pending
  jobs.

---

## 4. Scope

### 4.1 `submitted_at` on every row

- File: `src/PHP/Cloud/ApiClient.php` `store_pending_job()`.
- Add `submitted_at => time()` to every new row written to
  `statute_seo_pending_jobs`.
- Hydration: rows without `submitted_at` (legacy) are treated as
  "old enough to prune" on the next cleanup pass (lazy
  migration).

### 4.2 Inline prune on every store

- Before appending, prune any row where
  `submitted_at < ( time() - 7 * DAY_IN_SECONDS )`.
- Log expired job_ids via `error_log()` at info level:
  `[statute-seo] pruning expired pending job_id=X type=Y age=Zd`.
- Constant: `STATUTE_SEO_PENDING_JOB_TTL = 7 * DAY_IN_SECONDS`
  (filterable via `apply_filters( 'statute_seo_pending_job_ttl',
  ... )`).

### 4.3 Scheduled cleanup

- New Action Scheduler recurring job:
  `statute_seo_pending_jobs_cleanup`, runs daily.
- Same prune logic as §4.2 (extract into a shared private helper
  to avoid duplication).
- Registered on plugin activation; unregistered on deactivation.

### 4.4 Stalled-jobs admin notice

- New admin notice handler that fires on `admin_notices` (or
  `network_admin_notices` if multisite-aware — defer multisite
  for v1).
- Condition: at least one pending job has
  `submitted_at < ( time() - 48 * HOUR_IN_SECONDS )`.
- Throttle: at most once per week per admin user. Use a per-user
  meta key like `_statute_seo_stalled_jobs_notice_dismissed_at`
  (unix timestamp).
- Dismissible: clicking "Dismiss" records the current timestamp
  in the user meta and hides the notice for 7 days.
- Copy: *"X AI jobs have been pending more than 48 hours. The Hub
  webhook may be unreachable. [Resubmit] [Dismiss]"* — X = count
  of stalled jobs.
- "Resubmit" links to the most relevant module UI (Open Q1) for
  v1; full automated re-submit is deferred.

### 4.5 REST endpoint for dashboard polling

- Route: `GET /wp-json/statute-seo/v1/pending-jobs/stalled-count`
  (route name TBD — match existing namespace conventions).
- Capability: `manage_options`.
- Response: `{ "stalled_count": int, "oldest_age_seconds": int|null }`.
- The dashboard can poll this to surface a live count without
  reading the full `wp_options` blob.

---

## 5. Out of scope

- Custom-table migration for pending jobs.
- Webhook retry / queue.
- Per-job-type TTL.
- Multisite-aware notice surfacing (single-site for v1).
- Full automated "Resubmit" flow.
- Cleaning up unrelated autoloaded options.

---

## 6. Acceptance criteria

1. Every new pending job row contains a `submitted_at` unix
   timestamp.
2. Calling `store_pending_job()` prunes any row older than 7 days
   in the same call (with an info-level log per pruned id).
3. The daily `statute_seo_pending_jobs_cleanup` action runs the
   same prune logic; sites with no new submissions still get
   cleaned.
4. When at least one pending job is older than 48 hours, the
   admin notice renders for users with `manage_options`, with the
   correct stalled count.
5. Dismissing the notice records a per-user timestamp; the notice
   does not re-appear for that user for 7 days.
6. `GET /wp-json/statute-seo/v1/pending-jobs/stalled-count`
   returns the stalled count and oldest-age in seconds; rejects
   unauthenticated callers with 401/403.
7. **Tests:**
   - Unit test: TTL expiry — a row with `submitted_at` older than 7
     days is pruned on the next `store_pending_job()` call.
   - Integration test: the cleanup cron prunes expired rows
     without a fresh submission.
   - Mockery test: the admin notice condition fires when at least
     one row is older than 48h (and does NOT fire when all rows
     are younger).
8. phpcs green (WordPress-Core + WordPress-Docs); phpunit green;
   no fatals on WP 6.x / PHP 8.x.

---

## 7. Compliance / safety

- All notice copy is translatable (`__()`, `_n()` for the
  pluralised count).
- "Dismiss" / "Resubmit" links are nonce-guarded.
- REST endpoint is capability-gated (`manage_options`) and uses
  `permission_callback`.
- No PII / no tokens / no payload bodies in the log lines —
  job_id + type + age only.
- The prune helper is idempotent and safe to call concurrently
  (two cleanup runs colliding produce no double-delete or fatal).

---

## 8. Risk areas

- **Option write contention.** `store_pending_job()` writes a
  potentially large option on every call. Inline prune helps
  bound size, but heavy concurrent writes still risk lost
  updates. Mitigation: keep the read-modify-write atomic via
  `update_option()`, accept the small lost-update window for v1.
- **Action Scheduler unavailable.** The plugin depends on Action
  Scheduler being loaded. Mitigation: defensive check; if AS is
  not present, fall back to a `wp_schedule_event()` daily hook.
- **Legacy rows without `submitted_at`.** Treat as expired on the
  next pass (lazy migration). Document in spec deliverables.
- **Notice fatigue.** Per-user 7-day throttle balances visibility
  vs noise. If users still complain, consider extending the
  throttle.
- **REST endpoint scraped by external monitoring.** Capability
  gating is enough; no rate-limit needed for v1 (it's a single
  integer read).

---

## 9. Open questions

1. Where exactly does `[Resubmit]` link to? The dashboard
   overview, the most-recently-submitted module, or a dedicated
   "stalled jobs" admin page? Spec defaults to the dashboard
   overview (least specific, lowest implementation cost).
2. Should the TTL be filterable for power users / hosts? Spec
   defaults to yes — `apply_filters(
   'statute_seo_pending_job_ttl', ... )`.
3. Should the cleanup job also fire on plugin update (in addition
   to daily)? Spec defaults to "yes" — register a one-shot run on
   `upgrader_process_complete` for the plugin's own slug.

---

## 10. Deliverables

- `store_pending_job()` writes `submitted_at` on every row and
  prunes expired rows inline.
- Shared private prune helper used by both the inline and
  scheduled paths.
- Daily Action Scheduler job `statute_seo_pending_jobs_cleanup`
  (registered on activation, unregistered on deactivation).
- Admin notice (throttled 7d per user, dismissible) for ≥1 job
  older than 48h.
- REST endpoint `GET /wp-json/statute-seo/v1/pending-jobs/stalled-count`
  (`manage_options` only).
- Constant + filter: `STATUTE_SEO_PENDING_JOB_TTL` /
  `statute_seo_pending_job_ttl`.
- PHPUnit + Mockery coverage:
  - TTL expiry unit test,
  - cleanup cron integration test,
  - admin notice Mockery test for the 48h trigger condition,
  - REST endpoint authentication + response shape test.
- Log lines on prune (info level, no PII).
