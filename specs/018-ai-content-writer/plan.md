# 018 - AI Content Writer - Plan

---

## Files to Create

### 1. `src/PHP/REST/ContentWriterController.php`
- **Class:** `SeoMaestro\REST\ContentWriterController`
- `POST /ai/generate-content` endpoint
- Validates all parameters against allowed ranges
- Builds system prompt from tone + content_type + language
- Calls OpenAI via `OpenAIService` (extended with custom params support)
- Returns generated content + token usage
- Rate limited via existing OpenAI rate limiting

### 2. `assets/js/content-writer-modal.js`
- Vanilla JS (wp.element) modal component for Block Editor
- Shared between toolbar button and block toolbar button
- Full parameter form with Ant Design-style controls (using wp.components)
- Content preview area
- Insert/Copy/Regenerate actions
- wp.data integration for inserting blocks

### 3. `assets/js/classic-editor-writer.js`
- jQuery-based modal for Classic Editor
- Same parameter form rendered as WP-style HTML
- TinyMCE insertion for formatted content
- Separate from Block Editor script

### 4. `assets/css/content-writer.css`
- Styles for the modal, parameter form, preview area
- Responsive design for the modal

## Files to Modify

### 5. `src/PHP/Services/OpenAIService.php`
- Add `generate_content($prompt, $params)` method accepting custom model, temperature, max_tokens, top_p, frequency_penalty, presence_penalty
- Build system prompt from tone and content_type params
- Reuse existing `call_chat()` with parameter overrides

### 6. `assets/js/editor-seo-panel.js`
- Add "Write with AI" button in the sidebar panel
- Register block toolbar extension for Paragraph/Heading/List blocks via `wp.hooks.addFilter('editor.BlockEdit')`

### 7. `src/PHP/Admin.php`
- Enqueue content-writer-modal.js on Block Editor screens
- Enqueue classic-editor-writer.js on Classic Editor screens
- Enqueue content-writer.css on both

### 8. `src/PHP/Plugin.php`
- Register `ContentWriterController` in REST routes

---

## Key Design Decisions

1. **Separate scripts for Classic vs Block** - The two editors have fundamentally different insertion APIs (TinyMCE vs wp.data block dispatch). Separate scripts keep each clean.

2. **wp.components for Block Editor modal** - Use WordPress's built-in Modal, TextareaControl, RangeControl, SelectControl for the Block Editor version. This ensures visual consistency with the editor.

3. **System prompt construction** - Tone and content type are prepended to the user prompt as system instructions, not mixed into the user message. This gives the model clear directives.

4. **Block toolbar via wp.hooks** - Use `editor.BlockEdit` filter to wrap Paragraph/Heading/List blocks with a higher-order component that adds the toolbar button. This is the standard Gutenberg extension pattern.
