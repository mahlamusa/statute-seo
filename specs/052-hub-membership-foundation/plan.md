# 052 — Implementation Plan

## Goal

Make the free plugin a read-only SEO Hub member (foundation), with a
one-click, WordPress.org-compliant path to install Statute SEO Pro when
the agency offers it. Telemetry goes up; config sync stays a Pro
extension.

## Sequence

1. **Consent + opt-in.** Add `statute_seo_hub_enabled` (default false)
   to the cloud connection settings with disclosure copy. Gate
   everything below on it.
2. **Hub client.** `StatuteSeo\Cloud\Hub\Client::register()` →
   `POST /hub/v1/sites/register` via the existing bearer auth; store the
   returned `shared_secret` encrypted. Add an HMAC signer matching the
   connect side (C05 scheme).
3. **Heartbeat.** Register an Action Scheduler daily job that signs +
   POSTs read-only telemetry to `/hub/v1/sites/{id}/heartbeat`.
   Fail-soft, never blocks admin.
4. **Offer receiver.** Branch the existing webhook receiver on event
   type `provision_pro_offer`; persist the offer; render a dismissible
   admin notice.
5. **One-click installer.** An `admin-post` action (nonce +
   `install_plugins`/`activate_plugins`) that resolves the Pro source
   against an allow-listed `*.statuteseo.com` URL, checksum-verifies,
   runs `Plugin_Upgrader`, activates — or redirects to `checkout_url` if
   a license is required.
6. **Ack.** POST install/dismiss/failure to
   `/hub/v1/sites/{id}/provision-pro/ack`.
7. **Tests + hardening.** Cover register, heartbeat signing, offer
   receipt, installer guardrails, ack. phpcs + PHPUnit.

## Dependencies

- Existing `StatuteSeo\Cloud\ApiClient` (bearer auth, base-URL filters).
- Existing `WebhookReceiver` (HMAC + nonce + timestamp).
- statute-connect spec `C11` (telemetry tier open to free; the
  `provision_pro_offer` webhook + ack endpoint + wire contract).
- WordPress `Plugin_Upgrader` / filesystem API for the install.

## Risk areas

- **.org compliance.** Install MUST be user-initiated in-dashboard from
  an allow-listed, checksum-verified source. No autonomous install. This
  is the hard line.
- **Secret handling.** Encrypt the shared secret; never log; rotate on
  re-register.
- **Heartbeat resilience.** Async + fail-soft; respect the cloud
  unreachable backoff already in the connector.
- **Contract drift.** The `provision_pro_offer` payload + ack shape must
  match C11 exactly; agree the wire format before coding.

## Acceptance criteria

Mirrors spec §6: opt-in registers + schedules heartbeat; heartbeat
reaches the Hub signed; offer renders + one-click install works behind
capability/nonce/source guards (or redirects to checkout); ack posted;
no inbound config applied; PHPUnit + phpcs green.

## Out of scope

- Applying/pulling SEO profiles, multi-site management (Pro / P10).
- License purchase/validation (storefront/SLSWC).
- Autonomous remote install (model B).
