# 053 — Tasks

## Pre-work
- [x] Confirm the normalised payload shape with statute-connect spec `C13-cloud-audit-routing`; if it differs from spec §4.5, update §4.5 before coding (Open Q3).
- [x] Decide site-level storage shape: option vs transient (spec §9 Q1). Default: option.

## Submission
- [x] Add `ApiClient::cloud_audit( array $params ): JobReceipt|WP_Error`:
  - [x] POST to `{base_url}/v1/audit` via the existing `request()` helper.
  - [x] Store pending job with type `cloud_audit` and `post_id` from `$params['post_id'] ?? 0`.
- [x] Delete the existing service-name-arg public method from `src/PHP/Cloud/ApiClient.php` entirely — no wrapper, no alias.

## CloudAuditHandler
- [x] Create `src/PHP/Cloud/Jobs/CloudAuditHandler.php`.
- [x] `public static function handle( int $post_id, array $payload ): void` (mirror `AuditJobHandler::handle()` at `src/PHP/Cloud/Jobs/AuditJobHandler.php:62` — do NOT modify that handler).
- [x] When `$post_id > 0`: if `get_post( $post_id )` is null, log + return; otherwise persist `$payload + ['received_at' => current_time( 'mysql', true )]` to post meta `_statute_seo_cloud_audit`.
- [x] When `$post_id === 0`: persist the same value to the site option `statute_seo_cloud_audit`.
- [x] Fire `do_action( 'statute_seo_cloud_audit_received', $post_id, $payload )` on every successful persist.

## Dispatcher branch
- [x] In `src/PHP/Cloud/WebhookReceiver.php:244-284` `dispatch()`, add `case 'cloud_audit':` that calls `CloudAuditHandler::handle( $post_id, $payload )`.
- [x] `unset( $jobs[ $job_id ] )` on every terminal outcome of the new arm (success, missing post, malformed payload), matching the existing branches' cleanup pattern.
- [x] Do not modify any existing arm (`audit`, `optimize`, `bulk_optimize`, `keyword_research`, `GenerateMetaHandler::TYPE`, `SuggestKeywordsHandler::TYPE`, `AnalyzeReadabilityHandler::TYPE`, `default`).

## Hook
- [x] Fire `do_action( 'statute_seo_cloud_audit_received', $post_id, $payload )` exactly once per successful persist from `CloudAuditHandler`.

## Vendor-name cleanup
- [x] Delete the legacy option-cleanup list in `src/PHP/Activate.php` that enumerates vendor SEO-data API-key options.
- [x] Confirm no other code references those old option keys.

## Grep gate
- [x] Confirm `grep -rE 'ahrefs|semrush|moz|external_audit|_statute_seo_external_audit|v1/external' src/` returns nothing.
- [x] Wire the grep as a CI / dev gate (or document it as the manual gate command in spec §6.6).

## Tests
- [x] `cloud_audit()` POSTs to `/v1/audit` and stores a `cloud_audit` pending row.
- [x] Webhook with `type=cloud_audit` and `post_id > 0` persists the payload (plus `received_at`) to `_statute_seo_cloud_audit` post meta and removes the pending row.
- [x] Webhook with `type=cloud_audit` and `post_id == 0` persists to the `statute_seo_cloud_audit` site option and removes the pending row.
- [x] Missing post (`post_id > 0` but `get_post()` null) — pending row removed, nothing persisted, no fatal.
- [x] Malformed payload — pending row removed, defensible default stored or skipped (assert chosen behaviour), no fatal.
- [x] `do_action( 'statute_seo_cloud_audit_received', ... )` fires exactly once per successful persist.
- [x] Dispatcher regression — an existing job type (e.g. `audit`) still resolves identically.
- [x] Grep gate — the command in spec §6.6 returns nothing.

## Docs
- [x] Update inline PHPDoc on `cloud_audit()`, `CloudAuditHandler`, and the new dispatcher arm (`@since` reflects the current version under development; ask if unknown).
- [x] Ensure the grep-gate command in spec §6.6 stays accurate after the sweep.

## Quality gates
- [x] phpcs green (WordPress-Core + WordPress-Docs).
- [x] PHPUnit green.
- [x] No fatal on WP 6.x / PHP 8.x.
- [x] Spec marked `Status: Verified`.

## Out of scope (defer)
- Cloud-side provider routing / normalisation (statute-connect `C13-cloud-audit-routing`).
- Updating the Pro plugin's existing direct consumer of the deleted submission method (Pro repo work item; interim breakage accepted).
- Cross-provider historical snapshots / trend charts.
- SEO drawer rendering of the new `_statute_seo_cloud_audit` data.
