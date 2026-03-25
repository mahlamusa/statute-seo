# Tasks: Image SEO Module (022)

## Status Legend
- [ ] Not started
- [~] In progress
- [x] Completed

---

## Task 1: Add Settings Schema

**Status:** [x] Completed

**File:** `src/PHP/Settings.php`

**Description:**
Add the `image_seo` settings group to the schema returned by `get_schema()`.

**Requirements:**
- Add new `image_seo` group with label "Image SEO"
- Include 4 fields:
  - `add_alt` (boolean, default: true) - "Add missing alt text"
  - `alt_format` (string, default: '%title%') - "Alt text format"
  - `add_title` (boolean, default: false) - "Add missing title attributes"
  - `title_format` (string, default: '%title%') - "Title format"
- Add description explaining variable support (%title%, %filename%, %category%, %sitename%)

**Acceptance:**
- [x] Settings appear in REST API response
- [x] Defaults are returned when no values saved

---

## Task 2: Create ImageSeo Class

**Status:** [x] Completed

**File:** `src/PHP/Frontend/ImageSeo.php`

**Description:**
Create the main module class with content filtering logic.

**Requirements:**

### 2.1 Class Structure
```php
namespace SeoMaestro\Frontend;

class ImageSeo {
    public function register_hooks(): void
    private function add_filters(): void
    public function filter_content(string $content): string
    public function filter_thumbnail(string $html, int $post_id): string
    public function filter_woocommerce_image(string $html): string
    private function add_missing_attributes(string $html, int $post_id): string
    private function replace_variables(string $format, array $post_data, string $filename): string
    private function extract_filename(string $img_tag): string
    private function get_first_category(int $post_id): string
}
```

### 2.2 Hook Registration
- [x] Hook into `wp` action with priority 10
- [x] Check `ModuleRegistry::is_enabled('image-seo')`
- [x] If enabled, call `add_filters()`

### 2.3 Content Filters
Register at priority 11:
- [x] `the_content` → `filter_content()`
- [x] `post_thumbnail_html` → `filter_thumbnail()`
- [x] `woocommerce_single_product_image_thumbnail_html` → `filter_woocommerce_image()` (if WC active)

### 2.4 Attribute Processing Logic
- [x] Strip `<script>` and `<style>` tags before parsing
- [x] Use regex to find images
- [x] For each image:
  - Extract src URL and filename
  - Check lazy-load attributes: `data-src`, `data-layzr`, `data-ct-lazy`, `nitro-lazy-srcset`
  - If `add_alt=true` and no alt exists, generate from `alt_format`
  - If `add_title=true` and no title exists, generate from `title_format`
- [x] Return modified HTML

### 2.5 Variable Replacement
Support these variables in format strings:
- [x] `%title%` → Post title (sanitized)
- [x] `%filename%` → Image filename without extension
- [x] `%category%` → First category name (or empty string)
- [x] `%sitename%` → `get_bloginfo('name')`

**Acceptance:**
- [x] No PHP warnings with malformed HTML
- [x] Existing attributes never overwritten
- [x] Lazy-loaded images handled correctly

---

## Task 3: Register ImageSeo in Plugin

**Status:** [x] Completed

**File:** `src/PHP/Plugin.php`

**Description:**
Add ImageSeo instantiation to the main plugin orchestrator.

**Requirements:**
- [x] Add `use SeoMaestro\Frontend\ImageSeo;` import
- [x] In `register_hooks()`, create ImageSeo instance and call `register_hooks()`
- [x] Place after other Frontend class registrations

**Acceptance:**
- [x] ImageSeo hooks registered on plugin boot
- [x] No PHP errors

---

## Task 4: Update ModuleRegistry Definition

**Status:** [x] Completed

**File:** `src/PHP/Services/ModuleRegistry.php`

**Description:**
Update the image-seo module definition to indicate it has settings.

**Requirements:**
- [x] Set `has_settings` to `true`
- [x] Set `settings_url` to `'admin.php?page=seo-maestro-settings#image-seo'`

**Acceptance:**
- [x] Module card shows settings link when enabled

---

## Task 5: Manual Testing

**Status:** [x] Completed

**Description:**
Verify all acceptance criteria from requirements.md.

**Test Cases:**

1. **Module Disabled**
   - [x] Create post with image without alt
   - [x] Enable module, verify alt added
   - [x] Disable module, verify no changes to output

2. **Alt Text Generation**
   - [x] Image without alt → alt added
   - [x] Image with existing alt → preserved
   - [x] Custom format with variables → correctly replaced

3. **Title Attribute**
   - [x] `add_title=false` → no title added
   - [x] `add_title=true` → missing title added
   - [x] Existing title → preserved

4. **WooCommerce**
   - [x] Product gallery images get alt/title
   - [x] Single product image processed

5. **Lazy Load**
   - [x] `data-src` image → filename extracted correctly
   - [x] `nitro-lazy-srcset` image → handled

6. **Edge Cases**
   - [x] Empty content → returns empty
   - [x] Malformed HTML → no errors
   - [x] Script/style content → ignored

---

## Dependencies

None - this module is standalone.

## Files Modified

| File | Action | Status |
|------|--------|--------|
| `src/PHP/Settings.php` | Modify | [x] |
| `src/PHP/Frontend/ImageSeo.php` | Create | [x] |
| `src/PHP/Plugin.php` | Modify | [x] |
| `src/PHP/Services/ModuleRegistry.php` | Modify | [x] |
