# 059 — Implementation Plan

## Goal

Stop dropping data Connect already gives us. Extend the local Account
model + its storage layer to round-trip `credit_balance`,
`hub_registered_at`, `organization_id`, `organization_name`, and a
server-driven `api_version`. Update the Connections page to read
`credit_balance` from the existing payload instead of a separate API
call (when applicable). Existing installs lazily backfill on their
next `/me` refresh.

## Sequence

1. **Impact analysis.** Grep for every consumer of `Account`:
   - constructor signature,
   - `to_array()` / serialiser callers,
   - any code that destructures `body` from a token-exchange
     response,
   - any code that reads `api_version`.
   Confirm no consumer rejects unknown keys; record any consumer that
   keys off `api_version === 1` (Open Q3).
2. **Account constructor + getters.** Read the five fields from
   `$body` with graceful defaults. Add typed getters + PHPDoc.
3. **Serialiser.** Update `to_array()` (or equivalent) so the option
   round-trips faithfully. Hydrator reads missing keys as `null` /
   empty.
4. **Storage round-trip.** Confirm `ConnectionStore` (or the option
   layer) does not strip unknown keys; adjust if needed.
5. **Connections.vue.** If the page makes a separate API call for
   `credit_balance`, switch it to read from the Account payload it
   already loads. If it does not, this step is a no-op — note it in
   the spec.
6. **Tests.** PHPUnit for constructor population, missing-key
   hydration, serialiser round-trip, and `api_version` no longer
   hardcoded. JS-side change (if any) is exercised via existing Vue
   tests or a smoke check.
7. **Quality gates.** phpcs + PHPUnit.

## Dependencies

- `src/PHP/Cloud/Account.php` (the model).
- `ConnectionStore` / the option layer that persists Account.
- `assets/js/pages/Connections.vue` (UI consumer of `credit_balance`).
- Connect's token-exchange response shape (already emits all five
  fields per Agent A's audit).

## Risk areas

| Risk | Likelihood | Impact | Mitigation |
|------|------------|--------|------------|
| Pre-migration data fatals on missing keys | Medium | High (every existing install) | Hydrator reads missing keys as `null` / empty; explicit test for the pre-migration case |
| Hidden consumer of `to_array()` rejects unknown keys | Low | Medium | Impact-analysis grep before changing the serialiser |
| `api_version === 1` consumer breaks when Connect returns `2` | Low | Medium | Open Q3 audit before merging; if found, gate the consumer on a comparison-safe check |
| `Connections.vue` swap regresses loading / error states | Medium | Low | Keep the swap minimal — only replace the read path, not the surrounding UI |
| New field surfaces PII unexpectedly | Low | Low | `organization_id` / `organization_name` are org-level identifiers Connect already emits; no new PII surface |

## Acceptance criteria

Mirrors spec §6: all five fields populate, persist, and round-trip;
pre-migration data hydrates gracefully; `api_version` is server-
driven; Connections.vue reads `credit_balance` from the existing
payload when applicable; phpcs + PHPUnit green; no fatals on WP 6.x
/ PHP 8.x.

## Migration note

No proactive migration script. Existing connected installs see
`null` / empty for the new fields until the next token-exchange
refresh or `/me` call populates them. The Account model and every
caller must handle empty values without fatal.

## Out of scope

- New server-side fields.
- Pro organisation-scoped features that consume the new fields.
- A full Connections page redesign.
- A scheduled "refresh every connected install" cron.
