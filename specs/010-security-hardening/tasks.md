# 010 - Security Hardening: Tasks

**Depends on:** none (foundational)
**Blocks:** 011-test-coverage

## Encryption

- [ ] Create `src/PHP/Utils/Encryption.php` with `encrypt()`, `decrypt()`, `derive_key()` using sodium_crypto_secretbox with openssl fallback (wp-plugin-development) **[L]**
- [ ] Add `is_base64_legacy()` detection method to identify old base64-encoded keys (wp-plugin-development) **[S]**
- [ ] Replace `encrypt()`/`decrypt()` in OpenAIService.php with calls to `Encryption` utility (wp-plugin-development) **[S]**
- [ ] Add migration logic in `get_secure_api_key()`: detect legacy base64, re-encrypt, save back (wp-plugin-development) **[M]**
- [ ] Write unit tests for Encryption roundtrip and legacy detection (wp-phpstan) **[M]**

## Configurable OpenAI Model

- [ ] Add `openai_model` select field to Settings schema `api` group with options: gpt-4o (default), gpt-4o-mini, gpt-4-turbo, gpt-3.5-turbo (wp-plugin-development) **[S]**
- [ ] Replace hardcoded `'gpt-4-turbo-preview'` in `call_chat()` with `Settings::get('api', 'openai_model', 'gpt-4o')` (wp-plugin-development) **[S]**
- [ ] Add validation: reject model values not in the allowed list (harden) **[S]**

## Rate Limiting

- [ ] Add `rate_limit` number field to Settings schema `api` group (default: 10 calls/user/hour) (wp-plugin-development) **[S]**
- [ ] Implement transient-based per-user rate limiting in `call_chat()` method (harden) **[M]**
- [ ] Return clear error message with time-until-reset when rate limit is exceeded (harden) **[S]**
- [ ] Log rate limit hits via the existing logger (wp-plugin-development) **[S]**

## Uninstall Cleanup

- [ ] Add `delete_data_on_uninstall` toggle to Settings schema `general` group (default: false) (wp-plugin-development) **[S]**
- [ ] Expand uninstall.php to delete all plugin options when toggle is enabled (wp-plugin-development) **[M]**
- [ ] Add batch delete of all `_seo_maestro_` post meta using `$wpdb->prepare()` (harden) **[S]**
- [ ] Add cleanup of all `seo_maestro_` transients (wp-plugin-development) **[S]**
- [ ] Add cleanup of Action Scheduler hooks with `seo-maestro` group (wp-plugin-development) **[S]**
- [ ] Verify uninstall preserves data when toggle is off (only removes capabilities) (harden) **[S]**

## Nonce & Permission Audit

- [ ] Audit SettingsController.php: verify permission_callback and capability checks (harden) **[S]**
- [ ] Audit ContentController.php: verify permission_callback and capability checks (harden) **[S]**
- [ ] Audit MigrationController.php: verify permission_callback and capability checks (harden) **[S]**
- [ ] Audit DashboardController.php: verify permission_callback and capability checks (harden) **[S]**
- [ ] Audit LogsController.php: verify permission_callback and capability checks (harden) **[S]**
- [ ] Audit RoleManagerController.php: verify permission_callback and capability checks (harden) **[S]**
- [ ] Fix any endpoints missing proper permission_callback (harden) **[M]**

## Input Validation Audit

- [ ] Audit all REST endpoints for proper input sanitization (sanitize_text_field, absint, esc_url_raw) (harden) **[M]**
- [ ] Audit all database queries for use of `$wpdb->prepare()` (harden) **[M]**
- [ ] Audit all output for proper escaping (esc_html, esc_attr, wp_kses) (harden) **[M]**
- [ ] Fix any XSS or SQL injection vectors found (harden) **[L]**

## Verification

- [ ] Test encryption migration: create a base64-encoded key, load plugin, verify auto-migration to new format (wp-phpstan) **[M]**
- [ ] Test rate limiting: exceed limit, verify error message includes reset time (wp-phpstan) **[S]**
- [ ] Test uninstall with toggle on: verify complete data removal (wp-phpstan) **[M]**
- [ ] Test uninstall with toggle off: verify data preserved (wp-phpstan) **[S]**
- [ ] Test model change: update setting, verify API call uses new model (wp-phpstan) **[S]**
