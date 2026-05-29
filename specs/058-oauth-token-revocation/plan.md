# 058 — Implementation Plan

## Goal

Narrow the window between a site admin clicking "Disconnect" and the
OAuth tokens becoming invalid server-side. Local cleanup remains
mandatory and unconditional; the revoke call is a best-effort
defence-in-depth addition.

## Sequence

1. **Locate the disconnect entry point.** Find the exact method in
   `src/PHP/Cloud/Connector.php` that clears local credentials. If
   there is more than one entry (REST + admin-post), route them
   through a single private helper so the revoke call is added in
   one place only.
2. **Confirm Connect's `/oauth/revoke` contract.** Resolve Open Q1
   (which token, where in the request) before coding.
3. **Add `call_revoke_endpoint()` helper.** Private method that
   POSTs to `/oauth/revoke` via the existing HTTP client, with a
   short timeout and a try/catch (or `is_wp_error()` guard) around
   it. Logs non-2xx + `WP_Error` at warning level without exposing
   tokens. No-op on empty token input.
4. **Reorder disconnect.** Capture the active token(s) → clear local
   credentials → call the helper. Order guarantees local clear
   happens even if the helper throws or blocks.
5. **Fire post-disconnect hook.** Add
   `do_action( 'statute_seo_cloud_disconnected' )` after the
   helper call if not already present (Open Q3).
6. **Tests.** Mockery-based unit tests covering the success path,
   non-2xx path, `WP_Error` path, and empty-token no-op. Assert that
   in every path, local credentials are gone after disconnect.
7. **Quality gates.** phpcs + PHPUnit.

## Dependencies

- Existing `StatuteSeo\Cloud\Connector` disconnect handler(s).
- Existing `StatuteSeo\Cloud\ApiClient` (or the lower-level
  `wp_remote_post`) for the HTTP call.
- Connect `/oauth/revoke` endpoint (already exists; see Open Q1 for
  contract confirmation).

## Risk areas

| Risk | Likelihood | Impact | Mitigation |
|------|------------|--------|------------|
| Wrong token sent to `/oauth/revoke` (access vs refresh) | Medium | Low (Connect ignores; nothing breaks) | Confirm Open Q1 against Connect docs before coding |
| Slow Connect response makes disconnect feel broken | Low | Medium | 5-second timeout; helper runs after local clear so UI is already updated |
| Token accidentally logged during debugging | Medium | High (security regression) | Code review explicitly checks every log line; tests assert tokens never appear in captured log output |
| Double-disconnect or stale handler call with no token | Low | Low | Helper no-ops on empty token input |
| Hidden second disconnect path skipped | Low | Medium | Step 1 routes all entry points through one helper; PR review confirms no other clear-credentials path exists |

## Acceptance criteria

Mirrors spec §6: disconnect always clears local credentials; revoke
call attempted with short timeout; non-2xx / `WP_Error` does not
surface or block; no tokens in logs; Mockery tests cover all three
paths; phpcs + PHPUnit green; no fatals on WP 6.x / PHP 8.x.

## Out of scope

- Per-scope selective revocation.
- A dedicated "Revoke remote only" admin action.
- Refresh-token rotation policy (Connect's concern).
- A retry queue on revoke failure.
