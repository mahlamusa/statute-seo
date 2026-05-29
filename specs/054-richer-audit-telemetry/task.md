# 054 — Tasks

## Pre-work
- [ ] Confirm `ScoreHistoryService` exposes a "get latest snapshot" read API (Open Q1); add a small wrapper if not.
- [ ] Confirm `{$wpdb->prefix}statute_seo_broken_links` schema and the `status` column values (expected `broken` / `ok`).
- [ ] Cross-reference statute-connect `C14-hub-audit-telemetry-receive` for the field names + types it expects.
- [ ] Decide whether to bump `telemetry_version` (Open Q3). Spec defaults to "no".

## Broken-links count helper
- [ ] Add a small helper (private method on `HubClient` or a static util) that returns `int|null`.
- [ ] Guard the query with a table-existence check (`SHOW TABLES LIKE` or trap `$wpdb->last_error`).
- [ ] Use `$wpdb->prepare()` for the status value.
- [ ] Missing table or query failure → return `null` (not fatal).

## `build_telemetry()` extension
- [ ] Open `src/PHP/Cloud/Hub/HubClient.php` `build_telemetry()` (~213-230).
- [ ] Read latest snapshot from `ScoreHistoryService`.
- [ ] Add `missing_meta_count` from snapshot `missing_meta` → `(int)` or `null` if missing.
- [ ] Add `low_score_count` from snapshot `low_score` → `(int)` or `null` if missing.
- [ ] Add `posts_with_audits` from snapshot `posts_audited` → `(int)` or `null` if missing.
- [ ] Add `broken_links_count` from the helper.
- [ ] Update method PHPDoc + `@since` to the current version.

## Backward compatibility
- [ ] Confirm payload still validates against the existing wire shape (no removed / renamed keys).
- [ ] Smoke-test with a mocked endpoint that returns 2xx and ignores unknown keys.

## Tests
- [ ] All four fields populate when snapshot + table exist.
- [ ] No-snapshot path: `missing_meta_count`, `low_score_count`, `posts_with_audits` are `null`; `broken_links_count` still populates (or `null` if table also missing).
- [ ] Missing-table path: `broken_links_count` is `null`; other fields unaffected.
- [ ] Existing `seo_score` field is unchanged in shape and value.
- [ ] HTTP integration test: capture the heartbeat POST body and assert all four new keys are present.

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
