# 052 — Hub Membership Foundation + Pro Provisioning (one-click)

> **Priority:** P1 — Strategic (freemium growth lever)
> **Effort:** Medium | **Est.:** 4–6 days
> **Tier:** Free (foundation) — Pro extends
> **Status:** Not started
> **Paired with:** statute-connect spec `C11-tiered-hub-capabilities`

---

## 0. Design tenet

**Foundation in free, Pro extends.** The free plugin ships the
*foundation* of Hub membership — read-only telemetry and visibility —
and Pro extends it with config sync (profile push/pull), deployments,
alerts, and team management. The free plugin is a read-only Hub member
that an agency can monitor and, with one click, upgrade.

This mirrors how the free plugin already relates to the cloud (it owns
the OAuth connector + AI/GSC foundation; Pro extends with external
audits, rank tracking, etc.).

---

## 1. Problem

The free plugin connects to the cloud for GSC + AI, but has **no Hub
client**: it cannot register with the SEO Hub, send heartbeats, appear
in an agency's multi-site dashboard, or be offered an upgrade. All Hub
code lives in (the not-yet-built) Pro plugin, so an agency can't even
*see* a client's free site, let alone upsell it.

We want the free plugin to become a **read-only Hub member**:
- opt-in (separate, revocable consent — Hub monitoring is NOT implied by
  connecting for GSC/AI),
- self-register + daily heartbeat (telemetry up only),
- receive a **Pro provisioning offer** from the Hub and surface it as a
  **one-click install** in the site's own wp-admin.

Config sync (receiving SEO profile changes) stays Pro-only.

---

## 2. Goals

- A "Connect to SEO Hub" opt-in in the plugin's cloud settings, default
  OFF, revocable, with clear copy about what the agency can see/do.
- On opt-in: `POST /hub/v1/sites/register` (reuse the cloud connector's
  authenticated client) and store the returned shared secret.
- A daily heartbeat (Action Scheduler) sending read-only telemetry:
  health score, plugin/WP version, issue counts, edition = free.
- A webhook receiver branch for the `provision_pro_offer` event that
  surfaces an admin notice + a one-click "Install Statute SEO Pro"
  action; on completion, POST an ack back to the Hub.
- 100% WordPress.org-compliant: the install is initiated by the site
  admin clicking in their own dashboard. No autonomous remote install.

## 3. Non-goals

- Receiving/applying SEO config profiles (`apply-profile`) — Pro only.
- Pushing config or managing other sites — Pro only.
- Selling/validating the Pro license — handled by the storefront/SLSWC;
  the one-click flow deep-links to checkout if no license is present.
- Autonomous (no-click) remote install — explicitly excluded.

---

## 4. Scope

### 4.1 Hub opt-in + consent

- New setting `statute_seo_hub_enabled` (bool, default false), surfaced
  in the cloud/connection settings screen, only available once the site
  is cloud-connected.
- Consent copy states plainly: "Your agency will see this site's health,
  version, and issue counts in the SEO Hub, and can offer you Statute
  SEO Pro. They cannot change your SEO settings on the free plugin."
- Revoking it stops heartbeats and de-registers (best-effort
  `DELETE`/flag on the Hub; tolerate failure).

### 4.2 Registration client (foundation — new in free)

- Reuse `StatuteSeo\Cloud\ApiClient` bearer auth to call
  `POST /hub/v1/sites/register` with
  `{site_name, wp_version, plugin_version}` (NOT `license_key` — free
  has none).
- Store the returned `shared_secret` encrypted (same pattern as
  `webhook_secret`) for signing heartbeats (per-site HMAC, scheme per
  C05 / connect).

### 4.3 Heartbeat (foundation — telemetry up only)

- Daily Action Scheduler job `statute_seo_hub_heartbeat` →
  `POST /hub/v1/sites/{id}/heartbeat` signed with the shared secret.
- Payload (read-only facts): `{health_score, issues_count,
  indexed_pages?, plugin_version, wp_version, edition: "free"}`.
- No inbound config applied. The Hub only reads.

### 4.4 Provisioning offer receiver (the one narrow inbound)

- Extend the existing webhook receiver
  (`/wp-json/statute-seo/v1/cloud-callback/{id}`) to branch on event
  type `provision_pro_offer` carrying `{offer_id, checkout_url,
  pro_download_hint}`.
- On receipt (HMAC + nonce + timestamp verified as today):
  - store a transient/option `statute_seo_pro_offer` with the offer.
  - render a **dismissible admin notice**: "Your agency offers Statute
    SEO Pro for this site. [Install Pro] [Dismiss]".
- **[Install Pro]** (a normal admin-post action with nonce +
  `install_plugins`/`activate_plugins` capability check) runs the
  WordPress `Plugin_Upgrader` against a **trusted, signed source**
  (`pro_download_hint` resolved against an allow-listed
  `*.statuteseo.com` URL, checksum-verified), then activates it.
  - If a license is required first, the action redirects to
    `checkout_url` instead of installing.
- After install/dismiss/failure, POST
  `/hub/v1/sites/{id}/provision-pro/ack` with the outcome.

### 4.5 Capability boundary (free vs Pro)

- The free plugin registers NO `apply-profile` / `export-profile`
  receiver. Those ship with Pro (spec P10). If the Hub ever pushes a
  config-sync event to a free site, the free receiver ignores it (logs
  + acks `pro_required`).

---

## 5. Out of scope

- Applying SEO profiles, pulling settings, multi-site management (Pro).
- License purchase/validation logic (storefront/SLSWC).
- Any no-click / scheduled auto-install.

---

## 6. Acceptance criteria

1. Hub opt-in is OFF by default; enabling it registers the site and
   schedules heartbeats; disabling stops them.
2. The daily heartbeat reaches `POST /hub/v1/sites/{id}/heartbeat`,
   HMAC-signed, and the site shows up read-only in the agency Hub.
3. A `provision_pro_offer` webhook renders the admin notice; **[Install
   Pro]** installs+activates Pro from a verified `*.statuteseo.com`
   source after a nonce + capability check, OR redirects to checkout if
   a license is needed.
4. The site POSTs a provisioning ack (installed/dismissed/failed) to the
   Hub.
5. No inbound config is ever applied by the free plugin.
6. PHPUnit green; phpcs green; no fatal on WP 6.x / PHP 8.x.

---

## 7. Compliance (WordPress.org)

The free plugin is .org-distributed, so:
- The install is **always** initiated by a human click in the site's own
  wp-admin (model A). No remote command auto-installs code.
- The Pro zip comes only from an **allow-listed, TLS, checksum-verified**
  `*.statuteseo.com` source — never an arbitrary URL from the payload.
- Capability (`install_plugins` / `activate_plugins`) + nonce gate the
  install action.
- The offer is dismissible and the Hub opt-in is revocable; nothing is
  silent or sticky.

---

## 8. Risk areas

- **Remote-install perception on .org.** Mitigation: install is
  user-initiated in-dashboard, source allow-listed + checksum-verified,
  fully disclosed in consent copy. Treat as the line we do not cross
  (no autonomous install).
- **Shared-secret handling.** Store encrypted; rotate on re-register;
  never log.
- **Heartbeat overhead.** Daily, async (Action Scheduler), fail-soft;
  never block admin requests.
- **Stale offer.** Expire `statute_seo_pro_offer` (e.g., 30 days); ack
  dismissal so the Hub stops re-offering.

---

## 9. Open questions

1. Does the free plugin auto-register on Hub opt-in, or only after the
   agency has *invited* the site? (Pairs with C11 §9 Q2.)
2. Should heartbeat include GSC-derived metrics (impressions/clicks) when
   GSC is connected, or stay plugin-local facts only for v1?
3. Where exactly does `[Install Pro]` send users when a license is
   required — storefront product page or a pre-filled checkout?

---

## 10. Deliverables

- Hub opt-in setting + consent UI in the connection screen.
- `StatuteSeo\Cloud\Hub\Client` (register + heartbeat) reusing ApiClient
  auth + the shared-secret HMAC signer.
- Action Scheduler heartbeat job.
- `provision_pro_offer` branch in the webhook receiver + admin notice +
  one-click installer (capability + nonce + allow-listed source).
- Provisioning ack POST.
- PHPUnit coverage for register, heartbeat signing, offer receipt,
  install guardrails (capability/nonce/source allow-list), ack.
