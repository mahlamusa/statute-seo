# 059 — Account Model Completion (persist all fields Connect returns)

> **Priority:** P2 — MEDIUM (data loss / UI redundancy)
> **Effort:** Small | **Est.:** 1–2 days
> **Tier:** Free (foundation)
> **Status:** Not started
> **Paired with:** none (Connect already returns all five fields)

---

## 0. Design tenet

**Persist what the server gave us.** If Connect returns a field in
the token-exchange response, the local Account model should accept,
store, and surface it. Dropping fields silently forces every consumer
to make a second API call for data we already have, and creates a
quiet contract mismatch.

---

## 1. Problem

`src/PHP/Cloud/Account.php` constructor reads the token-exchange
response body but drops four fields that Connect returns:

- `credit_balance`
- `hub_registered_at`
- `organization_id`
- `organization_name`

Agent A's audit confirmed Connect emits all four. The fields are
visible in the wire response, then thrown away by the constructor.

In addition, `api_version` is hardcoded to `1` instead of reading
`(int) ( $body['api_version'] ?? 1 )` — so when Connect bumps its
contract version, the plugin will keep claiming `1` indefinitely.

Net effects:

- The Connections Vue page (`assets/js/pages/Connections.vue`) makes a
  separate API call to read `credit_balance` even though it was
  returned during the original token exchange.
- Pro features that key off organisation context have no local
  organisation_id to read.
- `hub_registered_at` (useful for "you've been connected since X")
  is never surfaced.
- `api_version` lies on every connected install.

---

## 2. Goals

- Extend `Account`'s constructor and serializer to round-trip all
  five fields (the four dropped fields + a non-hardcoded
  `api_version`).
- Extend `ConnectionStore` / the option storage layer that persists
  the Account so the new fields survive a reload.
- Update `assets/js/pages/Connections.vue` to read `credit_balance`
  from the existing Account payload rather than calling a separate
  endpoint (if the separate endpoint is wired in v1).
- Provide a graceful migration: existing connected installs have no
  saved values for the new fields yet. The first `/me` (or
  equivalent) refresh after upgrade backfills them. Until then,
  reading any of the new fields returns `null` / empty without
  fataling.

## 3. Non-goals

- Adding new server-side fields (Connect already emits all five).
- Designing a new Connections UI (only the credit-balance read path
  changes).
- Backfilling `hub_registered_at` for installs that never re-fetch
  `/me` — the field stays empty until the next refresh.
- Migration scripts that proactively re-call `/me` for every
  existing install on upgrade (graceful lazy backfill only).

---

## 4. Scope

### 4.1 Account model

- File: `src/PHP/Cloud/Account.php`.
- Constructor: read all five fields from `$body`:
  - `credit_balance` → `(int) ( $body['credit_balance'] ?? 0 )` (or
    `null` if the field is absent — see Open Q1).
  - `hub_registered_at` → `(string) ( $body['hub_registered_at'] ?? '' )`.
  - `organization_id` → `(string) ( $body['organization_id'] ?? '' )`
    (or `null`).
  - `organization_name` → `(string) ( $body['organization_name'] ?? '' )`.
  - `api_version` → `(int) ( $body['api_version'] ?? 1 )` (replace
    the hardcoded `1`).
- Add typed getters for each new field, plus PHPDoc.
- Update `to_array()` (or whatever serialiser the class uses) to
  emit all five fields so the option round-trips faithfully.

### 4.2 Storage round-trip

- `ConnectionStore` (or the option layer that calls
  `update_option( 'statute_seo_account', ... )`) must persist and
  re-hydrate the five fields without loss.
- The hydration path (`Account::from_array()` / equivalent) reads
  missing keys as `null` / empty (graceful for pre-migration data).

### 4.3 Connections UI

- `assets/js/pages/Connections.vue`: if the page currently makes a
  separate request to read `credit_balance` (the file is the source
  of truth — confirm during impact analysis), switch to reading it
  from the Account payload that the page already loads.
- If the page does not currently read `credit_balance`, this section
  is a no-op for v1 — surface it as part of the wider Connections
  redesign work (separate spec).

### 4.4 Migration / backfill

- No proactive migration script.
- Existing connected installs that upgrade to this version see empty
  values for the new fields until the next `/me` (or token-exchange
  refresh) populates them.
- The Account model treats missing values as `null` / empty —
  callers must defend against this.
- Document the lazy backfill behaviour in the spec deliverables and
  ship-notes.

---

## 5. Out of scope

- New endpoints, new fields beyond the five named here.
- Pro-only organisation-scoped features (consumers ship in Pro).
- A full Connections page redesign.
- A scheduled "refresh every connected install" cron.

---

## 6. Acceptance criteria

1. Connecting a fresh install populates all five fields on the
   Account, persists them, and survives a `wp_cache_flush()` /
   page reload.
2. An existing install upgrading to this version reads the new
   fields as `null` / empty until its next `/me` refresh, with no
   fatals or UI breakage.
3. `api_version` reflects whatever Connect returned (default `1`),
   not a hardcoded `1`.
4. `assets/js/pages/Connections.vue` reads `credit_balance` from the
   Account payload it already loads (when applicable — see §4.3
   conditional).
5. PHPUnit covers:
   - constructor populates each new field from a representative
     body,
   - missing keys hydrate as `null` / empty without fatal,
   - `to_array()` / serialiser round-trip preserves all five fields,
   - `api_version` is no longer hardcoded.
6. phpcs green (WordPress-Core + WordPress-Docs); phpunit green; no
   fatals on WP 6.x / PHP 8.x.

---

## 7. Compliance / safety

- Sanitise all values on the way in (typed casts; `sanitize_text_field`
  for strings).
- No new option keys created at the WP level — the existing
  `statute_seo_account` option absorbs the extra fields inside its
  serialised value.
- No PII concerns: `organization_id` / `organization_name` are
  organisation-level identifiers already emitted by Connect.

---

## 8. Risk areas

- **Hidden consumers.** Any code that calls `to_array()` or json-
  encodes the Account will start seeing extra keys. Impact analysis
  must confirm no consumer rejects unknown keys.
- **Missing-key handling.** Pre-migration data has no values for the
  new fields. Hydration MUST default gracefully — a fatal here is
  worse than no field at all.
- **Vue page coupling.** If `Connections.vue` currently relies on a
  separate `credit_balance` endpoint, the swap must not regress
  loading states or error handling. Keep the swap minimal.
- **`api_version` semantic shift.** Bumping from hardcoded `1` to
  server-driven means consumers downstream that key off `api_version
  === 1` may misbehave when Connect ships `2`. Audit consumers
  before merging.

---

## 9. Open questions

1. Should `credit_balance` default to `0` or `null` when absent? (Spec
   defaults to `null` — clearer signal of "unknown" vs "zero".)
2. Does `Connections.vue` currently call a separate
   `/credit_balance` endpoint? If yes, the swap in §4.3 is in scope;
   if no, defer to a Connections redesign spec.
3. Are there any existing consumers (Pro lookups, hooks) that key
   off `api_version === 1` and would silently break when Connect
   returns `2`? Audit before merging.

---

## 10. Deliverables

- `Account` constructor + getters + serialiser updated to round-trip
  all five fields (the four previously dropped + a non-hardcoded
  `api_version`).
- `ConnectionStore` / option layer round-trip updated (if needed).
- `assets/js/pages/Connections.vue` reads `credit_balance` from the
  Account payload (conditional — see §4.3 / Open Q2).
- Migration note in the spec / ship-notes describing the lazy
  backfill behaviour.
- PHPUnit coverage: constructor population, missing-key hydration,
  round-trip serialisation, non-hardcoded `api_version`.
