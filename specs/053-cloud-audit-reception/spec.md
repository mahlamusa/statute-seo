# 053 — Cloud Audit Reception (service-agnostic)

> **Priority:** P1 — HIGH (broken feature path + vendor-name cleanup)
> **Effort:** Small | **Est.:** 1–2 days
> **Tier:** Free (foundation) — Pro reuses the same handler
> **Status:** Implemented
> **Paired with:** statute-connect spec `C13-cloud-audit-routing`
> **Date:** 2026-05-28

---

## 0. Design tenet

**The free plugin asks for an audit; the cloud decides how to fulfil
it.** The plugin must NOT know — and must not be able to choose —
which third-party SEO data service Statute Connect routes to
internally. Third-party vendor identifiers, per-provider job-type
variants, and provider-specific payload keys do not appear anywhere
in the plugin's distributable code. The boundary is a single
endpoint, a single job type, a single handler, and a single
normalised payload shape.

---

## 1. Problem

The current plugin code couples the free plugin to specific
third-party SEO data services:

- `src/PHP/Cloud/ApiClient.php:232-259` defines a public method that
  takes a service-name string argument, validates it against a
  hard-coded vendor allow-list, POSTs to a vendor-scoped URL family,
  and stores the pending job under a vendor-suffixed type. Every
  part of that surface — the method name, the argument, the URL
  pattern, the pending-job type — leaks vendor identity into the
  plugin.
- `src/PHP/Cloud/WebhookReceiver.php:244-284` `dispatch()` has no
  case for the provider-suffixed pending-job types those submissions
  create. Webhooks fall through to the generic `default` arm
  (`do_action( 'statute_seo_cloud_job_received' )`), which has no
  built-in listener, and the pending row is never `unset()` because
  that only happens inside matched-handler branches.
- `src/PHP/Activate.php` contains a legacy option-cleanup list
  naming vendor API-key options from a pre-cloud era. Those
  references are themselves vendor leaks and serve no current
  purpose — the options have not been written by the plugin for
  several releases.

Net effect:

1. Third-party vendor identifiers are visible in the plugin's
   distributable code — bad posture for a vendor-agnostic free
   product and a tax on every future routing change.
2. Every submitted audit job is effectively lost: the cloud
   completes the work, the webhook arrives, the dispatcher has no
   matching branch, and the pending row lingers.

Nothing on this code path is deployed (everything is in v1.0.0
development), so the deletion is direct — no deprecated wrapper, no
migrator, no transition window.

---

## 2. Goals

- Add `ApiClient::cloud_audit( array $params ): JobReceipt|WP_Error`.
  POSTs to `/v1/audit` (single, flat, vendor-agnostic path — no
  vendor prefix, no service segment). Stores the pending job with
  type `cloud_audit` — a single type for every audit, no
  per-provider variants.
- Delete the existing service-name-arg submission method from
  `ApiClient` outright. No wrapper, no alias, no notice.
- Add `src/PHP/Cloud/Jobs/CloudAuditHandler.php` with
  `public static function handle( int $post_id, array $payload ): void`,
  mirroring the signature of the existing on-site audit handler
  (`src/PHP/Cloud/Jobs/AuditJobHandler.php:62`). The on-site `audit`
  job is a different job (LLM checklist) and MUST NOT be touched.
- Add a `case 'cloud_audit':` arm to `dispatch()` in
  `src/PHP/Cloud/WebhookReceiver.php:244-284` that delegates to
  `CloudAuditHandler::handle()`. The new arm MUST `unset( $jobs[ $job_id ] )`
  on success and on known-terminal failure, matching the cleanup
  pattern used by the existing branches.
- Persist the normalised payload to a single provider-agnostic
  post meta key `_statute_seo_cloud_audit`, or, when
  `post_id == 0`, to the site-level option
  `statute_seo_cloud_audit`.
- Fire `do_action( 'statute_seo_cloud_audit_received', $post_id, $payload )`
  on every successful persist.
- Delete the vendor-named option-cleanup list from
  `src/PHP/Activate.php`. Orphan option rows on any stray dev
  install are accepted as harmless DB rows.
- Enforce the no-vendor-name posture with a hard grep gate (§6.6).

## 3. Non-goals

- Cloud-side provider routing or payload normalisation — that lives
  in statute-connect spec `C13-cloud-audit-routing`.
- Updating the Pro plugin's existing direct consumer of the deleted
  submission method. That consumer will break against this spec;
  the Pro repo's own work item is to switch to `cloud_audit()`.
  Both repos are in v1.0.0 development; the coordinated break is
  intentional and accepted.
- Cross-provider historical snapshots, charts, or trends.
- UI rendering of the new `_statute_seo_cloud_audit` data in the
  SEO drawer (follow-up; v1 stores only).

---

## 4. Scope

### 4.1 Submission — `ApiClient::cloud_audit()` (new)

- New public method on `StatuteSeo\Cloud\ApiClient`:
  `cloud_audit( array $params ): JobReceipt|WP_Error`.
- POSTs to `{base_url}/v1/audit` via the existing `request()`
  bearer-auth helper.
- Submission body (mirrors `C13-cloud-audit-routing` §4.2):
  ```
  {
    "site_url": "<required, valid URL>",
    "post_id":  <optional int; defaults to 0 for site-level>,
    "options": {
      "depth":             "site" | "page",   // default "site"
      "include_backlinks": true,              // default true
      "max_keywords":      100                // default 100
    }
  }
  ```
- On `HTTP 202 Accepted`, parses the receipt
  `{ "job_id": "<uuid>", "status": "queued", "eta_seconds": <int> }`
  and stores the pending job with type `cloud_audit`.
- Resolves `post_id` from `$params['post_id'] ?? 0` for the pending
  job row. Site-level audits use `0` and surface in the site
  option, not per-post meta — see §4.5.
- **Error responses from Connect** (`cloud_audit()` returns a
  `WP_Error` that preserves the HTTP status + body code so the
  caller can branch on each case; no pending job is stored on any
  error):
  - `422 Unprocessable Entity` — submission validation failed
    (invalid `site_url`, malformed `options`, etc.).
  - `426 Upgrade Required` with code `plan_upgrade_required` — the
    organisation is on a plan tier below `starter`.
  - `429 Too Many Requests` — either rate-limited or credit balance
    is zero. The credit-depletion variant carries header
    `X-Statute-Credits-Remaining: 0`.
  - `503 Service Unavailable` with code `no_provider_available` and
    header `Retry-After: 60` — Connect's upstream audit providers
    are temporarily unhealthy. Transient; no credit is charged.
    Calling code should surface a "try again shortly" message.

### 4.2 Submission — delete the old method

- The existing service-name-arg public method on `ApiClient` is
  **deleted outright**. No wrapper, no deprecation notice, no
  alias.
- Nothing else in the plugin distribution must reference that
  method (or its old URL pattern, or its old pending-job types)
  after deletion. The grep gate in §6.6 is the enforcement.

### 4.3 Reception — `CloudAuditHandler` (new)

- Location: `src/PHP/Cloud/Jobs/CloudAuditHandler.php`.
- Signature: `public static function handle( int $post_id, array $payload ): void`,
  matching the existing on-site handler signature
  (`src/PHP/Cloud/Jobs/AuditJobHandler.php:62`).
- Persists the normalised payload to:
  - `_statute_seo_cloud_audit` post meta when `$post_id > 0` and
    the post exists; OR
  - `statute_seo_cloud_audit` site option when `$post_id === 0`
    (site-level audit).
- Stored value is the normalised payload verbatim PLUS
  `received_at = current_time( 'mysql', true )`.
- Fires `do_action( 'statute_seo_cloud_audit_received', $post_id, $payload )`
  on every successful persist for Pro / extensions to hook.
- Terminal on bad input: if `$post_id > 0` and `get_post( $post_id )`
  returns null, log + return (do nothing). The dispatcher still
  removes the pending row.

### 4.4 Reception — dispatcher branch

- Add `case 'cloud_audit':` to the switch in
  `src/PHP/Cloud/WebhookReceiver.php:244-284` `dispatch()`.
- The new arm calls `CloudAuditHandler::handle( $post_id, $payload )`.
- The arm MUST `unset( $jobs[ $job_id ] )` on success AND on
  known-terminal failure.
- Do NOT alter the existing arms (`audit`, `optimize`,
  `bulk_optimize`, `keyword_research`, the three AI-cache TYPEs,
  `default`).

### 4.5 Storage contract — normalised payload

Connect ships this shape; the plugin persists it verbatim (plus
`received_at`):

```
{
  "audited_at":  "ISO-8601 string",
  "site_url":    "...",
  "summary": {
    "authority":                  int|null,
    "backlinks":                  int|null,
    "referring_domains":          int|null,
    "organic_traffic_estimate":   int|null,
    "organic_keywords_estimate":  int|null
  },
  "top_pages":    [ { "url": "...", "estimated_traffic": int, "top_keyword": "..." } ],
  "top_keywords": [ { "keyword": "...", "position": int, "estimated_traffic": int, "url": "..." } ]
}
```

Persisted under:

- post meta key (singular, provider-agnostic): `_statute_seo_cloud_audit`,
- site-level option (when `post_id == 0`): `statute_seo_cloud_audit`.

### 4.6 Vendor-name cleanup in `Activate.php`

- Delete the legacy option-cleanup list in `src/PHP/Activate.php`
  that enumerates vendor SEO-data API-key options. Those options
  have not been written by the plugin for several releases;
  removing the cleanup list eliminates the last vendor-name
  reference in the plugin's source tree.

### 4.7 Pending-job hygiene

- The `cloud_audit` dispatcher branch is responsible for unsetting
  the pending row on every terminal outcome (success, missing
  post, malformed payload). Logged failures use `error_log()` at
  info / warning level — never fatal, never user-visible.

---

## 5. Out of scope

- Cloud-side provider routing / normalisation (lives in
  statute-connect spec `C13-cloud-audit-routing`).
- Updating the Pro plugin's existing direct consumer of the
  deleted submission method — Pro's own work item.
- Cross-provider historical snapshots, charts, or trend tracking.
- UI rendering of the new `_statute_seo_cloud_audit` data in the
  SEO drawer (follow-up; v1 stores only).
- Quota / rate-limit UI; provider whitelisting on the plugin side
  (the plugin has no concept of providers).

---

## 6. Acceptance criteria

1. `ApiClient::cloud_audit()` POSTs to `/v1/audit` and stores a
   pending job of type `cloud_audit`.
2. A `cloud_audit` webhook persists the normalised payload (plus
   `received_at`) to `_statute_seo_cloud_audit` post meta when
   `post_id > 0`, or to the `statute_seo_cloud_audit` site option
   when `post_id == 0`.
3. `do_action( 'statute_seo_cloud_audit_received', $post_id, $payload )`
   fires exactly once per successful persist.
4. The pending job row is removed on every terminal branch of the
   new `cloud_audit` dispatcher arm (success, missing post,
   malformed payload).
5. The `src/PHP/Activate.php` cleanup list no longer enumerates any
   vendor SEO-data API-key option name.
6. **Grep gate (hard acceptance criterion):**
   `grep -rE 'ahrefs|semrush|moz|external_audit|_statute_seo_external_audit|v1/external' src/`
   returns NOTHING. The plugin's source tree contains no vendor
   identifier, no reference to the deleted method, no reference to
   any old vendor-suffixed meta key, and no reference to the
   deleted vendor-scoped endpoint family.
7. phpcs green (WordPress-Core + WordPress-Docs); phpunit green;
   no fatals on WP 6.x / PHP 8.x.

---

## 7. Compliance / WordPress.org

- All persisted data uses post meta / options with sanitisation
  (`sanitize_text_field` / typed casts / `esc_url_raw` per field
  shape).
- Webhook HMAC signature verification and replay protection are
  handled by the existing receiver path (statute-connect spec
  `C00` / statute-seo spec `052` infrastructure). Payloads from
  the cloud are treated as untrusted input even after HMAC
  verification.
- `CloudAuditHandler` defensively rejects payloads that contain
  any of the native provider-specific keys Connect's normaliser
  is contractually required to strip (per `C13` §4.7). On
  detection, log a warning and skip persistence — never silently
  store leaked provider data. This is belt-and-suspenders against
  a future Connect-side regression; `C13`'s golden-vector test is
  the primary enforcement.
- No vendor name appears anywhere in the plugin's user-facing or
  developer-facing strings.

---

## 8. Risk areas

- **Normalised-shape drift.** If `C13-cloud-audit-routing` ships a
  different normalised shape, this spec adjusts (see §9 Q3). The
  handler should be permissive on unknown extra keys.
- **Pending-row leakage.** The original bug. The new branch MUST
  unset the row on every terminal outcome — covered by tests for
  success, missing post, and malformed payload.
- **Grep-gate regression.** Reintroducing a vendor name (or the
  deleted method name, or any token from the deleted endpoint
  family) in a comment or string silently breaks the no-leak
  posture. The CI grep gate in §6.6 is the enforcement.
- **Coordinated Pro break.** The Pro repo's existing consumer of
  the deleted submission method will fail until Pro switches to
  `cloud_audit()`. Both repos are pre-1.0; the coordinated break
  is accepted.
- **Provider circuit-breaker → 503.** When Connect's upstream
  audit providers are all unhealthy, `cloud_audit()` returns a
  `WP_Error` carrying HTTP 503 + `Retry-After: 60`. Calling code
  must catch this and surface a transient-error message instead
  of treating it as a fatal failure. No credit is charged.
- **Cache-hit re-delivery (within 6h).** Connect caches identical
  submissions for 6 hours (`C13` §4.11). The plugin may therefore
  receive the same `cloud_audit` webhook payload more than once
  for a second identical submission. The handler is idempotent
  (overwrite is safe; only `received_at` changes); no special
  handling required.

---

## 9. Open questions

1. **Site-level audit storage.** Option `statute_seo_cloud_audit`
   (default — persistent until overwritten) vs `set_transient()`
   (auto-expiry). Default: option, to match per-post meta
   semantics.
2. **Drawer surfacing.** Where and when does the new
   `_statute_seo_cloud_audit` data render in the SEO drawer?
   Default: out of scope for this spec; a follow-up owns it.
3. **Normalised-shape contract authority.**
   `C13-cloud-audit-routing` is the source of truth. If it ships a
   different shape, this spec adjusts (handler stays permissive on
   extra keys).

---

## 10. Deliverables

- `ApiClient::cloud_audit( array $params ): JobReceipt|WP_Error`
  (new public method).
- Old service-name-arg submission method removed from
  `src/PHP/Cloud/ApiClient.php`.
- `src/PHP/Cloud/Jobs/CloudAuditHandler.php` (new) with
  `public static function handle( int $post_id, array $payload ): void`.
- `case 'cloud_audit':` arm added to
  `src/PHP/Cloud/WebhookReceiver.php:244-284` `dispatch()`, with
  pending-row cleanup on every terminal outcome.
- `do_action( 'statute_seo_cloud_audit_received', $post_id, $payload )`
  hook fired by `CloudAuditHandler` on success.
- Vendor-named option-cleanup list removed from
  `src/PHP/Activate.php`.
- CI / dev grep gate documented — see acceptance criterion 6.
- PHPUnit coverage: submission stores `cloud_audit` pending row;
  webhook persists per-post and site-level; pending row removed on
  every terminal branch; hook fires; grep gate passes.

Paired with statute-connect spec `C13-cloud-audit-routing`.
