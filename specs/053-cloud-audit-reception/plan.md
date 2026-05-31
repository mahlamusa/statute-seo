# 053 — Implementation Plan

## Goal

Move the free plugin to a single, service-agnostic cloud audit
contract: one submission method (`ApiClient::cloud_audit()` → POST
`/v1/audit`), one job type (`cloud_audit`), one handler
(`CloudAuditHandler`), one normalised payload, one storage key
(`_statute_seo_cloud_audit` per post, `statute_seo_cloud_audit` at
site level). Delete the broken service-name-arg method outright.
Strip every vendor identifier from `src/` (including the
`Activate.php` cleanup list).

## Sequence

1. **Confirm the normalised payload shape.** Cross-reference Connect
   spec `C13-cloud-audit-routing` for the authoritative normalised
   shape (`summary`, `top_pages`, `top_keywords`, `audited_at`,
   `site_url`). If C13 ships a different shape, update spec §4.5
   before coding (Open Q3).
2. **Introduce `cloud_audit()`.** Add the new public method to
   `ApiClient`. POST to `/v1/audit`. Store pending job as
   `cloud_audit` with `post_id` from `$params['post_id'] ?? 0`.
3. **Delete the old method.** Remove the service-name-arg public
   method from `ApiClient` entirely — no wrapper, no alias.
4. **Add `CloudAuditHandler`.** New
   `src/PHP/Cloud/Jobs/CloudAuditHandler.php` with
   `public static function handle( int $post_id, array $payload ): void`,
   mirroring `AuditJobHandler::handle()`'s shape. Persists the
   payload verbatim plus `received_at` to
   `_statute_seo_cloud_audit` (per-post) or
   `statute_seo_cloud_audit` (site option when `post_id == 0`).
   Fires `do_action( 'statute_seo_cloud_audit_received', ... )` on
   every successful persist.
5. **Branch the dispatcher.** Add `case 'cloud_audit':` to
   `WebhookReceiver::dispatch()` (the switch at
   `src/PHP/Cloud/WebhookReceiver.php:244-284`). The new arm calls
   the handler and `unset( $jobs[ $job_id ] )` on every terminal
   outcome (success, missing post, malformed payload). Do not touch
   existing arms.
6. **Vendor-name cleanup in Activate.php.** Delete the legacy
   option-cleanup list that enumerates vendor SEO-data API-key
   options. Orphan option rows on stray dev installs are accepted
   as harmless DB rows.
7. **Grep gate.** Confirm the spec §6.6 command returns nothing.
   Document the gate command as part of the spec acceptance
   criteria.
8. **Tests + hardening.** Cover: submission stores the right
   pending type; webhook persists per-post and site-level; pending
   row removed on every terminal branch (success, missing post,
   malformed payload); the received-hook fires exactly once per
   persist; grep gate passes. phpcs + PHPUnit.

## Dependencies

- Existing `StatuteSeo\Cloud\ApiClient` (bearer-auth `request()`
  helper, `parse_receipt()`, `store_pending_job()`).
- Existing `StatuteSeo\Cloud\WebhookReceiver::dispatch()` switch at
  `src/PHP/Cloud/WebhookReceiver.php:244-284` (the branch point).
- Existing `StatuteSeo\Cloud\Jobs\AuditJobHandler::handle()` at
  `src/PHP/Cloud/Jobs/AuditJobHandler.php:62` — used ONLY as the
  shape reference; not modified.
- statute-connect spec `C13-cloud-audit-routing` (server-side
  routing + normalisation; authoritative for the payload shape).

## Risk areas

| Risk | Likelihood | Impact | Mitigation |
|------|------------|--------|------------|
| C13 ships a normalised shape different from spec §4.5 | Medium | High (handler stores junk or empty) | Confirm with C13 before coding; handler is permissive on unknown extra keys; tests assert the documented shape |
| Pending row keeps leaking on parse failure | Medium | Medium | `unset()` in every terminal arm of the new dispatcher branch; covered by tests for success, missing post, malformed payload |
| Grep-gate regression (vendor name, deleted method name, or any token from the deleted endpoint family reintroduced in a comment, string, hook, or meta key) | Medium | Medium | Run the gate command from spec §6.6 in CI; no allow-list — the gate must return nothing |
| Dispatcher change regresses existing job types | Low | High | Add a regression test that an existing arm (e.g. `audit`) still resolves identically; only add the new branch, do not refactor existing branches |
| Pro consumer of the deleted submission method breaks | High | Low (Pro is pre-1.0, tracks its own update) | Out of scope for this spec; Pro repo owns the corresponding update |

## Acceptance criteria

Mirrors spec §6: `cloud_audit()` POSTs to `/v1/audit` and stores a
`cloud_audit` pending row; the old service-name-arg method no
longer exists; webhook persists to `_statute_seo_cloud_audit`
(per-post) or `statute_seo_cloud_audit` (site option); the
received-hook fires once per successful persist; pending row
removed on every terminal branch; `Activate.php` cleanup list no
longer enumerates any vendor SEO-data API-key option; the grep
gate passes; phpcs + PHPUnit green; no fatals on WP 6.x / PHP 8.x.

## Out of scope

- Cloud-side provider routing / normalisation (lives in
  `C13-cloud-audit-routing`).
- Updating the Pro plugin's existing direct consumer of the
  deleted submission method (Pro repo work item; interim breakage
  accepted).
- Cross-provider historical snapshots, charts, or trend tracking.
- UI rendering of the new `_statute_seo_cloud_audit` data in the
  SEO drawer (follow-up; v1 stores only).
