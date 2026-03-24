# 020 - Instant Indexing - Plan

---

## Architecture

### New Files

1. **`assets/js/pages/InstantIndexing.vue`** - Vue 3 + Ant Design page with 3 tabs:
   - Submit URLs tab: textarea + submit button + results display
   - Settings tab: post type multiselect, API key display/regenerate, key check
   - History tab: filterable table with pagination, response code help popover, clear button

2. **`assets/js/entries/instant-indexing.js`** - Vite entry point mounting InstantIndexing to `#seo-maestro-instant-indexing`

3. **`src/PHP/Services/IndexNowService.php`** - Core service:
   - `submit_urls(array $urls, string $source = 'manual')` - POST to IndexNow API
   - `get_api_key()` - Get or auto-generate UUID key
   - `regenerate_key()` - Generate new key, update option
   - `check_key_file()` - wp_remote_get on key URL to verify accessibility
   - `log_submission($url, $response_code, $source)` - Store in option array
   - `get_history($filter, $page, $per_page)` - Read history with filtering
   - `clear_history()` - Delete all history

4. **`src/PHP/REST/InstantIndexingController.php`** - REST endpoints:
   - POST `/instant-indexing/submit`
   - GET `/instant-indexing/history`
   - POST `/instant-indexing/clear-history`
   - POST `/instant-indexing/regenerate-key`
   - GET `/instant-indexing/check-key`

5. **`src/PHP/Frontend/IndexNowKeyFile.php`** - Serves `/{api-key}.txt` via rewrite rule

### Modified Files

6. **`src/PHP/Admin.php`**:
   - Add `seo-maestro-instant-indexing` to `$page_apps`
   - Add submenu page in `register_menu()`

7. **`src/PHP/Plugin.php`**:
   - Register `InstantIndexingController` in REST routes
   - Register `IndexNowKeyFile` hooks outside `is_admin()`
   - Hook `transition_post_status` for auto-submit

8. **`src/PHP/Settings.php`**:
   - `instant_indexing` group already exists with `api_key` field
   - Add `auto_submit_post_types` multiselect field
   - Add `enabled` boolean field

9. **`vite.config.js`** - Add `instant-indexing` entry point

10. **`seo-maestro.php`** - Generate API key on activation if not set, flush rewrite rules

---

## Data Storage

- **Settings:** `seo_maestro_settings.instant_indexing.api_key`, `.auto_submit_post_types`, `.enabled`
- **History:** `seo_maestro_indexnow_history` option (array of entries, max 1000, trimmed on write)
- Each history entry: `{ url, response_code, source ('manual'|'auto'), timestamp }`

---

## IndexNow API Details

**Endpoint:** `https://api.indexnow.org/indexnow`
**Method:** POST
**Headers:** `Content-Type: application/json; charset=utf-8`
**Body:**
```json
{
  "host": "example.com",
  "key": "uuid-key-here",
  "keyLocation": "https://example.com/uuid-key-here.txt",
  "urlList": ["https://example.com/url1", "https://example.com/url2"]
}
```
**Response codes:** 200, 202, 400, 403, 422, 429

For single URL submission, use GET: `https://api.indexnow.org/indexnow?url={url}&key={key}`

---

## Key Design Decisions

1. **UUID key auto-generated** - No user input needed. Generated on activation, stored in settings.
2. **Key file via rewrite** - Served dynamically via `template_redirect`, not as a physical file. Avoids filesystem write permissions issues.
3. **History in options** - Capped at 1000 entries to prevent option bloat. Oldest trimmed on insert.
4. **Rate limiting** - Auto-submissions debounced: batch URLs modified within 30 seconds into a single API call using a transient queue + wp_schedule_single_event.
5. **Vue tabbed layout** - Matches the screenshot reference: left sidebar tabs (Submit URLs, Settings, History) with content area.
