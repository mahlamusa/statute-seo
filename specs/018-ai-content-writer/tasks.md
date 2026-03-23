# 018 - AI Content Writer - Tasks

**Depends on:** 010-security-hardening (OpenAI rate limiting)
**Blocks:** none

---

## REST Endpoint

- [ ] Create `src/PHP/REST/ContentWriterController.php` with `POST /ai/generate-content` (`wp-rest-api`) **[M]**
- [ ] Validate all params: model (allowlist), temperature (0-2 float), max_tokens (100-4000 int), top_p (0-1 float), frequency_penalty (0-2 float), presence_penalty (0-2 float), tone (allowlist), content_type (allowlist), language (string) (`harden`) **[M]**
- [ ] Build system prompt: "[tone] [content_type] writer. Write in [language]. [user prompt]" (`wp-plugin-development`) **[M]**
- [ ] Register controller in `Plugin.php` REST routes (`wp-plugin-development`) **[S]**

## OpenAI Service Extension

- [ ] Add `generate_content($prompt, $params)` method to `OpenAIService.php` accepting custom model, temperature, max_tokens, top_p, frequency_penalty, presence_penalty (`wp-plugin-development`) **[M]**
- [ ] Extend `call_chat()` to accept optional parameter overrides instead of hardcoded values (`wp-plugin-development`) **[M]**
- [ ] Return `{ content, tokens_used, model }` from generate_content (`wp-plugin-development`) **[S]**

## Block Editor - Modal & Buttons

- [ ] Create `assets/js/content-writer-modal.js` with `ContentWriterModal` component using wp.components.Modal (`wp-block-development`) **[L]**
- [ ] Add prompt textarea with pre-filled context (post title, content summary) (`wp-block-development`) **[M]**
- [ ] Add Model dropdown (from Settings api.openai_model options) (`wp-block-development`) **[S]**
- [ ] Add Temperature slider (RangeControl 0-2, step 0.1) with "Precise"/"Creative" labels (`wp-block-development`) **[S]**
- [ ] Add Max Tokens number input (100-4000) (`wp-block-development`) **[S]**
- [ ] Add Top P slider (0-1, step 0.1) (`wp-block-development`) **[S]**
- [ ] Add Frequency Penalty slider (0-2, step 0.1) (`wp-block-development`) **[S]**
- [ ] Add Presence Penalty slider (0-2, step 0.1) (`wp-block-development`) **[S]**
- [ ] Add Tone dropdown: Professional, Casual, Friendly, Formal, Persuasive, Informative, Humorous, Academic (`wp-block-development`) **[S]**
- [ ] Add Content Type dropdown: Blog Post, Product Description, Landing Page, etc. (`wp-block-development`) **[S]**
- [ ] Add Language dropdown defaulting to site locale (`wp-block-development`) **[S]**
- [ ] Add Generate button with loading state (`wp-block-development`) **[S]**
- [ ] Add content preview area with basic markdown rendering (`wp-block-development`) **[M]**
- [ ] Add Insert, Regenerate, Copy buttons (`wp-block-development`) **[S]**
- [ ] Insert content as new paragraph blocks via `wp.data.dispatch('core/block-editor').insertBlocks()` (`wp-block-development`) **[M]**
- [ ] Register "Write with AI" button in SEO Maestro sidebar panel (`wp-block-development`) **[S]**
- [ ] Register block toolbar button on Paragraph, Heading, List blocks via `editor.BlockEdit` filter (`wp-block-development`) **[L]**

## Classic Editor

- [ ] Create `assets/js/classic-editor-writer.js` with jQuery-based modal (`wp-plugin-development`) **[L]**
- [ ] Render parameter form as HTML (matching the Block Editor modal controls) (`wp-plugin-development`) **[M]**
- [ ] Add "Write with AI" button to TinyMCE toolbar or above editor (`wp-plugin-development`) **[M]**
- [ ] Insert generated content at TinyMCE cursor position via `tinyMCE.activeEditor.execCommand('mceInsertContent', false, content)` (`wp-plugin-development`) **[M]**
- [ ] Wire AJAX calls to REST API with nonce (`wp-plugin-development`) **[M]**

## Styling & Admin

- [ ] Create `assets/css/content-writer.css` with modal styles, parameter form layout, preview area, responsive breakpoints (`frontend-design`) **[M]**
- [ ] Enqueue Block Editor script/CSS in `Admin.php` on post edit screens (`wp-plugin-development`) **[S]**
- [ ] Enqueue Classic Editor script/CSS in `Admin.php` only when Classic Editor active (`wp-plugin-development`) **[S]**

## Accessibility

- [ ] Modal has proper focus trap, Escape to close, ARIA labels on all controls (`harden`) **[M]**
- [ ] Sliders have ARIA valuemin/valuemax/valuenow (`harden`) **[S]**
- [ ] Generate button has aria-busy during loading (`harden`) **[S]**

## Verification

- [ ] Test Block Editor: open modal from sidebar, generate content, insert as blocks (`wp-block-development`) **[M]**
- [ ] Test Block Editor: open modal from Paragraph block toolbar, generate, replace block content (`wp-block-development`) **[M]**
- [ ] Test Classic Editor: open modal, generate content, insert at cursor (`wp-plugin-development`) **[M]**
- [ ] Test all parameter sliders affect the API call (`wp-plugin-development`) **[S]**
- [ ] Test rate limiting applies to content generation (`harden`) **[S]**
- [ ] Test modal accessibility with keyboard-only navigation (`harden`) **[M]**
