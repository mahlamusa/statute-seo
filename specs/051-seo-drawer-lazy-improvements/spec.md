# 051 — Lazy SEO Drawer & Field-Level Content AI Improvements

> **Priority:** P1
> **Effort:** Medium | **Est.:** 2–3 days
> **Tier:** Free / Pro (Content AI Integration)
> **Status:** Not started

---

## 1. Problem

The Statute SEO Drawer currently relies on pre-populated metadata or empty forms that do not communicate to users what SEO fallbacks will be used. Additionally, there is no field-level, real-time AI assistance for writing SEO meta (Title, Description, Focus Keywords) from current editor content, resulting in high cognitive overhead for users optimizing their posts.

## 2. Goals

- Provide clear UX indications of default template configurations inside SEO Drawer input fields.
- Ensure visual preview components (SERP Google card and Social Preview cards) render real-time fallback results.
- Implement a premium, zero-bloat "Generate with AI" field-level interaction in the SEO Drawer.
- Optimize LLM credit usage using in-memory Magic Deck candidate cycling.
- Provide a clear escape hatch to force credit-metered regeneration when all candidates are exhausted.

## 3. Non-Goals

- Replacing the separate dedicated "Content AI" drawer tab.
- Building custom editors for Twitter/Facebook meta when they are disabled.

## 4. User Stories

| # | As a... | I want to... | So that... |
|---|---------|--------------|------------|
| US1 | Site Editor | See raw template tags as placeholders and fully resolved text in SERP previews | I know exactly what search engines see without editing the database |
| US2 | Site Editor | Have my social previews automatically fall back to the post featured image | I don't have to manually upload matching images for every social channel |
| US3 | Site Editor | Generate suggestions for individual fields directly from my unsaved Gutenberg drafts | I can quickly brainstorm titles/descriptions with a single click |
| US4 | Site Editor | Cycle through multiple AI candidates for free | I can find the best suggestion without wasting credits |
| US5 | Site Editor | Force a clean regeneration if I don't like any of the cycled options | I can get a fresh set of suggestions on demand |

## 5. Functional Requirements

- **FR-1 (Template Tag Placeholders):** If custom post SEO meta is absent, the `Title` and `Meta Description` inputs in the General Tab must display raw unresolved template tags (e.g. `%title% %sep% %sitename%`) in their `placeholder` attributes.
- **FR-2 (Snippet Visual Snippets):** The SERP preview card must display the fully resolved, real-time values of those template tags (rendered in the DOM/preview) using current draft values.
- **FR-3 (Social Image Fallbacks):** If no custom social image is set for Facebook or Twitter, the visual card previews and input field placeholders must resolve to the WordPress post's featured image URL.
- **FR-4 (Generate with AI Badge):** Add a glowing bolt-icon button pill above Title, Description, and Keywords inputs next to their length indicator.
- **FR-5 (Editor Context Integration):** Intercept the current editor draft title, slug, and content from `wp.data.select('core/editor')` in real-time on click.
- **FR-6 (Async Polling Loop):** Request generation via a REST endpoint. If accepted (`202`), poll the status route every 2 seconds with an active spinner.
- **FR-7 (Magic Deck Cycling):** Load the returned array of suggestions (candidates) into a local state deck. Successive clicks cycle the input field value through the candidates locally without invoking additional API calls or credits.
- **FR-8 (Bypass Escape Hatch):** If the user completes a full cycle of the candidate deck and clicks generate again, dispatch the request with a `force: true` parameter to bypass cache and produce new options.
