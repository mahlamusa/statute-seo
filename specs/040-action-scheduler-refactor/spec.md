# 040 — Action Scheduler Refactor

Replace every WP-Cron event and ad-hoc background pattern in the plugin with
[Action Scheduler](https://actionscheduler.org/), introduce a small
class-based job framework, and centralize all scheduling through a single
`JobDispatcher`.

This is a **complete refactor for v1.0.0**. There is no migration code, no
WP-Cron fallback, no installed user base. Dev data is disposable.

---

## Overview

The plugin currently mixes three scheduling mechanisms:

- **WP-Cron** for recurring maintenance and score snapshots, and for
  fallback when Action Scheduler is unavailable.
- **Action Scheduler** for audit jobs and IndexNow batches — but only behind
  a `function_exists( 'as_enqueue_async_action' )` guard, so AS use is
  optional.
- **Transient-based dedup** for queueing and per-post execution locks.

The result is two scheduler code paths to test, scattered `as_*` calls across
REST controllers / services / engines, and an orphaned hook
(`statute_seo_optimize_post`) that's enqueued but has no registered handler.

After this refactor:

- Action Scheduler is a hard dependency, vendored via Composer.
- Every background job is a class implementing `JobInterface`.
- All enqueueing goes through `StatuteSeo\Jobs\JobDispatcher::async()` /
  `::recurring()` / `::single()`.
- Failures throw exceptions; AS records them, and a central handler
  re-enqueues with exponential backoff (max 3 attempts).
- Jobs are grouped per subsystem so `Tools → Scheduled Actions` can be
  filtered cleanly.

---

## Goals

- Single scheduler (Action Scheduler) used exclusively for all background
  work in the plugin.
- One enqueue surface (`JobDispatcher`) — no `as_*` or `wp_*_event` calls
  outside `src/PHP/Jobs/`.
- Each job class is independently testable, self-describes its hook/group,
  and registers its own action handler.
- Robust against duplicate enqueue and concurrent execution of
  non-idempotent jobs (audit, score snapshot).
- Failed jobs are visible in the AS admin UI and retried with backoff.

## Non-Goals

- **No migration / backwards-compat code.** Plugin is in v1.0.0 development.
  Existing dev DB rows for cron events and the `statute_seo_*` Action
  Scheduler actions are wiped at refactor time.
- **No WP-Cron fallback.** If Action Scheduler isn't loaded, the plugin
  refuses to activate (composer-installed copy guarantees it always is).
- **Not implementing the orphaned `statute_seo_optimize_post` job.** It has
  no handler today and is dropped from the codebase. If bulk optimize is
  needed later, it gets a fresh, properly-handled job class.
- **No new logging table.** Use Action Scheduler's built-in log
  (`wp_actionscheduler_logs`) plus existing plugin log helper. No bespoke
  job-history schema.
- **No changes to job business logic.** Audit scoring, IndexNow API calls,
  log rotation, score snapshot computation — all unchanged. This refactor
  is mechanical.

---

## User Stories

### Plugin developer

- **US-1.** When I add a new background job, I create a class extending
  `AbstractJob`, declare its hook/group/args, implement `handle()`, and
  register it with `JobDispatcher::register( new MyJob() )`. No other
  bootstrap code is required.
  - **Acceptance:** A scaffold class of ~25 lines is the only thing needed
    to ship a new job. No edits to `Plugin.php` or other files beyond the
    job registration in `Plugin::init()`.

- **US-2.** When I want to enqueue a job, I call
  `JobDispatcher::async( new RunAuditJob( $post_id ) )` from anywhere
  (REST controllers, services, admin actions). I never call AS functions
  directly.
  - **Acceptance:** `grep -rn 'as_enqueue\|as_schedule\|wp_schedule\|wp_clear_scheduled\|wp_next_scheduled' src/PHP/`
    returns matches **only** inside `src/PHP/Jobs/`.

- **US-3.** When I enqueue the same job twice with the same args before the
  first one runs, the second call is silently dropped.
  - **Acceptance:** Calling
    `JobDispatcher::async( new RunAuditJob( 42 ) )` twice in succession
    results in exactly one pending action in `wp_actionscheduler_actions`
    for `( 'statute_seo_run_audit_post', [42], 'statute-seo-audit' )`.

### Site administrator

- **US-4.** I can see every background job the plugin has scheduled or run
  by visiting `Tools → Scheduled Actions` and filtering by group.
  - **Acceptance:** The group dropdown shows `statute-seo-audit`,
    `statute-seo-indexnow`, `statute-seo-scores`,
    `statute-seo-maintenance`. Each plugin job appears under its declared
    group.

- **US-5.** When a job fails (uncaught exception), the failure is recorded
  in AS with the exception message, and AS retries with backoff up to 3
  attempts before marking the action permanently failed.
  - **Acceptance:** Force a `RunAuditJob` to throw; observe in AS admin UI
    a failed row, then a retry ~1 min later, then ~5 min, then ~15 min,
    then permanent failure. Each attempt's exception trace is in the
    action's log.

### Plugin uninstaller

- **US-6.** When the plugin is deactivated, all of its pending recurring AS
  actions are unscheduled. When uninstalled, all of its pending and
  completed AS actions (across all four groups) are cleared.
  - **Acceptance:** After deactivation, no rows in
    `wp_actionscheduler_actions` for `statute-seo-*` groups have status
    `pending`. After uninstall, no rows at all.

---

## Technical Architecture

### Composer dependency

`composer.json`:

```json
{
    "require": {
        "php": ">=8.0",
        "woocommerce/action-scheduler": "^3.8"
    },
    "autoload": {
        "psr-4": { "StatuteSeo\\": "src/PHP/" }
    },
    "config": {
        "optimize-autoloader": true
    }
}
```

Bootstrap in `statute-seo.php` (very early, before any class loads
that touches the dispatcher):

```php
require_once __DIR__ . '/vendor/autoload.php';
require_once __DIR__ . '/vendor/woocommerce/action-scheduler/action-scheduler.php';
```

Action Scheduler's loader picks the newest copy across all loaded plugins
automatically — vendoring our own copy is safe.

`vendor/` is committed for the wp.org release (per existing plugin
convention; see existing build process). If `vendor/` is gitignored, the
build pipeline runs `composer install --no-dev` before zipping.

### File layout

```
src/PHP/Jobs/
    AbstractJob.php              # Base class implementing JobInterface
    JobDispatcher.php            # Static facade for all enqueueing
    JobInterface.php             # Contract every job implements
    JobException.php             # Marker exception type for handlers
    RetryHandler.php             # Hooks action_scheduler_failed_execution

    # Audit subsystem (group: statute-seo-audit)
    RunAuditJob.php              # existing; refactor to AbstractJob
    SiteAuditBatchJob.php        # existing; refactor to AbstractJob

    # IndexNow subsystem (group: statute-seo-indexnow)
    IndexNowBatchSubmitJob.php   # NEW class, extracted from IndexNowService

    # Scores subsystem (group: statute-seo-scores)
    RecordScoreSnapshotJob.php   # NEW class, replaces ScoreHistoryCron

    # Maintenance subsystem (group: statute-seo-maintenance)
    HourlyMaintenanceJob.php     # NEW class, replaces inline Plugin::run_maintenance enqueue

    # Migration (group: statute-seo-maintenance)
    MigratePluginDataJob.php     # existing; refactor to AbstractJob
```

`ScoreHistoryCron.php` is **deleted** after `RecordScoreSnapshotJob` is in
place.

### `JobInterface`

```php
namespace StatuteSeo\Jobs;

interface JobInterface {
    public function get_hook(): string;
    public function get_group(): string;
    public function get_args(): array;          // Primitive scalars only.
    public function get_priority(): int;         // AS priority, default 10.
    public function handle( ...$args ): void;    // Throws on failure.
}
```

### `AbstractJob`

Provides defaults:

- `get_priority()` returns `10`.
- `get_args()` returns `[]`.
- A `register()` method that wires `add_action( $this->get_hook(), [ $this, 'handle' ], 10, count( $this->get_args() ) )`.

Recurring jobs additionally implement `RecurringJobInterface`:

```php
interface RecurringJobInterface extends JobInterface {
    public function get_interval_seconds(): int;
    public function get_initial_delay_seconds(): int; // Default 0; offset on activation.
}
```

### `JobDispatcher`

Static facade. Holds the registry of recurring jobs (so the activation
hook knows what to schedule) and exposes the enqueue API:

```php
namespace StatuteSeo\Jobs;

class JobDispatcher {

    /** @var JobInterface[] */
    private static array $jobs = [];

    public static function register( JobInterface $job ): void {
        self::$jobs[ $job->get_hook() ] = $job;
        $job->register(); // Wires the AS action handler.
    }

    public static function async( JobInterface $job ): void {
        if ( as_has_scheduled_action( $job->get_hook(), $job->get_args(), $job->get_group() ) ) {
            return;
        }
        as_enqueue_async_action( $job->get_hook(), $job->get_args(), $job->get_group(), false, $job->get_priority() );
    }

    public static function single( JobInterface $job, int $delay_seconds ): void {
        if ( as_has_scheduled_action( $job->get_hook(), $job->get_args(), $job->get_group() ) ) {
            return;
        }
        as_schedule_single_action( time() + $delay_seconds, $job->get_hook(), $job->get_args(), $job->get_group(), false, $job->get_priority() );
    }

    public static function recurring( RecurringJobInterface $job ): void {
        if ( as_has_scheduled_action( $job->get_hook(), $job->get_args(), $job->get_group() ) ) {
            return;
        }
        as_schedule_recurring_action(
            time() + $job->get_initial_delay_seconds(),
            $job->get_interval_seconds(),
            $job->get_hook(),
            $job->get_args(),
            $job->get_group(),
            false,
            $job->get_priority()
        );
    }

    public static function unschedule( JobInterface $job ): void {
        as_unschedule_all_actions( $job->get_hook(), $job->get_args(), $job->get_group() );
    }

    public static function unschedule_group( string $group ): void {
        as_unschedule_all_actions( '', [], $group );
    }

    /** @return RecurringJobInterface[] */
    public static function get_recurring_jobs(): array {
        return array_filter( self::$jobs, fn( $j ) => $j instanceof RecurringJobInterface );
    }
}
```

### Job → hook → group mapping

| Job class                  | Hook                                     | Group                       | Type      | Schedule                          |
| -------------------------- | ---------------------------------------- | --------------------------- | --------- | --------------------------------- |
| `RunAuditJob`              | `statute_seo_run_audit_post`             | `statute-seo-audit`         | async     | enqueued on demand                |
| `SiteAuditBatchJob`        | `statute_seo_site_audit_batch`           | `statute-seo-audit`         | single    | chained, ~5s between batches      |
| `IndexNowBatchSubmitJob`   | `statute_seo_indexnow_batch_submit`      | `statute-seo-indexnow`      | single    | 30s after URL queued              |
| `RecordScoreSnapshotJob`   | `statute_seo_record_score_snapshot`      | `statute-seo-scores`        | recurring | daily, initial delay 1h           |
| `HourlyMaintenanceJob`     | `statute_seo_hourly_maintenance`         | `statute-seo-maintenance`   | recurring | hourly, initial delay 0           |
| `MigratePluginDataJob`     | `statute_seo_migrate_plugin`             | `statute-seo-maintenance`   | async     | enqueued on demand from migration UI |

### Dedup and execution locks

Two layers, intentionally:

**Layer 1 — enqueue dedup (in `JobDispatcher`):**
`as_has_scheduled_action()` is checked before every enqueue. If a pending
action with the same hook+args+group exists, the new enqueue is a no-op.

**Layer 2 — execution lock (per job, only where needed):**
For non-idempotent jobs (`RunAuditJob`, `RecordScoreSnapshotJob`), the
`handle()` method acquires a transient lock at start and releases it in a
`finally` block. This protects against two AS workers picking adjacent
runs of the same args, which Layer 1 doesn't prevent.

Existing transient names are preserved:

- `statute_seo_audit_lock_{post_id}` (TTL 120s)
- A new `statute_seo_score_snapshot_lock` (TTL 600s, daily job won't
  collide in practice but cheap to add)

Idempotent jobs (`SiteAuditBatchJob`, `IndexNowBatchSubmitJob`,
`HourlyMaintenanceJob`) skip Layer 2.

The old `statute_seo_audit_queued_*` and `statute_seo_optimize_queued_*`
transients are deleted from the codebase — Layer 1 replaces them.

### Failure handling and retry

`RetryHandler` registers on `action_scheduler_failed_execution`:

```php
add_action( 'action_scheduler_failed_execution', [ $this, 'retry_with_backoff' ], 10, 3 );
```

For any failed action whose hook starts with `statute_seo_` and whose group
is one of the four plugin groups:

- Inspect attempt count via a per-action transient
  (`statute_seo_retry_{action_id}` — TTL = action's original
  schedule + 1h).
- Retry schedule: 1min → 5min → 15min, then give up.
- On final failure, emit `do_action( 'statute_seo_job_failed', $hook, $args, $exception )` so existing log/notification code can hook in.

The retry transient is keyed by action_id (not hook+args), so re-enqueues
of the same job after natural completion start fresh at attempt 1.

### Activation / deactivation / uninstall

**Activation (`Activate.php`):**

```php
foreach ( JobDispatcher::get_recurring_jobs() as $job ) {
    JobDispatcher::recurring( $job );
}
```

`as_has_scheduled_action` inside `recurring()` makes this idempotent — safe
to call on every activation.

**Deactivation (`statute-seo.php` deactivation hook):**

```php
foreach ( [ 'statute-seo-audit', 'statute-seo-indexnow', 'statute-seo-scores', 'statute-seo-maintenance' ] as $group ) {
    JobDispatcher::unschedule_group( $group );
}
```

This clears pending actions across all four groups. Completed/failed rows
remain for audit purposes.

**Uninstall (`uninstall.php`, new file):**

Same as deactivation, plus deletes plugin options and any remaining lock
transients.

### Plugin bootstrap (`Plugin::init()`)

```php
JobDispatcher::register( new RunAuditJob() );
JobDispatcher::register( new SiteAuditBatchJob() );
JobDispatcher::register( new IndexNowBatchSubmitJob() );
JobDispatcher::register( new RecordScoreSnapshotJob() );
JobDispatcher::register( new HourlyMaintenanceJob() );
JobDispatcher::register( new MigratePluginDataJob() );

( new RetryHandler() )->register();
```

This is the only place that knows the full job inventory.

### Callsite changes (mechanical)

| Before                                                                        | After                                                                |
| ----------------------------------------------------------------------------- | -------------------------------------------------------------------- |
| `as_enqueue_async_action( 'statute_seo_run_audit_post', [ $id ], … )`         | `JobDispatcher::async( new RunAuditJob( $id ) )`                     |
| `wp_schedule_single_event( time() + 30, 'statute_seo_indexnow_batch_submit')` | `JobDispatcher::single( new IndexNowBatchSubmitJob(), 30 )`          |
| `wp_schedule_event( …, 'hourly', 'statute_seo_hourly_maintenance' )`          | (deleted — handled by `JobDispatcher::recurring()` on activation)    |
| `wp_clear_scheduled_hook( 'statute_seo_…' )`                                  | `JobDispatcher::unschedule_group( 'statute-seo-…' )`                 |
| `wp_next_scheduled( … )`                                                      | `as_next_scheduled_action( … )` — but only inside `JobDispatcher`    |
| Inline `if ( function_exists( 'as_…' ) ) … else wp_schedule_…`                | (deleted entirely)                                                   |
| `as_enqueue_async_action( 'statute_seo_optimize_post', … )`                   | (deleted — orphaned, no handler)                                     |
| `transient statute_seo_audit_queued_*`                                        | (deleted — Layer 1 replaces)                                         |

### Dev environment reset (one-time, manual)

Run via WP-CLI on the dev site before/after deploying the refactor:

```sh
wpp cron event delete statute_seo_hourly_maintenance
wpp cron event delete statute_seo_record_score_snapshot
wpp cron event delete statute_seo_indexnow_batch_submit
wpp cron event delete statute_seo_site_audit_batch
wpp action-scheduler run --batch-size=0  # process queue once
wpp db query "DELETE FROM wp_actionscheduler_actions WHERE hook LIKE 'statute_seo_%'"
wpp db query "DELETE FROM wp_actionscheduler_logs WHERE action_id NOT IN (SELECT action_id FROM wp_actionscheduler_actions)"
wpp db query "DELETE FROM wp_options WHERE option_name LIKE '_transient_statute_seo_audit_queued_%' OR option_name LIKE '_transient_statute_seo_optimize_queued_%'"
```

This is a manual dev-env step — not automated. Production does not exist
yet.

---

## Security Considerations

- **No new attack surface.** All `as_*` calls are server-side; nothing is
  exposed to unauthenticated users.
- **Argument serialization.** AS stores job args as JSON. `JobInterface`
  contract requires primitives only — never pass objects, closures, or
  resources. Reviewer must check this in PR review.
- **Transient locks** are read/written without nonces (server-internal),
  with short TTLs to bound the worst case if a worker dies mid-execution.
- **Capability checks** stay on the calling code (REST controllers, admin
  actions) — jobs themselves run with no user context, as is normal for
  scheduled work. Don't introduce capability checks inside `handle()`.

## Performance

- One extra DB query per `JobDispatcher::async()` call (the
  `as_has_scheduled_action` lookup). Negligible in normal flow; on hot
  paths (e.g. bulk audit enqueueing 1000 posts) consider buffering — but
  not in scope for this refactor.
- Action Scheduler's default queue runner uses WP-Cron to spawn its own
  worker every minute. AS-claimed performance characteristics apply
  unchanged.
- `as_unschedule_all_actions` on deactivation can be slow with thousands
  of pending actions. Acceptable for a deactivation flow; monitor in dev.

## Testing Requirements

- **Unit tests** (`tests/Unit/Jobs/`):
  - `JobDispatcherTest`: enqueue, dedup, single, recurring, unschedule,
    unschedule_group. Mock the `as_*` functions or wrap them behind a
    swappable adapter.
  - `RetryHandlerTest`: attempt counting, backoff schedule, give-up after
    3, fires `statute_seo_job_failed`.
  - One test per job class verifying `get_hook()`, `get_group()`,
    `get_args()` shape and that `register()` wires the action handler.

- **Integration tests** (run against a real WP + AS):
  - Activation → recurring jobs are scheduled in `wp_actionscheduler_actions`.
  - Deactivation → recurring jobs cleared.
  - Enqueue same async job twice → one row.
  - Run a job that throws → AS marks failed, RetryHandler re-enqueues.
  - `RunAuditJob::handle()` execution lock prevents concurrent run.

- **Manual smoke test on dev site:**
  - Trigger a single-post audit from the editor → audit completes,
    no duplicate runs.
  - Run a site-wide audit on a small site → batch chain completes.
  - Queue a few URLs to IndexNow → batch fires after ~30s.
  - Wait for daily score snapshot (or invoke handler manually) → row
    inserted.
  - Visit `Tools → Scheduled Actions`, verify group filter shows all four
    `statute-seo-*` groups.

---

## Implementation Phases

Each phase is independently reviewable and verifiable. Don't start the next
phase until the current one is verified.

### Phase 1 — Composer + bootstrap

1. Add `woocommerce/action-scheduler ^3.8` to `composer.json`.
2. Run `composer install`, commit `composer.lock` and `vendor/woocommerce/action-scheduler`.
3. Require AS bootstrap in `statute-seo.php` before any class loads.
4. Verify: `function_exists( 'as_enqueue_async_action' )` is true after
   plugin loads. AS admin UI appears under `Tools → Scheduled Actions`.

### Phase 2 — Job framework

1. Create `JobInterface`, `RecurringJobInterface`, `AbstractJob`,
   `JobException`, `JobDispatcher`, `RetryHandler` under `src/PHP/Jobs/`.
2. Add unit tests for `JobDispatcher` and `RetryHandler` against a
   stubbed AS adapter.
3. PHPDoc + phpcs/phpcbf clean (per global CLAUDE.md rules).
4. Verify: tests green, no callsite changes yet.

### Phase 3 — Refactor existing jobs

1. Refactor `RunAuditJob`, `SiteAuditBatchJob`, `MigratePluginDataJob`
   to extend `AbstractJob`. No behavior changes.
2. Extract IndexNow scheduling into `IndexNowBatchSubmitJob`. Update
   `IndexNowService` to call `JobDispatcher::single( new IndexNowBatchSubmitJob(), 30 )`.
3. Replace `ScoreHistoryCron` with `RecordScoreSnapshotJob` (recurring,
   daily). Delete `ScoreHistoryCron.php`.
4. Replace `Plugin::run_maintenance` scheduling with `HourlyMaintenanceJob`
   (recurring, hourly). The maintenance callback method itself stays.
5. Verify: every job class has its own unit test for hook/group/args; smoke
   test on dev site.

### Phase 4 — Callsite migration

1. Replace every `as_*` and `wp_*_event` call outside `src/PHP/Jobs/` with
   `JobDispatcher` equivalents.
2. Delete the orphaned `statute_seo_optimize_post` enqueue in
   `BulkActions.php`.
3. Delete every `function_exists( 'as_…' )` guard.
4. Delete `statute_seo_audit_queued_*` and `statute_seo_optimize_queued_*`
   transient code (Layer 1 dedup replaces them).
5. Run grep gate: `grep -rn 'as_enqueue\|as_schedule\|wp_schedule\|wp_clear_scheduled\|wp_next_scheduled' src/PHP/`
   matches only `src/PHP/Jobs/`. CI test should enforce this.
6. Verify: full smoke test on dev site (US-1 through US-6).

### Phase 5 — Activation / deactivation / uninstall

1. Update `Activate.php` to register-and-schedule recurring jobs via the
   dispatcher.
2. Update plugin deactivation hook to call
   `JobDispatcher::unschedule_group()` for all four groups.
3. Add `uninstall.php` (new file) — clears pending actions and plugin
   options.
4. Verify: deactivate plugin → no pending `statute-seo-*` actions remain.
   Reactivate → recurring jobs reappear.

### Phase 6 — Cleanup

1. Run `phpcs`, fix with `phpcbf` per the global rules.
2. Verify PHPDoc on every new/changed class and function (per global
   CLAUDE.md template).
3. Update README / inline docs to mention Action Scheduler dependency.
4. Final smoke test pass; mark spec complete.

---

## Open Questions

- **`vendor/` commit policy.** Existing plugin practice for shipping
  dependencies wasn't confirmed during the interview — verify whether
  `vendor/` is committed to the repo or built at release time, and adjust
  Phase 1.2 accordingly.
- **Retry handler scope.** The 1/5/15-minute backoff schedule is a
  reasonable default; if any specific job needs different behavior (e.g.
  IndexNow API rate-limit failures should back off longer), surface that
  during Phase 3 implementation rather than spec'ing it now.
