# 010 - Security Hardening: Technical Plan

## Current State

### OpenAIService (`src/PHP/Services/OpenAIService.php`)
- `encrypt()` uses `base64_encode()` - not encryption at all
- `decrypt()` uses `base64_decode()` - trivially reversible
- Model is hardcoded to `'gpt-4-turbo-preview'` (deprecated)
- No rate limiting on API calls

### uninstall.php
- Only removes capabilities via `CapabilityManager::remove_capabilities()`
- Does not clean up options, post meta, transients, or scheduled hooks

### Settings (`src/PHP/Settings.php`)
- `api` group only has `openai_api_key` field
- No model selector, no rate limit config, no cleanup toggle

### REST controllers (`src/PHP/REST/`)
- Need audit for permission_callback, input validation, output escaping

## Files to Create

### `src/PHP/Utils/Encryption.php`
- New utility class for encryption/decryption
- `encrypt(string $plaintext): string` - encrypts using sodium or openssl
- `decrypt(string $ciphertext): string|false` - decrypts
- `derive_key(): string` - derives key from WordPress salts
- `is_base64_legacy(string $value): bool` - detects old base64 format for migration
- `migrate_legacy_key(string $base64_value): string` - re-encrypts with proper encryption

Implementation:
```php
class Encryption {
    public static function encrypt(string $data): string {
        $key = self::derive_key();
        if (function_exists('sodium_crypto_secretbox')) {
            $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $cipher = sodium_crypto_secretbox($data, $nonce, $key);
            return base64_encode($nonce . $cipher);
        }
        // openssl fallback
        $iv = openssl_random_pseudo_bytes(16);
        $cipher = openssl_encrypt($data, 'aes-256-cbc', $key, 0, $iv);
        return base64_encode($iv . '::' . $cipher);
    }

    private static function derive_key(): string {
        $salt = wp_salt('auth') . wp_salt('secure_auth');
        return hash('sha256', $salt, true);
    }
}
```

## Files to Modify

### `src/PHP/Services/OpenAIService.php`
- Replace `encrypt()`/`decrypt()` methods with calls to `Encryption::encrypt()`/`Encryption::decrypt()`
- Add migration check in `get_secure_api_key()`: if stored value is legacy base64, re-encrypt and save
- Replace hardcoded model with `Settings::get('api', 'openai_model', 'gpt-4o')`
- Add rate limiting in `call_chat()`:
  ```php
  $user_id = get_current_user_id();
  $transient_key = 'seo_maestro_rate_' . $user_id;
  $count = (int) get_transient($transient_key);
  $limit = (int) Settings::get('api', 'rate_limit', 10);
  if ($count >= $limit) {
      throw new \Exception('Rate limit exceeded...');
  }
  set_transient($transient_key, $count + 1, HOUR_IN_SECONDS);
  ```

### `src/PHP/Settings.php`
- Add to `api` group:
  - `openai_model` - select field with model options, default `gpt-4o`
  - `rate_limit` - number field, default 10, label "API calls per user per hour"
- Add to `general` group:
  - `delete_data_on_uninstall` - boolean/toggle, default false

### `uninstall.php`
- Check `delete_data_on_uninstall` setting before cleanup
- Add cleanup for:
  - `delete_option('seo_maestro_settings')`
  - `delete_option('seo_maestro_openai_key_encrypted')`
  - `delete_option('seo_maestro_logs')`
  - `delete_option('seo_maestro_db_version')`
  - Batch delete post meta: `DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE '_seo_maestro_%'`
  - Delete transients: `DELETE FROM {$wpdb->options} WHERE option_name LIKE '%seo_maestro_%'`
  - Unschedule Action Scheduler hooks: `as_unschedule_all_actions('', [], 'seo-maestro')`

### REST Controllers (audit pass)
- Review each controller in `src/PHP/REST/`:
  - `SettingsController.php`
  - `ContentController.php`
  - `MigrationController.php`
  - `DashboardController.php`
  - `LogsController.php`
  - `RoleManagerController.php`
- For each: verify `permission_callback`, input sanitization, output escaping
- Fix any issues found

## Migration Strategy

On plugin update (or first load after update):
1. `OpenAIService::get_secure_api_key()` checks if stored encrypted value is legacy base64
2. If legacy: decrypt with base64_decode, re-encrypt with `Encryption::encrypt()`, save back
3. This is transparent to the user - no action required

## Testing Strategy

- Unit test `Encryption::encrypt()` / `Encryption::decrypt()` roundtrip
- Unit test `Encryption::is_base64_legacy()` with known base64 and new format values
- Test rate limiting: call `call_chat()` N+1 times, verify exception on N+1
- Test uninstall with toggle on: verify all data removed
- Test uninstall with toggle off: verify only capabilities removed
- Test model change: update setting, verify next API call uses new model
- Manual security audit: attempt each REST endpoint without authentication
