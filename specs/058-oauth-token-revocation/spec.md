# 058 — OAuth Token Revocation on Disconnect

> **Priority:** P2 — MEDIUM (security defence-in-depth)
> **Effort:** Small | **Est.:** 1 day
> **Tier:** Free (security hardening)
> **Status:** Not started
> **Paired with:** none (Connect's `/oauth/revoke` already exists)

---

## 0. Design tenet

**Local cleanup is mandatory; remote cleanup is best-effort.** When a
site admin clicks "Disconnect", local credentials MUST be cleared
unconditionally — the user's trust signal is local, not networked.
Asking Connect to revoke the tokens is the right thing to do, but it
must never block or undo the local cleanup if Connect is unreachable.

Connect remains the source of truth for token validity and already
auto-expires tokens; this spec narrows the window between user intent
and server-side invalidation.

---

## 1. Problem

`src/PHP/Cloud/Connector.php` exposes a disconnect flow (REST + admin
action). Currently the disconnect handler clears the locally stored
credentials (access token, refresh token, account metadata, webhook
secret) but does **not** call Connect's
`POST /oauth/revoke` endpoint.

Consequence: the refresh token and access token remain valid
server-side until natural expiry. An attacker who exfiltrated the
tokens before the disconnect (or a stale backup/snapshot) can keep
using them even though the legitimate site believes it has
disconnected. This is silent security drift.

Connect already auto-expires tokens, so this is **defence in depth**
— not a critical break. But it is a free, cheap improvement that
visibly aligns "disconnect" with "tokens dead".

---

## 2. Goals

- Extend the disconnect handler in `src/PHP/Cloud/Connector.php` to
  POST `/oauth/revoke` with the active access token (and refresh
  token if Connect's contract expects both — see Open Q1).
- Make the revoke call **best-effort**: tolerate non-2xx responses,
  network failures, timeouts; never block the local cleanup, never
  surface the failure as a user-facing error.
- Log non-2xx outcomes at warning level for diagnostics (no PII / no
  raw tokens in logs).
- Local credentials MUST be cleared **regardless** of revoke
  outcome.

## 3. Non-goals

- Building a new disconnect UI (the existing flow is fine).
- Re-auth flow changes.
- Token rotation on a schedule (Connect handles expiry).
- Revoking on individual GSC / module disable (only on full
  disconnect).
- Auditing other places that clear credentials (e.g. uninstall) —
  uninstall already has no token to revoke if the user has
  disconnected first, and full uninstall without disconnect is rare
  enough to defer.

---

## 4. Scope

### 4.1 Locate the disconnect entry point

- Identify the exact method in `src/PHP/Cloud/Connector.php` that
  handles disconnect. Likely candidates:
  - `rest_disconnect()` (REST callback),
  - `disconnect()` (plain method),
  - an admin-post handler.
- Whichever method clears credentials is the one to extend; if there
  are multiple, route them all through a single private helper so
  the revoke call lives in one place.

### 4.2 Revoke call

- New private helper, e.g.
  `Connector::call_revoke_endpoint( string $access_token ): void`.
- Uses the existing authenticated HTTP client (`ApiClient` or the
  underlying `wp_remote_post`), POSTing to `/oauth/revoke` with the
  active token in the body or `Authorization` header per Connect's
  contract (see Open Q1).
- Short timeout (e.g. 5 seconds) — disconnect must feel snappy.
- Wrapped in try/catch (or `is_wp_error()` check) so no exception
  ever escapes.

### 4.3 Graceful failure semantics

- Non-2xx HTTP response → log warning (`error_log`) including the
  status code, **not** the token. Continue with local cleanup.
- `WP_Error` (network failure, timeout) → log warning. Continue with
  local cleanup.
- Connect already revoked / token unknown (404 / 410) → treat as
  success (idempotent).

### 4.4 Local cleanup ordering

- Order of operations on disconnect:
  1. Capture the current access token (and refresh token if Connect
     requires it) into a local variable.
  2. Clear local credentials (existing behaviour).
  3. Call `call_revoke_endpoint()` with the captured token.
- This order guarantees that even if step 3 raises an exception or
  blocks, the local clear has already happened.

---

## 5. Out of scope

- Selective per-scope revocation (Connect's endpoint revokes the
  whole grant).
- A separate "Revoke remote only" admin action.
- Refresh-token rotation policy changes (Connect's concern).
- Re-disconnect / retry queue if revoke fails (silent log is enough
  for v1).

---

## 6. Acceptance criteria

1. Disconnecting a connected site POSTs `/oauth/revoke` with the
   active token and clears local credentials.
2. If `/oauth/revoke` returns 5xx / 4xx / times out, the user still
   sees a successful disconnect and local credentials are gone.
3. A `WP_Error` from `wp_remote_post` does not surface as a fatal or
   admin notice.
4. Log entries on revoke failure include the HTTP status and a short
   reason but **never** the access or refresh token.
5. PHPUnit (Mockery) covers:
   - revoke call is made with the expected URL + payload shape,
   - graceful failure path (non-2xx → still disconnected locally),
   - graceful failure path (`WP_Error` → still disconnected locally).
6. phpcs green (WordPress-Core + WordPress-Docs); phpunit green; no
   fatals on WP 6.x / PHP 8.x.

---

## 7. Compliance / security

- This is a **defence-in-depth** measure; Connect already auto-
  expires tokens, so the system is not broken without it. The change
  narrows the window between user intent ("disconnect now") and
  server-side invalidation.
- No tokens are ever logged. Log entries use status codes and short
  error reasons only.
- The revoke call uses HTTPS via the existing client; no plaintext
  fallbacks.
- Capability check on the disconnect action is unchanged (already
  gated on `manage_options` / equivalent).

---

## 8. Risk areas

- **Endpoint contract assumption.** If Connect expects the refresh
  token (not the access token) in the body, the revoke call must
  match — see Open Q1.
- **Slow Connect.** A long-blocking revoke would make disconnect
  feel broken. Mitigation: 5-second timeout, runs after local clear.
- **Logging hygiene.** Easy to accidentally log the token when
  debugging. The PR review must explicitly confirm no token ever
  appears in the log line.
- **Double-disconnect.** If the user clicks twice rapidly, the
  second call has no token. The helper must handle empty-token
  input by no-op'ing (no exception, no log spam).

---

## 9. Open questions

1. **What does Connect's `/oauth/revoke` accept?** Access token only,
   refresh token only, or both? And in the body or as
   `Authorization: Bearer`? Confirm against Connect docs before
   coding.
2. Should the helper also clear any locally cached refresh-token
   expiry hints? (Current spec assumes the existing local cleanup
   already covers this.)
3. Do we want a `do_action( 'statute_seo_cloud_disconnected' )` hook
   fired after both local clear and revoke attempt? (Useful for Pro
   extensions; spec defaults to "yes" if not already present.)

---

## 10. Deliverables

- `Connector::call_revoke_endpoint()` private helper (or equivalent)
  posting to `/oauth/revoke` with short timeout + graceful failure.
- Disconnect handler updated to call the helper *after* local clear,
  using the captured token.
- Warning-level log on non-2xx / `WP_Error` without exposing tokens.
- PHPUnit (Mockery) coverage: success path, non-2xx path, `WP_Error`
  path, empty-token no-op.
- `do_action( 'statute_seo_cloud_disconnected' )` hook (if not
  already present — see Open Q3).
