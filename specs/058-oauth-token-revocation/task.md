# 058 — Tasks

## Pre-work
- [ ] Confirm Connect's `/oauth/revoke` contract: access token vs refresh token; body vs `Authorization` header (Open Q1).
- [ ] Identify every disconnect entry point in `src/PHP/Cloud/Connector.php` (REST, admin-post, helper).
- [ ] Decide whether `do_action( 'statute_seo_cloud_disconnected' )` already exists; if not, add it (Open Q3).

## Helper
- [ ] Add `Connector::call_revoke_endpoint( string $access_token /*, ?string $refresh_token */ ): void`.
- [ ] POST to `/oauth/revoke` via the existing HTTP client with a 5-second timeout.
- [ ] Wrap in try/catch (or `is_wp_error()` check); never let an exception escape.
- [ ] Non-2xx response → `error_log()` warning with status code + short reason — never the token.
- [ ] `WP_Error` → `error_log()` warning with the error message — never the token.
- [ ] Empty-token input → no-op (no HTTP call, no log).
- [ ] Treat 404 / 410 as success (idempotent).

## Disconnect handler wiring
- [ ] Route all disconnect entry points through a single private path so the helper is called in one place only.
- [ ] Capture active token(s) BEFORE clearing local credentials.
- [ ] Clear local credentials (existing behaviour, unchanged).
- [ ] Call `call_revoke_endpoint()` AFTER local clear, using the captured token(s).
- [ ] Fire `do_action( 'statute_seo_cloud_disconnected' )` after the helper returns (if not already present).

## Tests (Mockery)
- [ ] Success path: revoke called with expected URL + payload shape; local credentials gone afterwards.
- [ ] Non-2xx path (mock 500, 401, 404): local credentials still gone; warning logged; no fatal.
- [ ] `WP_Error` path (mock network failure / timeout): local credentials still gone; warning logged; no fatal.
- [ ] Empty-token path: no HTTP call made; no log entry; local clear still runs.
- [ ] Assertion: in NO test does the captured log output contain the token string.

## Quality gates
- [ ] phpcs green (WordPress-Core + WordPress-Docs).
- [ ] PHPUnit green.
- [ ] No fatal on WP 6.x / PHP 8.x.
- [ ] Spec marked `Status: Verified`.

## Out of scope (defer)
- Per-scope selective revocation.
- Dedicated "Revoke remote only" admin action.
- Retry queue on revoke failure.
