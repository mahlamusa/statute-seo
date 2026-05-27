# 052 — Tasks

## Pre-work
- [ ] Agree the `provision_pro_offer` payload + ack shape with statute-connect spec `C11`.
- [ ] Confirm Pro download source URL pattern + checksum/signature scheme on `*.statuteseo.com`.
- [ ] Decide checkout target when a license is required (spec §9 Q3).

## Consent + opt-in
- [ ] `statute_seo_hub_enabled` setting (default false), gated on cloud-connected.
- [ ] Disclosure copy in the connection settings screen.
- [ ] Revoke path: stop heartbeats + best-effort de-register.

## Hub client (foundation)
- [ ] `StatuteSeo\Cloud\Hub\Client::register()` → `POST /hub/v1/sites/register` (bearer auth, `{site_name, wp_version, plugin_version}`).
- [ ] Store returned `shared_secret` encrypted; rotate on re-register.
- [ ] HMAC signer matching the connect C05 scheme (timestamp.nonce.body).

## Heartbeat (telemetry up)
- [ ] Action Scheduler daily job `statute_seo_hub_heartbeat`.
- [ ] Signed `POST /hub/v1/sites/{id}/heartbeat` with `{health_score, issues_count, plugin_version, wp_version, edition:"free"}`.
- [ ] Fail-soft; respect cloud-unreachable backoff.

## Provisioning offer (one inbound, one-click)
- [ ] Branch `WebhookReceiver` on event `provision_pro_offer` (verify HMAC/nonce/timestamp).
- [ ] Persist offer (`statute_seo_pro_offer`, expires ~30d).
- [ ] Dismissible admin notice: "[Install Pro] [Dismiss]".
- [ ] `admin-post` install action: nonce + `install_plugins`/`activate_plugins`, source allow-list (`*.statuteseo.com`), checksum verify, `Plugin_Upgrader` install + activate.
- [ ] If license required → redirect to checkout instead of install.
- [ ] POST `/hub/v1/sites/{id}/provision-pro/ack` with outcome.

## Capability boundary
- [ ] Do NOT register `apply-profile` / `export-profile` (Pro/P10 only).
- [ ] If a config-sync event arrives at a free site, ignore + ack `pro_required`.

## Tests
- [ ] Register stores secret; heartbeat signs correctly.
- [ ] Offer receipt renders notice; expired offer ignored.
- [ ] Installer rejects: bad nonce, insufficient capability, non-allow-listed source, checksum mismatch.
- [ ] Ack posted on install/dismiss/failure.
- [ ] No inbound config ever applied.

## Quality gates
- [ ] PHPUnit green.
- [ ] phpcs green.
- [ ] No fatal on WP 6.x / PHP 8.x.
- [ ] Spec marked `Status: Verified`.

## Out of scope (defer)
- Profile apply/pull, multi-site management (Pro / P10).
- License purchase/validation (storefront/SLSWC).
- Autonomous remote install (model B).
