# 017 - Editor Optimize Buttons - Plan

---

## Files to Create

### 1. `assets/js/classic-editor-optimize.js`
- jQuery-based script for Classic Editor
- Injects icon buttons after `#title`, `#excerpt`, and in the editor toolbar area
- AJAX calls to REST API with nonce authentication
- Updates field values on success, shows spinner during loading
- Only loads on enabled post types

### 2. `src/PHP/REST/OptimizeFieldController.php`
- **Class:** `SeoMaestro\REST\OptimizeFieldController`
- `POST /posts/{id}/optimize-field` endpoint
- Accepts `field` param: title, excerpt, meta_description, content
- Builds a focused OpenAI prompt for just that field
- Returns `{ field, original, optimized }`
- Permission: `manage_options` or `edit_post` capability

## Files to Modify

### 3. `assets/js/editor-seo-panel.js`
- Add `OptimizeButton` component (icon button with spinner)
- Place next to SEO Title TextControl in General tab
- Add "Optimize" labeled button for excerpt section
- Add "Optimize Content" button in the SEO Score panel
- Each button calls `/posts/{id}/optimize-field` or `/posts/{id}/optimize`
- Updates meta via `setMeta()` on success

### 4. `src/PHP/Admin/PostMetaBox.php`
- No changes needed - Classic Editor buttons are injected via JS, not PHP

### 5. `src/PHP/Admin.php`
- Enqueue `classic-editor-optimize.js` on post edit screens when Classic Editor is active (no block editor)
- Localize script with nonce and REST URL

### 6. `src/PHP/Plugin.php`
- Register `OptimizeFieldController` in REST routes

---

## Key Design Decisions

1. **Field-specific endpoint** - Rather than running the full optimization pipeline for a single field, create a lightweight endpoint that sends a focused prompt to OpenAI. Faster response, lower token usage.

2. **Classic Editor detection** - Check for absence of block editor (`! use_block_editor_for_post_type()`) before enqueuing Classic Editor script.

3. **Icon-only for title** - Title field is compact, so use just an icon. Excerpt and content have more space, use icon + label.
