# 024 - ACF Integration Module: Tasks

## Status: Not Started

---

## Research Notes

- **Rank Math** takes a JavaScript-only approach — hooks into the live editor's `rank_math_content` JS filter, reads fields via `acf.get_fields()` from the DOM. Not applicable to our server-side pipeline.
- **ACF PHP API:** `get_field_objects($post_id, true)` returns top-level fields with values. Repeater/flexible_content values are nested arrays — no need for the loop API (`have_rows`/`the_row`).
- **Text field types:** `text`, `textarea`, `wysiwyg`, `email`, `url`, `number`, `range`, `link` (use label).
- **Container types to recurse:** `repeater`, `flexible_content`, `group`.
- **Types to skip:** all others (image, file, select, checkbox, radio, date pickers, relationship, user, etc.).

---

## Tasks

- [ ] **Task 1:** Add `apply_filters('seo_maestro_post_content', $post->post_content, $post_id)` in `OpenAIService::optimize_content()` before building the prompt, so the content string is filterable.

- [ ] **Task 2:** Create `src/PHP/Services/AcfExtractor.php` with:
  - `get_text(int $post_id): string` — calls `get_field_objects($post_id, true)`, iterates fields
  - `extract_from_field(array $field, mixed $value): string` — handles all types:
    - Text types: `wp_strip_all_tags($value)`
    - `link`: use `$value['title']`
    - `repeater`/`group`/`flexible_content`: iterate rows and sub_fields recursively
    - All others: return `''`
  - Respect `Settings::get('acf', 'analyze_fields', ['all'])` for field filtering

- [ ] **Task 3:** Create `src/PHP/Frontend/AcfIntegration.php`. In `register_hooks()`, only add the `seo_maestro_post_content` filter when:
  - `ModuleRegistry::is_enabled('acf')` is true
  - `function_exists('get_field_objects')` is true

- [ ] **Task 4:** Add `'acf' => ['analyze_fields' => ['all']]` defaults to `src/PHP/Settings.php`.

- [ ] **Task 5:** Update `ModuleRegistry.php` acf entry: `has_settings => true`, `settings_url => 'admin.php?page=seo-maestro-settings#acf'`.

- [ ] **Task 6:** Register `(new AcfIntegration())->register_hooks()` in `src/PHP/Plugin.php`.

- [ ] **Task 7:** Verify manually using the MU plugin test described in `plan.md` — confirm ACF text appended when module enabled, absent when disabled, no errors when ACF not active.
