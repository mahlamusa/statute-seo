# 054 — Hub Audit Telemetry Sender (seo_score / missing meta / low score / posts / broken links)

> **Priority:** P2 — FUNCTIONAL (Hub visibility uplift)
> **Effort:** Small–Medium | **Est.:** 2–3 days
> **Tier:** Free (foundation) — Hub renders the new fields
> **Status:** Implemented
> **Paired with:** statute-connect spec `C14-hub-audit-telemetry-receive`

---

## 0. Reconciliation note (2026-05-29)

This spec was originally scaffolded as "extend an existing
`HubClient::build_telemetry()` (lines ~213-230) that already sends
`seo_score`." Verification against the live code found that **no hub
heartbeat sender exists** — there is no `src/PHP/Cloud/Hub/` directory,
no `HubClient`, no `build_telemetry()`, and no scheduled heartbeat. The
prerequisite "hub membership foundation" spec (referenced as `052`) was
never written. This spec therefore now **includes building the sender
foundation** (enrollment, credential storage, outbound HMAC signing, the
`HubClient`, and a daily job) in addition to the telemetry payload.

Two further corrections from the code:
- The broken-links table has **no `status` column**. Broken links are
  rows where `is_resolved = 0` (tinyint). The count query is
  `SELECT COUNT(*) … WHERE is_resolved = 0`, not `status = 'broken'`.
- The heartbeat must carry `seo_score` itself (sourced from the latest
  `ScoreHistoryService` snapshot `avg_score`) — Connect's `C14` adds the
  whole SEO-audit axis, `seo_score` included.

Reused unchanged: the OAuth cloud-account infra (`CredentialStore`,
`ApiClient`, `Account`, `OAuthClient`, `Encryption`), the Action
Scheduler job framework (`AbstractJob` + `RecurringJobInterface` +
`JobDispatcher`), `ScoreHistoryService`, and `Database::table_exists()`.

---

## 1. Problem

`ScoreHistoryService::record_snapshot()` already computes per-snapshot
aggregates (`avg_score`, `posts_audited`, `missing_meta`, `low_score`),
and the `statute_seo_broken_links` table tracks broken vs resolved
links — but none of this is ever sent to the Hub, because **the plugin
has no hub heartbeat sender at all**. Connect's
`C14-hub-audit-telemetry-receive` ships the receiving side; this spec
ships the sender (foundation + payload). Older Connect versions that
don't understand the new fields ignore them (the fields are nullable /
additive).

---

## 2. Goals

- Build a hub heartbeat sender (foundation): enroll the site with the
  Hub to obtain a `site_id` + `shared_secret`, store them encrypted,
  and POST a signed daily heartbeat.
- Send a telemetry `data` payload containing five fields from
  already-computed sources:
  - `seo_score` — latest `ScoreHistoryService` snapshot `avg_score`.
  - `missing_meta_count` — snapshot `missing_meta`.
  - `low_score_count` — snapshot `low_score`.
  - `posts_with_audits` — snapshot `posts_audited`.
  - `broken_links_count` — `COUNT(*) FROM
    {$wpdb->prefix}statute_seo_broken_links WHERE is_resolved = 0`.
- All five fields are nullable — a Connect deployment that does not yet
  implement C14 ignores them harmlessly.
- No new audit computations — just surface what already exists.

## 3. Non-goals

- Computing new audit metrics (only surface existing ones).
- Real-time telemetry pushes (heartbeat cadence is daily).
- Per-post detail in the heartbeat (aggregates only).
- A Pro-only metrics tier (this is foundation).
- Migration / backfill of historical snapshots.

---

## 4. Scope

### 4.1 Hub base + transport

- Reuse `STATUTE_SEO_API_BASE_URL` (`https://api.statuteseo.com`); the
  hub base is `{api}/hub/v1`, overridable via a `statute_seo_hub_base_url`
  filter for tests.
- POST via `wp_remote_post` / `wp_remote_request` following the
  `ApiClient` conventions (timeout, JSON encoding, error handling).

### 4.2 Enrollment + credential storage

- `HubCredentials` stores `site_id` + `shared_secret` in a dedicated
  option (`statute_seo_hub_site`); the secret is encrypted via
  `Encryption::encrypt()`.
- `HubClient::enroll()` — when the cloud account is connected and the
  site is not yet enrolled, `POST {hub}/sites/register` with the OAuth
  bearer token, parse `site_id` + `shared_secret` (returned once), and
  store them. Idempotent.

### 4.3 Outbound HMAC signing (must match Connect's `VerifySiteHmac`)

- `timestamp = time()`; `nonce = bin2hex(random_bytes(8))`.
- `signature = 'sha256=' . hash_hmac('sha256',
  "{timestamp}.{nonce}.{body}", $shared_secret)`.
- Headers: `X-Statute-Hub-Sig`, `X-Statute-Hub-Timestamp`,
  `X-Statute-Hub-Nonce`, plus `Authorization: Bearer <access_token>`.
- The `{body}` signed MUST be byte-identical to the body POSTed (encode
  once with `wp_json_encode`, sign that exact string).

### 4.4 Telemetry payload — `build_telemetry()`

Returns the `data` array with the five fields. Each value `(int)` or
`null` when its source is unavailable:
- Snapshot-derived: read the latest snapshot via
  `ScoreHistoryService::get_series(1)` then `end()`; map
  `avg_score → seo_score`, `missing_meta → missing_meta_count`,
  `low_score → low_score_count`, `posts_audited → posts_with_audits`;
  `(int)` each, or `null` if no snapshot.
- `broken_links_count`: see §4.5.

### 4.5 Broken-links count

- Direct query against `{$wpdb->prefix}statute_seo_broken_links`:
  ```sql
  SELECT COUNT(*) FROM {$wpdb->prefix}statute_seo_broken_links
   WHERE is_resolved = %d
  ```
  with `%d = 0`.
- Guard with `Database::table_exists( Database::get_broken_links_table() )`.
  If the table does not exist → `null` (not fatal).
- Use `$wpdb->prepare()` for the `is_resolved` value.

### 4.6 Scheduling

- `HubHeartbeatJob` (`extends AbstractJob implements
  RecurringJobInterface`): hook `statute_seo_hub_heartbeat`, group
  `statute-seo-hub` (added to `JobDispatcher::PLUGIN_GROUPS`), interval
  `DAY_IN_SECONDS`, initial delay `HOUR_IN_SECONDS`. `handle()` runs
  under `with_lock()` and calls `HubClient::send_heartbeat()`.
- Registered in `Plugin::register_hooks()`; scheduled in
  `Plugin::schedule_recurring_jobs()` only when the cloud account is
  connected.

### 4.7 Backward compatibility

- All five fields are nullable / additive; the wire shape is otherwise
  unchanged. A Connect deployment without C14 ignores unknown keys.

---

## 5. Out of scope

- New audit computations.
- Per-post telemetry detail.
- Heartbeat cadence changes.
- Pro-only telemetry tier.
- Backfilling historical snapshots.

---

## 6. Acceptance criteria

1. `build_telemetry()` returns a `data` payload with the five fields.
2. When the latest snapshot is available, the four snapshot-derived
   fields (`seo_score`, `missing_meta_count`, `low_score_count`,
   `posts_with_audits`) are populated with the snapshot's values cast to
   `int`.
3. When no snapshot exists yet, those four fields are `null` (the
   heartbeat still posts).
4. `broken_links_count` reflects the row count where `is_resolved = 0`.
   Missing table → `null`.
5. `HubSigner::sign()` produces `'sha256=' . hash_hmac('sha256',
   "{timestamp}.{nonce}.{body}", $secret)` — golden-vector test matches
   Connect's `HmacSigner` / `VerifySiteHmac` exactly.
6. **Integration test:** capture the heartbeat request — the body
   contains all five `data.*` keys and the three HMAC headers
   (`X-Statute-Hub-Sig` starts with `sha256=`, timestamp, nonce) plus
   the Bearer header are present.
7. Older Connect deployments that do not implement C14 still accept the
   heartbeat (additive nullable fields).
8. phpcs green (WordPress-Core + WordPress-Docs); phpunit green; no
   fatals on WP 6.x / PHP 8.x.

---

## 7. Compliance / safety

- Read-only on the local data: no new data computed or written beyond
  what the plugin already tracks; the broken-links query uses
  `$wpdb->prepare()`.
- No PII surfaced: counts + a score only — no URLs / titles / user data.
- The `shared_secret` is stored encrypted (`Encryption::encrypt()`).
- Same daily cadence — no extra HTTP volume beyond one heartbeat/day.

---

## 8. Risk areas

- **Connect not yet shipping C14.** Additive nullable fields; smoke-test
  against a mock that returns 2xx on extras.
- **Snapshot read performance.** Reads `ScoreHistoryService`'s cached
  latest snapshot (option-backed), not a recompute.
- **Broken-links table missing.** Table-existence guard → `null`.
- **HMAC body mismatch.** Sign the exact `wp_json_encode` output that is
  posted; covered by the integration + golden-vector tests.
- **Heartbeat payload bloat.** Five integers — negligible.

---

## 9. Open questions (resolved)

1. **Latest-snapshot read API.** `ScoreHistoryService::get_series(1)` +
   `end()`.
2. **Send `broken_links_count` when the module is disabled?** Yes — it
   is a fact about the database, not module state.
3. **`telemetry_version` bump?** No — additive nullable fields.

---

## 10. Deliverables

- `src/PHP/Cloud/Hub/HubCredentials.php` — encrypted `site_id` +
  `shared_secret` storage.
- `src/PHP/Cloud/Hub/HubSigner.php` — outbound HMAC matching Connect.
- `src/PHP/Cloud/Hub/HubClient.php` — `enroll()`, `build_telemetry()`
  (five nullable fields), `send_heartbeat()` (Bearer + HMAC).
- `src/PHP/Jobs/HubHeartbeatJob.php` — daily recurring job; group added
  to `JobDispatcher::PLUGIN_GROUPS`.
- `Plugin.php` wiring (service init + job register + schedule).
- PHPUnit coverage: five fields populated; snapshot-derived `null` when
  no snapshot; `broken_links_count` `null` when table missing;
  `HubSigner` golden-vector; HTTP integration asserting the five keys +
  three HMAC headers in the request.
- Reference statute-connect spec `C14-hub-audit-telemetry-receive`.
