# 017 - Editor Optimize Buttons

**Priority:** P1
**Depends on:** 007 (editor panel enhancements), 016 (bulk actions)
**Blocks:** none

---

## Problem Statement

Users need quick access to SEO optimization directly from the post editor (both Classic and Block Editor) without navigating to a separate page. Each editable field (title, excerpt, content) should have a context-appropriate "Optimize" button.

---

## Requirements

### R1: Block Editor - Title Optimize Button
- Add an icon-only button next to the SEO Title field in the SEO Maestro sidebar panel
- Icon: magic wand or sparkle (dashicons-admin-generic or custom SVG)
- On click: call `POST /posts/{id}/optimize` and update the SEO title field with the AI-generated result
- Show a spinner while optimizing
- After completion, update the field value via `setMeta()`

### R2: Block Editor - Excerpt Optimize Button
- Add a labeled button "Optimize" (with icon) below the excerpt field in the SEO Maestro sidebar
- On click: call the OpenAI API to generate an optimized excerpt based on post content
- Update the excerpt via WordPress core data store (`editPost({ excerpt: newValue })`)

### R3: Block Editor - Post Content Optimize Button
- Add a labeled button "Optimize Content" in the editor toolbar or SEO Maestro sidebar
- On click: call `POST /posts/{id}/optimize` which runs the full optimization pipeline
- Update all SEO meta fields (title, description, keywords, h1) from the response
- Show before/after for each field

### R4: Classic Editor - Title Optimize Button
- Add an icon button next to the post title field in the Classic Editor
- Use jQuery to inject the button after `#title`
- On click: AJAX call to optimize endpoint, update the SEO title meta box field

### R5: Classic Editor - Excerpt Optimize Button
- Add a labeled button "Optimize" with icon after the excerpt textarea
- On click: AJAX call, update `#excerpt` textarea value

### R6: Classic Editor - Content Optimize Button
- Add a labeled button "Optimize Content" in the Classic Editor toolbar (TinyMCE button) or below the editor
- On click: AJAX call to full optimize endpoint, update all SEO meta box fields

### R7: REST Endpoint for Field-Specific Optimization
- Add `POST /posts/{id}/optimize-field` endpoint accepting `{ field: 'title' | 'excerpt' | 'meta_description' | 'content' }`
- Returns optimized value for just that field (lighter than full optimize)
- Uses OpenAI with a focused prompt for the specific field

---

## Acceptance Criteria

- [ ] Block Editor: icon button next to SEO Title triggers AI optimization of just the title
- [ ] Block Editor: "Optimize" button on excerpt generates AI-optimized excerpt
- [ ] Block Editor: "Optimize Content" runs full optimization and updates all meta fields
- [ ] Classic Editor: icon button next to title works via AJAX
- [ ] Classic Editor: excerpt optimize button works via AJAX
- [ ] Classic Editor: content optimize runs full pipeline via AJAX
- [ ] All buttons show loading state during API call
- [ ] All buttons are only visible on post types in the optimization.post_types setting
