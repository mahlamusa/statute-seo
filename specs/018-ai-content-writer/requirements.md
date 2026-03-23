# 018 - AI Content Writer

**Priority:** P1
**Depends on:** 010 (security hardening - uses OpenAI service with rate limiting)
**Blocks:** none

---

## Problem Statement

Users need an AI writing assistant integrated directly into both the Classic Editor and Block Editor. This goes beyond SEO optimization - it generates new content based on user prompts with full control over OpenAI parameters (tone, temperature, max tokens, etc.).

---

## Requirements

### R1: Content Writer Button in Block Editor
- Add a "Write with AI" button in the Block Editor toolbar (top bar) or as a prominent button in the SEO Maestro sidebar
- Icon: pen/write icon + "Write with AI" label
- Only visible on post types in `optimization.post_types` setting

### R2: Content Writer Button in Classic Editor
- Add a "Write with AI" button in the Classic Editor toolbar (TinyMCE) or above the editor
- Same functionality as Block Editor version

### R3: Content Writer Button on Text Blocks (Block Editor)
- Add a "Write with AI" button on the block toolbar for Paragraph, Heading, and List blocks
- When clicked on a specific block, the generated content replaces or appends to that block's content

### R4: Content Writer Modal
When any "Write with AI" button is clicked, show a modal with:

**Prompt Section:**
- Large textarea for user prompt (e.g., "Write an introduction paragraph about WordPress SEO best practices")
- Pre-fill with context: current post title, existing content summary (if any)

**OpenAI Parameters (all configurable):**
- **Model** - Dropdown: gpt-4o (default from settings), gpt-4o-mini, gpt-4-turbo, gpt-3.5-turbo
- **Temperature** - Slider 0.0 to 2.0 (default 0.7) with labels: "Precise" (0) to "Creative" (2)
- **Max Tokens** - Number input (default 2000, range 100-4000)
- **Top P** - Slider 0.0 to 1.0 (default 1.0)
- **Frequency Penalty** - Slider 0.0 to 2.0 (default 0)
- **Presence Penalty** - Slider 0.0 to 2.0 (default 0)
- **Tone** - Dropdown: Professional, Casual, Friendly, Formal, Persuasive, Informative, Humorous, Academic
- **Content Type** - Dropdown: Blog Post, Product Description, Landing Page, Email, Social Post, Technical Documentation, How-To Guide, Listicle, Review
- **Language** - Dropdown defaulting to site locale, with common languages

**Actions:**
- "Generate" button - sends prompt + parameters to API
- "Insert" button - inserts generated content at cursor position or replaces selection
- "Regenerate" button - re-runs with same prompt
- "Copy" button - copies to clipboard
- Generated content preview area with markdown rendering

### R5: REST Endpoint for Content Generation
- `POST /ai/generate-content` endpoint
- Accepts: `prompt`, `model`, `temperature`, `max_tokens`, `top_p`, `frequency_penalty`, `presence_penalty`, `tone`, `content_type`, `language`, `context` (post title + existing content)
- Builds system prompt incorporating tone and content type
- Returns `{ content, tokens_used, model }`
- Respects rate limiting from 010-security-hardening
- Permission: `edit_posts` capability

### R6: Content Insertion
- **Block Editor**: Insert as new paragraph blocks, or replace selected block content
- **Classic Editor**: Insert at cursor position in TinyMCE, or replace selection
- **Text Block**: Replace block content with generated text
- Support for inserting as HTML (formatted) or plain text

---

## Acceptance Criteria

- [ ] "Write with AI" button visible in Block Editor toolbar/sidebar
- [ ] "Write with AI" button visible in Classic Editor toolbar
- [ ] "Write with AI" button on Paragraph/Heading/List block toolbars
- [ ] Modal shows all OpenAI parameters with appropriate controls (sliders, dropdowns)
- [ ] Tone selector affects the system prompt sent to OpenAI
- [ ] Content Type selector affects the system prompt
- [ ] Temperature slider shows real-time label (Precise -> Creative)
- [ ] Generated content appears in preview area with markdown rendering
- [ ] "Insert" button places content at the correct position in editor
- [ ] Rate limiting applies (from 010 security hardening)
- [ ] Works on all configured post types
- [ ] Modal is accessible (keyboard navigation, focus management, ARIA labels)

---

## Out of Scope
- Image generation
- Content rewriting/paraphrasing of existing content (future feature)
- Multi-language translation (future feature)
- Content templates/presets (future feature)
