# 059 — Tasks

## Pre-work
- [ ] Grep for every consumer of `Account` (constructor, `to_array()`, `body` destructuring, `api_version` reads).
- [ ] Confirm no consumer rejects unknown keys when the serialised payload grows.
- [ ] Audit for `api_version === 1` consumers; record any found (Open Q3).
- [ ] Decide `credit_balance` default: `0` vs `null` (Open Q1). Spec defaults to `null`.
- [ ] Inspect `assets/js/pages/Connections.vue` to confirm whether a separate `credit_balance` request exists (Open Q2).

## Account model
- [ ] Update `src/PHP/Cloud/Account.php` constructor to read the five fields from `$body`:
  - [ ] `credit_balance` (default per Open Q1).
  - [ ] `hub_registered_at` (default empty string / null).
  - [ ] `organization_id` (default empty string / null).
  - [ ] `organization_name` (default empty string / null).
  - [ ] `api_version` as `(int) ( $body['api_version'] ?? 1 )` — REMOVE the hardcoded `1`.
- [ ] Add typed getters for each new field with PHPDoc (`@since` current version).
- [ ] Update class-level PHPDoc + `@since` tag for every edited method.

## Serialiser + storage round-trip
- [ ] Update `to_array()` (or equivalent) to emit all five fields.
- [ ] Update the hydrator (`from_array()` / equivalent) to read missing keys as `null` / empty.
- [ ] Confirm `ConnectionStore` / option layer does not strip unknown keys; adjust if it does.

## Connections UI (conditional)
- [ ] If `Connections.vue` currently calls a separate `credit_balance` endpoint → switch it to read from the existing Account payload.
- [ ] If not → no-op; record in spec / ship-notes for a future Connections redesign.
- [ ] Preserve existing loading + error states.

## Tests
- [ ] Constructor populates each new field from a representative `$body`.
- [ ] Missing-key hydration: every field gracefully defaults to `null` / empty / `0` with no fatal.
- [ ] `to_array()` round-trip preserves all five fields.
- [ ] `api_version` reflects `$body['api_version']` when present (e.g. `2`) and defaults to `1` when absent.
- [ ] Pre-migration data (stored Account without the new keys) hydrates without fatal.

## Quality gates
- [ ] phpcs green (WordPress-Core + WordPress-Docs).
- [ ] PHPUnit green.
- [ ] No fatal on WP 6.x / PHP 8.x.
- [ ] Spec marked `Status: Verified`.

## Out of scope (defer)
- New server-side fields.
- Pro organisation-scoped features.
- Full Connections page redesign.
- Scheduled refresh-every-install cron.
