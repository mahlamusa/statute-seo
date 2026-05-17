# 050 — Lazy SEO Evaluation Engine

> **Priority:** P2
> **Effort:** Medium | **Est.:** 3–5 days
> **Tier:** Free
> **Status:** Not started

---

## 1. Problem

The Statute SEO plugin currently lacks SEO metadata for posts that haven't been explicitly configured (e.g., historical content or newly active sites). Running a heavy initial analysis or database write across all posts upon plugin activation causes database bloat and performance issues. We need a way to evaluate SEO scores and metadata dynamically without pre-populating database arrays for every post.

## 2. Goals

- Implement a "lazy-loading, on-the-fly" SEO evaluation model that magically works out-of-the-box like SureRank.
- Prevent database bloat by dynamically calculating and caching SEO checks only when posts are viewed in the WordPress admin list tables.
- Use a combination of global fallback templates and real-time DOMXPath parsing to simulate SEO scores.
- Persist only the final calculated score, avoiding saving simulated metadata defaults to the database.
- Completely eliminate the need for migration routines or backwards compatibility scripts for SEO data calculation.

## 3. Non-Goals

- Running full site-wide background scans for un-optimized content (out of scope for this lazy engine).
- Building any migration or backwards compatibility layers to handle missing SEO data.

## 4. User Stories

| # | As a... | I want to... | So that... |
|---|---------|--------------|------------|
| US1 | Site admin | View the SEO score of older posts in the list table | I know which posts need optimization without manual analysis |
| US2 | Site admin | Have the plugin "just work" like SureRank | I don't have to run migration tools or background processors |
| US3 | Developer | Avoid database bloat with simulated data | The `wp_postmeta` table remains clean and performant |

## 5. Functional Requirements

- **FR-1:** Inject an empty placeholder DOM element (e.g., `<span class="statute-seo-page-score" data-id="123">`) into the SEO column for every visible post on the WordPress Posts/Pages list table.
- **FR-2:** Mount a React application to these placeholders to aggregate `data-id` attributes and dispatch a batch REST API request.
- **FR-3:** Expose a bulk REST endpoint `/statute-seo/v1/checks/page` to handle asynchronous requests for multiple `post_ids`.
- **FR-4:** Implement the Lazy Evaluation Engine to retrieve global site-wide SEO default settings (e.g., `%title% - %site_title%`) when a post lacks explicit SEO meta.
- **FR-5:** Resolve placeholders on the fly (e.g., `%title%` to `post_title`, `%site_title%` to global blog name).
- **FR-6:** Execute a full suite of SEO checks (Title/Desc length, H1, H2, image alt, links) via `PostAnalyzer` and `DOMXPath`.
- **FR-7:** Silently persist the calculated score and timestamp to `wp_postmeta` under a storage key like `_statute_seo_checks`.

## 6. Architecture & Out-of-the-box Functionality

### 1. Frontend Trigger
When the WordPress Posts/Pages list table is rendered, the SEO column will inject an empty placeholder DOM element. A React application mounts onto these placeholders. It aggregates all the `data-id` attributes on the current page into an array and dispatches a batch request to the REST API via a dedicated store action.

### 2. REST API Endpoint
A bulk endpoint handles the asynchronous request from the frontend list table:
- **Endpoint**: `/statute-seo/v1/checks/page`
- **Payload**: `post_ids[]`

This endpoint iterates over the requested `post_ids` and attempts to retrieve cached SEO checks for each. If a cache is invalid or non-existent, it triggers the Lazy Evaluation Engine.

### 3. The Lazy Evaluation Engine
- **Fallback Logic & Template Resolution**: Retrieves global SEO defaults and resolves placeholders dynamically in memory.
- **DOMXPath Parsing**: Parses `post_content` for missing H1s, improper H2 hierarchy, image alt tags, and link health. Categorizes results into `goodChecks`, `fairChecks`, and `badChecks`.
- **Silent Persistence**: Saves only the final calculated score and timestamp back to the database to prevent re-running expensive parses.

### 4. No Migrations Required
> [!IMPORTANT]
> The plugin **does not** use migration scripts or backwards compatibility checks for parsing posts.

By adopting this lazy-evaluation model, any post that lacks SEO meta will seamlessly fall back to the global templates, and its SEO score will be dynamically calculated the first time an administrator views it in the list table. This ensures the system "magically works" out of the box, identical to the SureRank experience, with a zero-footprint approach for unmodified content.

---

## 7. SEO Drawer Lazy Placeholder & Content AI Improvements

To further align the Statute SEO Drawer experience with the dynamic, zero-bloat lazy paradigm, the following functional requirements are specified for post settings editing inside the admin block-editor sidebar drawer:

### 1. Lazy Placeholder Input Fields
- **General Tab inputs**: When a post does not have defined custom SEO title or description metadata, the inputs for `Title` and `Meta Description` must display their raw, unresolved template tags (e.g. `%title% %sep% %sitename%` or `%excerpt%`) as their HTML `placeholder` attributes.
- **SERP/Google Snippet Card**: In contrast to the inputs, the search engine preview snippet card (SERP Card) must display the **fully resolved, real-time fallback text** (e.g. `My Awesome Post Title - My Site Name`), matching the exact rendering that search engines would see.

### 2. Social Meta & Featured Image Fallbacks
- **Featured Image Default**: If a post does not have a custom Facebook/Twitter OG image URL set, the drawer must fall back to the post's WordPress featured image URL.
- **Input Fields & Previews**: 
  - The Facebook and Twitter image input fields must display the featured image URL as their HTML `placeholder`.
  - The Facebook/Twitter card visual previews must render the post's featured image by default.

### 3. Field-Level "Generate with AI" (Content AI Bolt Action)
- **Bolt Button Badge**: When the Content AI module is enabled and connected to the cloud service, a premium glowing "Generate with AI" bolt badge/button pill (`btn-ai`) must be rendered above the input fields (Title, Description, Focus Keywords) next to their feedback lengths.
- **Context Interception & Gutenberg Drafts**: When clicked, the button must extract active in-progress editor drafts (post content, post title, post slug) in real-time from `wp.data.select('core/editor')` and send them to the API. This ensures AI generation reflects current unsaved changes.
- **Async Polling Pipeline**: Clicking triggers an async request. If the job is queued (`202 Accepted`), the UI will elegantly poll the `/v1/jobs/{id}` status endpoint every 2 seconds until the suggestions are ready.
- **Magic Deck Candidate Cycling**: The cloud API returns an array of multiple suggestions (candidates). When clicked, the field populates with the first candidate. If the user clicks it again, the UI cycles through the other candidates in the local array (`index = (index + 1) % candidates.length`), providing instant choices with **zero token cost**.
- **Force Regenerate Cache Bypass**: If the user cycles through all candidates and clicks regenerate once more, the request is dispatched to the backend with `force: true`. This instructs the Connect Service to bypass the local content cache, deduct credits, and fetch a completely new set of options.
