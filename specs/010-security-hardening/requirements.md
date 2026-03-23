# 010 - Security Hardening

## Overview

Address critical security issues in the plugin: replace base64 "encryption" with proper encryption, make the OpenAI model configurable, add rate limiting for API calls, complete uninstall cleanup, and audit all REST endpoints for nonce verification and input validation.

## Dependencies

- **Depends on:** none (foundational spec)
- **Blocks:** 011-test-coverage

## Requirements

### R1: Proper API Key Encryption

- Replace `base64_encode`/`base64_decode` in OpenAIService with actual encryption
- Use `sodium_crypto_secretbox` if available (PHP 7.2+, bundled with WordPress 5.2+)
- Fallback: `wp_salt('auth')` based AES-like encryption using `openssl_encrypt`/`openssl_decrypt`
- Migration: on first load after update, detect base64-encoded keys and re-encrypt with the new method
- Key derivation: use `wp_salt('auth')` + `wp_salt('secure_auth')` to derive the encryption key
- Store encrypted value in `seo_maestro_openai_key_encrypted` option (same key, new format)

### R2: Configurable OpenAI Model

- Add `openai_model` field to the Settings schema under the `api` group
- Field type: select dropdown with options:
  - `gpt-4o` (default)
  - `gpt-4o-mini`
  - `gpt-4-turbo`
  - `gpt-3.5-turbo`
- Replace hardcoded `'gpt-4-turbo-preview'` in `OpenAIService::call_chat()` with the configured model
- Validate that the selected model is in the allowed list (reject arbitrary strings)

### R3: Rate Limiting for OpenAI API Calls

- Add transient-based per-user throttling for OpenAI API calls
- Default limit: 10 calls per user per hour (configurable in settings)
- When rate limit is exceeded:
  - Return a clear error message: "Rate limit exceeded. Please try again in X minutes."
  - Log the rate limit hit
- Rate limit applies to: `optimize_content()` calls and any future AI endpoints
- Admin users can configure the rate limit in Settings > API group

### R4: Complete Uninstall Cleanup

- Current `uninstall.php` only removes capabilities
- Must also clean up:
  - Plugin options: `seo_maestro_settings`, `seo_maestro_openai_key_encrypted`, `seo_maestro_logs`, `seo_maestro_db_version`
  - All post meta with `_seo_maestro_` prefix (batch delete)
  - All transients with `seo_maestro_` prefix
  - All scheduled Action Scheduler hooks with `seo_maestro_` group
  - Any custom database tables if created
- Add a "Delete all data on uninstall" toggle in Settings > General (default: off)
- Only perform full cleanup if the toggle is enabled

### R5: Nonce Verification Audit

- Audit all REST endpoints in `src/PHP/REST/` controllers
- Verify that every endpoint uses `permission_callback` with appropriate capability checks
- Verify WP REST API nonce handling is in place (WordPress handles this via `X-WP-Nonce` header for authenticated requests)
- Ensure no endpoints are publicly accessible without authentication (except those that are intentionally public)
- Document findings in a security audit checklist

### R6: Input Validation Audit

- Audit all user-facing REST endpoints for proper input validation
- Verify all inputs are sanitized: `sanitize_text_field()`, `absint()`, `esc_url_raw()`, etc.
- Verify all outputs are escaped: `esc_html()`, `esc_attr()`, `wp_kses()`
- Check for SQL injection vectors: ensure all queries use `$wpdb->prepare()`
- Check for XSS vectors in any rendered output
- Fix any issues found

## Acceptance Criteria

1. API key stored in database cannot be decoded without WordPress salts
2. Existing base64-encoded keys are automatically migrated on first load
3. Changing OpenAI model in settings is reflected in API calls
4. Deprecated model `gpt-4-turbo-preview` is no longer referenced anywhere
5. Rate limiting correctly throttles after configured number of calls
6. Rate limit error message includes time until reset
7. Uninstall removes ALL plugin data when the cleanup toggle is enabled
8. Uninstall preserves data when the cleanup toggle is off (only removes capabilities)
9. No REST endpoint is accessible without appropriate authentication
10. No unvalidated user input reaches the database or output
