# 017 - Editor Optimize Buttons - Tasks

**Depends on:** 007-editor-panel-enhancements, 016-bulk-actions-optimize
**Blocks:** none

---

## REST Endpoint

- [ ] Create `src/PHP/REST/OptimizeFieldController.php` with `POST /posts/{id}/optimize-field` endpoint (`wp-rest-api`) **[M]**
- [ ] Accept `field` param (title, excerpt, meta_description) with validation against allowlist (`harden`) **[S]**
- [ ] Build focused OpenAI prompt per field type (e.g., "Generate an optimized SEO title for this post" with post content context) (`wp-plugin-development`) **[M]**
- [ ] Return `{ field, original, optimized }` response (`wp-rest-api`) **[S]**
- [ ] Register controller in `Plugin.php` REST routes (`wp-plugin-development`) **[S]**

## Block Editor Buttons

- [ ] Add `OptimizeButton` component in `editor-seo-panel.js` using wp.element (icon button with Spinner) (`wp-block-development`) **[M]**
- [ ] Place icon-only optimize button next to SEO Title field in General tab (`wp-block-development`) **[S]**
- [ ] Add labeled "Optimize" button for meta description field (`wp-block-development`) **[S]**
- [ ] Add "Optimize Content" button in SEO Score section that runs full `/posts/{id}/optimize` (`wp-block-development`) **[M]**
- [ ] Wire buttons to call `/posts/{id}/optimize-field` via `apiFetch`, update meta via `setMeta()` on success (`wp-block-development`) **[M]**
- [ ] Show loading spinner during API call, disable button (`wp-block-development`) **[S]**
- [ ] Add CSS styles for optimize buttons (inline with fields, proper spacing) (`polish`) **[S]**

## Classic Editor Buttons

- [ ] Create `assets/js/classic-editor-optimize.js` with jQuery-based button injection (`wp-plugin-development`) **[L]**
- [ ] Inject icon button after `#title` input (`wp-plugin-development`) **[S]**
- [ ] Inject labeled "Optimize" button after `#excerpt` textarea (`wp-plugin-development`) **[S]**
- [ ] Inject "Optimize Content" button below the editor area (`wp-plugin-development`) **[S]**
- [ ] Wire buttons to REST API via `$.ajax` with nonce from `seoMaestroEditor` localized data (`wp-plugin-development`) **[M]**
- [ ] Update field values on success (title input, excerpt textarea, meta box fields) (`wp-plugin-development`) **[M]**

## Admin Integration

- [ ] Enqueue `classic-editor-optimize.js` in `Admin.php` only on Classic Editor screens (check `use_block_editor_for_post_type()`) (`wp-plugin-development`) **[S]**
- [ ] Localize script with nonce, REST URL, and post ID (`wp-plugin-development`) **[S]**

## Verification

- [ ] Test Block Editor: click title optimize button, verify title field updates (`wp-block-development`) **[M]**
- [ ] Test Block Editor: click full optimize, verify all meta fields update (`wp-block-development`) **[M]**
- [ ] Test Classic Editor: click title button, verify field updates via AJAX (`wp-plugin-development`) **[M]**
- [ ] Test that buttons only appear on configured post types (`wp-plugin-development`) **[S]**
