# 054 — Implementation Plan

## Reconciliation (2026-05-29)

Verified against live code: there is **no hub heartbeat sender** —
no `HubClient`, no `build_telemetry()`, no `src/PHP/Cloud/Hub/`. The
prerequisite "hub membership" spec (`052`) was never written. This plan
therefore builds the sender foundation (enroll + credentials + outbound
HMAC + client + daily job) and the telemetry payload together. The
broken-links count uses `is_resolved = 0` (the table has no `status`
column). The OAuth cloud-account, jobs framework, `ScoreHistoryService`,
and `Database` helpers are reused unchanged.

## Goal

Send a signed daily hub heartbeat carrying the five aggregate metrics
the plugin already computes (`seo_score`, `missing_meta_count`,
`low_score_count`, `posts_with_audits`, `broken_links_count`) so the
agency can triage from the Hub. Backward-compatible: nullable fields,
no schema changes, daily cadence.

## Sequence

1. **Hub base + transport.** Reuse `STATUTE_SEO_API_BASE_URL` +
   `/hub/v1`; add `statute_seo_hub_base_url` filter for tests.
2. **Credential storage.** `HubCredentials` — encrypted `site_id` +
   `shared_secret` in option `statute_seo_hub_site`.
3. **HMAC signer.** `HubSigner::sign($body, $secret)` →
   `{timestamp, nonce, signature}` matching Connect's `VerifySiteHmac`.
4. **HubClient.** `enroll()` (POST `{hub}/sites/register` w/ Bearer →
   store creds), `build_telemetry()` (five nullable fields; snapshot via
   `get_series(1)`/`end()`; broken links via guarded
   `WHERE is_resolved = 0`), `send_heartbeat()` (sign exact JSON body,
   POST with Bearer + three HMAC headers; auto-enroll + retry once on
   404).
5. **Scheduling.** `HubHeartbeatJob` daily; group `statute-seo-hub`
   added to `JobDispatcher::PLUGIN_GROUPS`; register + schedule in
   `Plugin` (only when cloud connected).
6. **Tests.** PHPUnit for populated / no-snapshot / missing-table /
   golden-vector HMAC; HTTP integration asserting five keys + three HMAC
   headers in the request body.
7. **Cross-reference C14.** Pairing noted in deliverables.
8. **Quality gates.** phpcs + PHPUnit.

## Dependencies

- OAuth cloud account (`CredentialStore`, `ApiClient`, `Account`,
  `Encryption`).
- Jobs framework (`AbstractJob`, `RecurringJobInterface`,
  `JobDispatcher`).
- `ScoreHistoryService::get_series()`.
- `{$wpdb->prefix}statute_seo_broken_links` (`is_resolved` column);
  `Database::table_exists()` / `get_broken_links_table()`.
- statute-connect spec `C14-hub-audit-telemetry-receive` (receiver).

## Risk areas

| Risk | Likelihood | Impact | Mitigation |
|------|------------|--------|------------|
| Older Connect rejects extra keys | Low | Medium | Additive nullable fields; smoke-test with a mock 2xx on extras |
| Broken-links table missing | Medium | Medium | Table-existence guard → `null`, never fatal |
| HMAC body mismatch vs signed string | Medium | High | Sign the exact `wp_json_encode` output posted; golden-vector + integration tests |
| Heartbeat triggers a fresh snapshot computation | Low | Medium | Read cached latest snapshot, not a recompute |
| Snapshot read on fresh install with none | Medium | Low | Defensive read; missing → `null` for the four snapshot fields |

## Acceptance criteria

Mirrors spec §6.

## Out of scope

- New audit computations.
- Per-post telemetry detail.
- Cadence changes.
- Pro-only telemetry tier.
- Historical snapshot backfill.
