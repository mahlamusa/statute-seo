# 054 — Implementation Plan

## Goal

Stop sending a one-number heartbeat. Surface the four aggregate
metrics the plugin already computes (`missing_meta_count`,
`low_score_count`, `posts_with_audits`, `broken_links_count`) so
the agency can triage from the Hub. Backward-compatible:
nullable fields, no schema changes, no cadence change.

## Sequence

1. **Locate `ScoreHistoryService` read API.** Confirm there is a
   "get latest snapshot" method (Open Q1). If not, add a small
   wrapper.
2. **Add a broken-links count helper.** Table-existence-guarded
   query against `{$wpdb->prefix}statute_seo_broken_links` where
   `status = 'broken'`. Missing table → return `null`.
3. **Extend `HubClient::build_telemetry()`.** Append the four new
   keys; each defaults to `null` if its source is unavailable. Cast
   snapshot values to `int`.
4. **Backward-compatibility check.** Confirm older Connect
   deployments ignore extra keys. Smoke-test via a mocked endpoint
   that returns 2xx regardless of the extra fields.
5. **Tests.** PHPUnit for the four populated fields, the no-
   snapshot path, the missing-table path. HTTP integration test
   asserting the four new keys are in the heartbeat request body.
6. **Cross-reference C14.** Note the pairing with statute-connect
   `C14-hub-audit-telemetry-receive` in deliverables / ship-notes.
7. **Quality gates.** phpcs + PHPUnit.

## Dependencies

- `src/PHP/Cloud/Hub/HubClient.php` `build_telemetry()`.
- `src/PHP/Services/ScoreHistoryService.php` (`record_snapshot()`
  is the source of the aggregates we want to read back).
- `{$wpdb->prefix}statute_seo_broken_links` table.
- statute-connect spec `C14-hub-audit-telemetry-receive`
  (receiving side — must ship together or stay backward compatible
  if shipped first).

## Risk areas

| Risk | Likelihood | Impact | Mitigation |
|------|------------|--------|------------|
| Older Connect rejects extra keys | Low | Medium | Additive nullable fields; smoke-test with a mock that returns 2xx on extras |
| Broken-links table missing on old install | Medium | Medium | Table-existence guard; query failure → `null`, never fatal |
| Heartbeat path triggers a fresh snapshot computation | Low | Medium | Read from `ScoreHistoryService`'s cached latest, not a recompute path |
| Snapshot read raises on a fresh install with no snapshots | Medium | Low | Defensive read; missing → `null` for the three snapshot-derived fields |
| Wire-version drift between plugin and Connect | Low | Low | Spec defaults to no `telemetry_version` bump (Open Q3); nullable fields make the bump unnecessary |

## Acceptance criteria

Mirrors spec §6: heartbeat payload contains the four new fields,
populated when sources exist and `null` when not; older Connect
deployments tolerate the extras; phpcs + PHPUnit green; HTTP
integration test asserts the four new keys; no fatals on
WP 6.x / PHP 8.x.

## Out of scope

- New audit computations.
- Per-post telemetry detail.
- Cadence changes.
- Pro-only telemetry tier.
- Historical snapshot backfill.
