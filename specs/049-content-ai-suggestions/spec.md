# 048 — Content AI Suggestions (Pro)

> **Priority:** P3
> **Effort:** Hard | **Est.:** 8–12 days
> **Tier:** Pro
> **Status:** Not started

---

## 1. Problem

Content creators often struggle to write SEO-optimized content. They need guidance on keyword density, semantic coverage, readability, and content structure that goes beyond the basic checklist-style analysis. Pro users expect AI-powered insights that suggest improvements, generate meta descriptions, and recommend related keywords.

## 2. Goals

- Provide AI-powered content suggestions in the editor panel (Pro only).
- Generate optimized meta titles and descriptions from post content.
- Suggest semantically related keywords and topics.
- Offer readability and engagement score with improvement suggestions.
- Powered by Statute Cloud API (no user-managed API keys).

## 3. Non-Goals

- Full content generation (writing entire posts) — out of scope.
- Plagiarism detection — separate feature.
- Image alt text generation — separate feature.

## 4. User Stories

| # | As a... | I want to... | So that... |
|---|---------|--------------|------------|
| US1 | Pro content author | Get AI-generated meta title/description suggestions | I don't have to write them from scratch |
| US2 | Pro content author | See related keyword suggestions for my topic | I can improve semantic coverage |
| US3 | Pro content author | Get readability improvement tips | My content is accessible to a wider audience |
| US4 | Pro site admin | Configure AI suggestion preferences | Suggestions match my tone and style |

## 5. Functional Requirements

- **FR-1:** "AI Suggestions" tab in the editor SEO panel (Pro gate check).
- **FR-2:** "Generate Meta" button sends post content to Statute Cloud API, returns suggested title and description.
- **FR-3:** "Related Keywords" section shows semantically related terms based on focus keyword and content.
- **FR-4:** "Content Score" AI analysis with paragraph-level suggestions (sentence length, passive voice, keyword placement).
- **FR-5:** Suggestions are cached per post+content hash to avoid redundant API calls.
- **FR-6:** Usage metered: included with Pro license (fair-use limit per month).
- **FR-7:** Settings: `tone` (professional/casual/academic), `language` (auto-detect or forced).

## 6. Security

- Content sent to Statute Cloud API over HTTPS.
- API calls authenticated via Pro license key.
- No content is stored server-side beyond processing.
- User can opt out of AI features entirely.
