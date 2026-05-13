# Security Review — Spec 039 (Audit Redesign + SaaS Engine Extraction)

Manual audit across the three plugins implementing spec 039:

- `statute-seo` (free) — new `Audit/` + `Cloud/` namespaces, REST changes
- `statute-connect` (dev mock cloud)
- `statute-seo-pro` (paid pro plugin)

Scope is **only the changes introduced by spec 039** — pre-existing issues in unrelated files (Frontend/RichSnippet, etc.) are out of scope.

---

## Findings by severity

### 🔴 HIGH — SSRF in audit HTTP-touching criteria

**Where:** `statute-seo/src/PHP/Audit/AuditContext.php` lines 195–232 (`http_request`).

**What:** The audit engine extracts `<a href>` and `<img src>` URLs from post content (user-controlled by any user with `edit_post` capability) and passes them to `wp_remote_head()` / `wp_remote_get()` with `sslverify => false` and no URL validation. Affected criteria:

- `CanonicalSelfReferential` — fetches the rendered post URL via permalink (lower risk — uses internal URLs only)
- `SchemaJsonldValid` — same
- `HreflangValidOrAbsent` — same
- `OgImagePresent` — HEAD attachment image URL (internal)
- `TwitterCardPresent` — same
- **`ImageWeightUnderThreshold`** — HEAD every `<img src>` from post content ⚠️ user-controlled URL
- **`NoBrokenInternalLinks`** — HEAD every `<a href>` from post content ⚠️ user-controlled URL

The `NoBrokenInternalLinks` criterion does filter to `str_starts_with($url, home_url())` (line 78), which mitigates external SSRF for that specific criterion. But `ImageWeightUnderThreshold` does **not** filter — it HEADs every image URL in post content.

**Impact:** A user with edit-post capability can craft a post like:

```html
<img src="http://169.254.169.254/latest/meta-data/iam/security-credentials/">
<img src="http://localhost:8080/admin">
<img src="http://internal-jenkins.local/api/users">
<img src="http://10.0.0.1/router-config">
```

When the audit runs (on save, via Action Scheduler, or via the new `/audit-preview` REST endpoint), the WP server makes HEAD requests to each. The attacker learns whether each URL is reachable + response size via subtle timing/cache differences. Realistic scenarios:

- **AWS metadata endpoint** at `169.254.169.254` — confirms the WP host is on AWS; with imagined GET (not HEAD) extension could fetch IAM credentials → full AWS account compromise.
- **Internal port scan** — probe every port on `localhost` to enumerate services.
- **Internal network reconnaissance** — confirm hostnames like `internal-jenkins.local`, `wp-staging.internal`.

The new `audit-preview` REST endpoint amplifies this because any user with `statute_seo_optimizer` capability (lower-priv than edit_post on a specific post) can trigger the audit on any post.

`sslverify => false` is a separate, smaller issue: weakens HTTPS HEAD requests against MITM, though for HEAD-only fetches the impact is limited to leaking the URL existence.

**Fix:** validate URLs before fetching. Reject if any of:

1. Scheme is not `http` or `https`.
2. Host resolves to a private/reserved IP range (`127/8`, `10/8`, `172.16/12`, `192.168/16`, `169.254/16`, `::1`, `fc00::/7`, `fe80::/10`).
3. Host literal is a private IP (skip DNS).
4. Host is `localhost` or `.local` / `.internal` TLDs.

Apply this at the `AuditContext::http_request()` boundary so every criterion inherits the protection. Also remove `sslverify => false` — the default `true` is safer.

---

### 🟡 MEDIUM — Mock cloud plugin can hijack OAuth on a production install

**Where:** `statute-connect/src/PHP/Plugin.php` — registers `statute_seo_cloud_base_url` filter unconditionally on `plugins_loaded`.

**What:** If `statute-connect` is accidentally installed AND activated on a production site, its filter callback redirects the free plugin's connector traffic from the real `connect.statuteseo.com` to `home_url('/wp-json/statute-connect/v1')`. The mock auto-approves admin OAuth requests without real credentials, so any admin clicking "Connect Statute Cloud" gets a fake-but-valid token from the local mock. The admin would believe they're connected to the real cloud.

**Impact:** Misleading — the user thinks they have AI features but the local mock returns canned data. No data is leaked to an attacker, but the user is silently cheated. Also, the auto-approval semantics on a production site would let any admin "connect" without real cloud authentication.

**Fix:** Defense-in-depth in the mock plugin:

1. Refuse to activate (or bail in `boot()`) if `WP_DEBUG` is not true.
2. OR: refuse if the site hostname doesn't match `localhost`, `*.local`, `*.test`, `*.example`.
3. OR: a clear `WP_ADMIN_NOTICE` warning on every page load saying "Statute Connect is a development mock and must NOT be used in production."

The plugin name already includes "(Dev Mock)", which helps, but isn't a guarantee.

---

### 🟡 MEDIUM — Cloud base URL filter does not enforce HTTPS in production

**Where:** `statute-seo/src/PHP/Cloud/OAuthClient.php`, `ApiClient.php` — both resolve the cloud base URL via `apply_filters('statute_seo_cloud_base_url', 'https://connect.statuteseo.com')` and use it as-is.

**What:** A misconfigured filter (e.g., user sets it to `http://...`) would send OAuth tokens and post content over plaintext HTTP.

**Impact:** TLS downgrade. OAuth `code` (PKCE-protected, ephemeral) and `access_token` (long-lived) would transit in cleartext.

**Fix:** Reject base URLs not starting with `https://` unless `WP_DEBUG` is true (which lets the mock at `http://mpmf.local` keep working). One place to check, ideally inside `ApiClient` before every outbound call:

```php
$base = apply_filters( 'statute_seo_cloud_base_url', self::DEFAULT_BASE_URL );
if ( ! defined( 'WP_DEBUG' ) || ! WP_DEBUG ) {
    if ( ! str_starts_with( $base, 'https://' ) ) {
        return new WP_Error( 'insecure_cloud_url', 'Cloud URL must use HTTPS in production.' );
    }
}
```

---

### 🟡 MEDIUM — Audit preview endpoint accessible at lower privilege than post edit

**Where:** `statute-seo/src/PHP/REST/ContentController.php` — `audit_preview` endpoint uses `check_permission` callback.

**What:** `check_permission` grants access on `statute_seo_optimizer` OR `manage_options`. The endpoint accepts arbitrary `overrides` for post-meta keys and runs the full audit. The `overrides` filter only short-circuits keys the caller specifies, so unrelated meta reads still hit the DB — no privilege escalation through that mechanism.

But: a user with `statute_seo_optimizer` who lacks `edit_post` for a specific post can still trigger the audit on that post, viewing its full SEO meta + criteria results. Mild information disclosure.

**Impact:** Low. The audit data leaks SEO meta values (titles, descriptions, focus keywords) to users who couldn't otherwise see them. Sensitive only if the post is unpublished or private.

**Fix:** Add `current_user_can('edit_post', $post_id)` check on the `audit_preview` endpoint, OR at minimum reject when the post status is not 'publish' and the caller can't edit it.

---

### 🟡 MEDIUM — Webhook receiver does not bound payload size

**Where:** `statute-seo/src/PHP/Cloud/WebhookReceiver.php` — `handle()` reads `$request->get_body()` and `get_json_params()` without size limits.

**What:** An attacker who has stolen the `webhook_secret` (or who is the legitimate cloud sending an unusually large payload) can submit a 100MB+ JSON body. WordPress's REST API would buffer this in memory, potentially exhausting PHP memory.

**Impact:** DoS via memory exhaustion. Requires HMAC secret leak OR a compromised/abusive cloud-side. Lower severity because the secret is encrypted at rest and rotated on every token refresh.

**Fix:** Validate `Content-Length` header in `check_permission()` and reject anything over, say, 256KB (more than enough for legitimate audit/optimize result payloads).

---

### 🟢 LOW — `KeywordResearchHandler` defaults to user_id=1 on cross-context dispatch

**Where:** `statute-seo/src/PHP/Cloud/WebhookReceiver.php` line 215.

**What:** When the webhook callback dispatches a `keyword_research` result, `get_current_user_id()` returns 0 (server-to-server context, no WP session). The code falls back to user_id = 1 to namespace the transient that stores results for UI polling.

**Impact:** Results submitted on behalf of user X end up cached under user 1's transient. If user X opened a research request from the editor, polling for results never finds them — they get attributed to whoever is user ID 1. Privacy leak between users, and the feature is broken for non-admin users.

**Fix:** Plumb the originating user_id through the job submission → pending_jobs option → webhook payload. ApiClient should record `user_id = get_current_user_id()` in the pending job. WebhookReceiver should read it from there, not call `get_current_user_id()` again.

---

### 🟢 LOW — FQCN usage in audit_preview violates project style rule

**Where:** `statute-seo/src/PHP/REST/ContentController.php` — `new \StatuteSeo\Audit\AuditEngine()`.

**What:** Project CLAUDE.md says "NEVER use FQCNs in code." The `audit_preview` method I added uses one.

**Impact:** None at runtime. Style violation.

**Fix:** Add `use StatuteSeo\Audit\AuditEngine;` at the top of the file and use the short name.

---

### 🟢 LOW — Session-less webhook silently writes post meta

**Where:** `statute-seo/src/PHP/Cloud/Jobs/AuditJobHandler.php`, `OptimizeJobHandler.php`.

**What:** Webhook handlers call `update_post_meta()` from a request that has no logged-in user. WordPress doesn't enforce capabilities on direct `update_post_meta()` calls, so this works as intended — but it's worth noting that the meta-write trust boundary is the HMAC signature on the inbound request, not WP capabilities.

**Impact:** None — this is the intended design. Documenting for clarity.

**Fix:** None required. Code-level comment recommended: "Auth boundary is HMAC verification in `WebhookReceiver::check_permission`."

---

## Things that are SOLID

The following surfaces were audited and look good:

### OAuth 2.0 + PKCE (`Cloud/OAuthClient.php`)

- `random_bytes(32)` for code_verifier — 256 bits of entropy
- `random_bytes(16)` for state nonce — 128 bits
- S256 code_challenge derived correctly via `base64url(sha256(verifier))`
- `code_verifier` stored in transient keyed by state, deleted on use (single-use)
- State CSRF check on callback before any other action
- Token request uses HTTPS (when filter respects default)
- `wp_safe_redirect()` used on OAuth callback handler — prevents open-redirect-via-redirect_uri
- Token refresh path correctly disconnects on failure
- Webhook secret rotates on every token refresh per spec

### HMAC webhook signature (`Cloud/WebhookReceiver.php`)

- `hash_equals()` for constant-time comparison
- HMAC scope is `{timestamp}.{body}` — bound to both time and content
- Three layers: connected-account check, nonce replay, timestamp window, then HMAC
- Replay nonce stored in transient with 600s TTL, longer than the 300s timestamp window
- Failure modes return false (deny) — fail-closed
- Replay nonce stored AFTER signature verification, so bad sigs don't burn nonces
- Route pattern `[a-zA-Z0-9_-]+` constrains job_id before handler runs

### Token storage at rest (`Cloud/CredentialStore.php`)

- All sensitive fields (access_token, refresh_token, webhook_secret) encrypted via `StatuteSeo\Utils\Encryption` (uses `AUTH_KEY` salt)
- Decryption failure → option cleared, plugin returns to disconnected state (handles salt rotation gracefully)
- No tokens or webhook_secret ever returned from `/v1/cloud/account` admin REST endpoint
- No `credit_balance` cached — cloud is source of truth (per spec correction)

### REST capability checks

- `/cloud/connect`, `/cloud/disconnect`, `/cloud/account` all use `manage_options`
- `/posts/{id}/audit`, `/audit-details`, `/audit-preview` use `check_permission` (statute_seo_optimizer or manage_options)
- `/cloud-callback/{job_id}` correctly uses HMAC instead of WP capability — documented in the file's class-level docblock

### SQL injection in ported SiteAuditEngine

- All `$wpdb->prepare()` calls use `%s` placeholders built from `array_fill(0, count($post_types), '%s')`
- `$post_types` flows from sanitized `Settings::get('optimization', 'post_types', ...)` values
- The `// phpcs:disable` comment on the interpolation is accurate — only `%s` tokens are inlined

### Output escaping in admin pages

- `statute-connect/src/PHP/Admin/AdminPage.php` uses `esc_html_e` / `esc_html` / `esc_attr` consistently
- Connector admin notices use `esc_html__`

---

## Recommendations (ranked)

1. **Fix SSRF in `AuditContext::http_request()`** — HIGH. Whitelist scheme; reject private IPs and reserved hostnames. Remove `sslverify => false`. ~30 lines of code, single-point fix that protects every criterion.
2. **Add HTTPS enforcement on cloud base URL** — MEDIUM. One check inside ApiClient, gated by `! WP_DEBUG`. ~10 lines.
3. **Add a dev-environment guard to statute-connect** — MEDIUM. Refuse to register the cloud-base-url filter unless `WP_DEBUG`. ~5 lines.
4. **Restrict `audit_preview` to `edit_post`** — MEDIUM. One-line capability change. Or document that `statute_seo_optimizer` is intentionally broader.
5. **Bound webhook payload size** — MEDIUM. ~5 lines in WebhookReceiver permission check.
6. **Plumb user_id through cloud jobs** — LOW. Touch ApiClient::audit_post/optimize_post/keyword_research and WebhookReceiver dispatch. ~15 lines.
7. **Replace FQCN in `audit_preview`** — LOW. One-line `use` import.

Items 1–3 are the only ones I'd consider blockers for merging spec 039 to production. The rest are polish.
