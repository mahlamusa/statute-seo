# 054 — Richer Hub Audit Telemetry (missing meta / low score / posts / broken links)

> **Priority:** P2 — FUNCTIONAL (Hub visibility uplift)
> **Effort:** Small | **Est.:** 1–2 days
> **Tier:** Free (foundation) — Hub renders the new fields
> **Status:** Not started
> **Paired with:** statute-connect spec `C14-hub-audit-telemetry-receive`

---

## 0. Design tenet

**Send what the agency needs to triage; do not invent metrics we
don't already compute.** The plugin already computes audit
aggregates and tracks broken links — heartbeat just dumps one
number and discards the rest. Sending the existing aggregates is
cheap, backward-compatible (new fields are nullable), and
immediately lifts what an agency can see in the Hub.

Paired with statute-connect's `C14-hub-audit-telemetry-receive`,
which accepts, stores, and displays the new fields.

---

## 1. Problem

`src/PHP/Cloud/Hub/HubClient.php:213-230` `build_telemetry()`
currently sends a single field: `seo_score`. Meanwhile:

- `src/PHP/Services/ScoreHistoryService.php:17-50` `record_snapshot()`
  already computes per-snapshot aggregates:
  - `avg_score`,
  - `posts_audited`,
  - `missing_meta`,
  - `low_score`.
- The plugin has a `statute_seo_broken_links` table whose `status`
  column tracks broken vs OK links — count is never aggregated to
  the Hub.

Net effect: the agency sees a single score per site. They cannot
spot a site with 200 missing meta descriptions, a sudden spike in
low-score posts, or a broken-link backlog from the Hub. They have
to open every site individually.

Connect's `C14-hub-audit-telemetry-receive` ships the receiving
side; this spec ships the sending side. Older Connect versions that
don't yet understand the new fields ignore them (the four new keys
are nullable / additive).

---

## 2. Goals

- Extend `HubClient::build_telemetry()` to include four additional
  fields from already-computed sources:
  - `missing_meta_count` — from the latest `ScoreHistoryService`
    snapshot.
  - `low_score_count` — same source.
  - `posts_with_audits` — same source (`posts_audited`).
  - `broken_links_count` — `SELECT COUNT(*) FROM
    {$wpdb->prefix}statute_seo_broken_links WHERE status = 'broken'`.
- All four fields are nullable in the payload — a Connect deployment
  that does not yet implement C14 ignores them harmlessly.
- No schema changes. No new option keys. No new computations — just
  surface what already exists.

## 3. Non-goals

- Computing new audit metrics (only surface existing ones).
- Real-time telemetry pushes (heartbeat cadence is unchanged —
  daily).
- Per-post detail in the heartbeat (aggregates only).
- A Pro-only metrics tier (this is foundation; Pro may add deeper
  context later).
- Migration / backfill of historical snapshots (we send the latest
  snapshot's aggregates; sites with no snapshot send `null` for the
  three snapshot-derived fields).

---

## 4. Scope

### 4.1 Extend `build_telemetry()`

- File: `src/PHP/Cloud/Hub/HubClient.php`.
- Method: `build_telemetry()` (lines ~213-230).
- Add four new keys to the returned array:
  - `missing_meta_count`,
  - `low_score_count`,
  - `posts_with_audits`,
  - `broken_links_count`.
- All four default to `null` if their source is unavailable (e.g. no
  snapshot exists yet; broken-links table missing on an old install).

### 4.2 Snapshot-derived fields

- Pull the latest snapshot via `ScoreHistoryService` (or whatever
  read API exposes it — confirm during implementation).
- Map snapshot keys to telemetry keys:
  - `missing_meta` → `missing_meta_count`,
  - `low_score` → `low_score_count`,
  - `posts_audited` → `posts_with_audits`.
- Cast each to `(int)`; missing or non-numeric → `null`.

### 4.3 Broken-links count

- Direct query against `{$wpdb->prefix}statute_seo_broken_links`:
  ```sql
  SELECT COUNT(*) FROM {$wpdb->prefix}statute_seo_broken_links
   WHERE status = 'broken'
  ```
- Use `$wpdb->prepare()` for the `status` value (even though it is a
  constant — defensive habit + phpcs-friendly).
- If the table does not exist (older install / fresh activation
  before the table was created), send `null`. Wrap in a quick
  `SHOW TABLES LIKE` guard or trap the wpdb error.

### 4.4 Backward compatibility

- All four new keys are nullable / additive.
- The wire contract version (`heartbeat_version` or equivalent, if
  present in current payload) is unchanged.
- A Connect deployment without `C14-hub-audit-telemetry-receive`
  ignores unknown keys; nothing breaks.

---

## 5. Out of scope

- New audit computations.
- Per-post telemetry detail.
- Heartbeat cadence changes.
- Pro-only telemetry tier.
- Backfilling historical snapshots.

---

## 6. Acceptance criteria

1. `build_telemetry()` returns a payload containing the existing
   `seo_score` field PLUS the four new fields.
2. When the latest snapshot is available, the three snapshot-derived
   fields are populated with the snapshot's values cast to `int`.
3. When no snapshot exists yet, the three snapshot-derived fields are
   `null` in the payload (the heartbeat still posts).
4. `broken_links_count` reflects the row count from
   `{$wpdb->prefix}statute_seo_broken_links` where `status = 'broken'`.
   Missing table → `null`.
5. **Integration test:** an HTTP integration test (capturing the
   heartbeat request payload) asserts all four new keys are present
   in the body.
6. Older Connect deployments that do not implement C14 still accept
   the heartbeat without error (smoke-tested manually or with a
   mocked endpoint that ignores extra keys).
7. phpcs green (WordPress-Core + WordPress-Docs); phpunit green; no
   fatals on WP 6.x / PHP 8.x.

---

## 7. Compliance / safety

- Read-only operation: no new data is computed, written, or exposed
  beyond what the plugin already tracks locally.
- The broken-links query uses `$wpdb->prepare()` for any non-
  literal value.
- No PII surfaced: counts only, no URLs / post titles / user data.
- Same daily cadence — no extra HTTP volume.

---

## 8. Risk areas

- **Connect not yet shipping C14.** Extra keys must be harmless to
  older Connect versions. Mitigation: nullable + additive; smoke-
  test against a mocked old endpoint.
- **Snapshot read performance.** `ScoreHistoryService` reads the
  latest snapshot — already optimised for the dashboard. Confirm
  the heartbeat path uses the same cached read, not a fresh
  computation.
- **Broken-links table missing.** Older installs may not have run
  the activation hook that creates the table. The query MUST
  defend with a table-exists check; failure → `null`, not fatal.
- **Heartbeat payload bloat.** Four extra integers is negligible
  (well under any reasonable wire-size threshold).

---

## 9. Open questions

1. Does `ScoreHistoryService` expose a "get latest snapshot" read
   API, or do we need a small wrapper? (Spec assumes there is one;
   confirm during implementation.)
2. Should we send `broken_links_count` even when the broken-links
   module / feature is disabled? (Spec defaults to "yes" — the count
   is a fact about the database, not the module state; an agency
   may want to see the legacy backlog.)
3. Do we want a `telemetry_version` bump in the payload to signal
   the new fields to downstream consumers? (Spec defaults to "no" —
   additive nullable fields don't require a version bump.)

---

## 10. Deliverables

- `HubClient::build_telemetry()` extended with `missing_meta_count`,
  `low_score_count`, `posts_with_audits`, `broken_links_count` — all
  nullable.
- Broken-links count helper (table-existence guarded, `$wpdb->prepare`).
- PHPUnit coverage:
  - all four fields populated when sources exist,
  - snapshot-derived fields `null` when no snapshot exists,
  - `broken_links_count` `null` when table missing,
  - existing `seo_score` field unchanged in shape and value.
- HTTP integration test asserting the heartbeat request body
  contains the four new keys.
- Reference statute-connect spec `C14-hub-audit-telemetry-receive`
  in deliverables / ship-notes so the receiving side is paired.
