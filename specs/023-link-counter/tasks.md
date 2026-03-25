# Tasks: Link Counter Module (023)

## Status Legend
- [ ] Not started
- [~] In progress
- [x] Completed

---

## Task 1: Create LinkExtractor Service

**Status:** [x] Completed

**File:** `src/PHP/Services/LinkExtractor.php` (new)

**Description:**
Create a service class that parses HTML content and extracts classified link data.

**Requirements:**

### 1.1 Class Structure
```php
namespace SeoMaestro\Services;

class LinkExtractor {
    public static function extract(string $content): array
    private static function classify_url(string $url, string $site_host): string
    private static function resolve_post_id(string $url): ?int
    private static function strip_unsafe_blocks(string $content): string
}
```

### 1.2 Link Extraction
- Strip `<script>` and `<style>` blocks before parsing
- Use regex to find all `<a>` tags with `href` attributes
- For each link extract: `url`, `text`, `type`, `target_post_id`

### 1.3 Link Classification
- `ignored` — `javascript:`, `mailto:`, `tel:`, empty href, `#anchor`-only
- `internal` — Host matches `wp_parse_url(home_url(), PHP_URL_HOST)` or relative URLs
- `external` — All other URLs with a different host

### 1.4 Post ID Resolution
- For internal links, call `url_to_postid($url)` to resolve target post ID
- Return `null` if URL doesn't map to a post

### 1.5 Return Structure
```php
[
    'links' => [
        ['url' => '...', 'type' => 'internal|external', 'target_post_id' => int|null, 'text' => '...'],
    ],
    'internal_count' => int,
    'external_count' => int,
]
```

**Acceptance:**
- Correctly classifies internal vs external links
- Ignores mailto/tel/javascript/anchor links
- Handles empty content gracefully
- No PHP warnings with malformed HTML

---

## Task 2: Create LinkCounter Class

**Status:** [x] Completed

**File:** `src/PHP/Frontend/LinkCounter.php` (new)

**Description:**
Frontend module class that hooks into `save_post` to count and store link data in post meta.

**Requirements:**

### 2.1 Class Structure
```php
namespace SeoMaestro\Frontend;

class LinkCounter {
    public function register_hooks(): void
    public function maybe_add_hooks(): void
    public function on_save_post(int $post_id, \WP_Post $post): void
    public function on_delete_post(int $post_id): void
}
```

### 2.2 Hook Registration
- Hook into `wp` action (priority 10)
- Check `ModuleRegistry::is_enabled('link-counter')`
- If enabled, register `save_post` (priority 20) and `delete_post` hooks

### 2.3 save_post Handler
- Skip revisions and autosaves
- Skip non-public post types or post types not in optimization settings
- Call `LinkExtractor::extract($post->post_content)`
- Store `_seo_maestro_internal_links` (int) in post meta
- Store `_seo_maestro_external_links` (int) in post meta

### 2.4 delete_post Handler
- Delete `_seo_maestro_internal_links` meta
- Delete `_seo_maestro_external_links` meta

**Acceptance:**
- Counts updated on every post save (publish, update)
- Meta cleaned up on post deletion
- No processing when module is disabled

---

## Task 3: Register LinkCounter in Plugin

**Status:** [x] Completed

**File:** `src/PHP/Plugin.php`

**Description:**
Add LinkCounter instantiation to the main plugin orchestrator.

**Requirements:**
- Add `use SeoMaestro\Frontend\LinkCounter;` import
- In `register_hooks()`, create LinkCounter instance and call `register_hooks()`
- Place after ImageSeo registration

**Code to add:**
```php
use SeoMaestro\Frontend\LinkCounter;
// ...
$link_counter = new LinkCounter();
$link_counter->register_hooks();
```

**Acceptance:**
- LinkCounter hooks registered on plugin boot
- No PHP errors

---

## Task 4: Add Link Data to REST API

**Status:** [x] Completed

**File:** `src/PHP/REST/ContentController.php`

**Description:**
Include link counts in post responses and add a detailed links endpoint.

**Requirements:**

### 4.1 Modify `format_post()`
- Add `link_data` key to the formatted post response:
  ```php
  'link_data' => [
      'internal' => (int) get_post_meta($post->ID, '_seo_maestro_internal_links', true),
      'external' => (int) get_post_meta($post->ID, '_seo_maestro_external_links', true),
  ],
  ```

### 4.2 New Endpoint: `GET /posts/{id}/links`
- Register new route in `register_routes()`
- Permission: `check_permission` (same as other post routes)
- Response:
  ```json
  {
      "internal": { "count": 5, "urls": [...] },
      "external": { "count": 3, "urls": [...] },
      "total": 8
  }
  ```
- Call `LinkExtractor::extract()` on post content for detailed data

**Acceptance:**
- Post list response includes link counts
- Detailed endpoint returns full link breakdown
- Returns zero counts when module disabled

---

## Task 5: Update ModuleRegistry Definition (Optional)

**Status:** [x] Completed

**File:** `src/PHP/Services/ModuleRegistry.php`

**Description:**
Confirm the `link-counter` module definition is complete. No settings required for this module.

**Requirements:**
- Verify `has_settings` remains `false` (no user-configurable settings)
- No `settings_url` needed

**Acceptance:**
- Module card displays correctly in admin

---

## Task 6: Manual Testing

**Status:** [ ] Not started

**Description:**
Verify all acceptance criteria from requirements.md.

**Test Cases:**

1. **Module Disabled**
   - [ ] Save post with links
   - [ ] Verify no meta values stored
   - [ ] REST API returns 0 counts

2. **Link Counting**
   - [ ] Post with internal links → correct internal count
   - [ ] Post with external links → correct external count
   - [ ] Mixed content → both counts correct

3. **Link Classification**
   - [ ] `mailto:` links → ignored
   - [ ] `tel:` links → ignored
   - [ ] `javascript:` links → ignored
   - [ ] `#anchor` links → ignored
   - [ ] Relative URLs → internal

4. **Post ID Resolution**
   - [ ] Internal link to existing post → target_post_id set
   - [ ] Internal link to non-post page → target_post_id null

5. **REST API**
   - [ ] `/posts` response includes link_data
   - [ ] `/posts/{id}/links` returns detailed breakdown

6. **Cleanup**
   - [ ] Delete post → meta removed

---

## Dependencies

None — this module is standalone.

## Files Modified

| File | Action |
|------|--------|
| `src/PHP/Services/LinkExtractor.php` | Create |
| `src/PHP/Frontend/LinkCounter.php` | Create |
| `src/PHP/Plugin.php` | Modify |
| `src/PHP/REST/ContentController.php` | Modify |
| `src/PHP/Services/ModuleRegistry.php` | Verify |
