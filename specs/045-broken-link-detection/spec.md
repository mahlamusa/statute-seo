# 045 — Broken Link Detection

> **Priority:** P2
> **Effort:** Medium | **Est.:** 4–5 days
> **Status:** Not started

---

## 1. Problem

Broken internal and external links hurt SEO rankings and user experience. WordPress has no built-in mechanism to detect them. Users currently need a separate plugin (e.g. Broken Link Checker) or rely on external tools. Adding page-level broken link detection to Statute SEO's free tier provides significant value while keeping full-site crawl detection for Pro.

## 2. Goals

- Detect broken links (404, 5xx, timeout, connection refused) within post content during content analysis.
- Show broken link warnings in the editor panel alongside existing SEO checks.
- Provide a dashboard widget listing pages with the most broken links.
- Background-scan all published posts/pages on a scheduled basis.

## 3. Non-Goals

- Full-site crawl (spidering all pages like Screaming Frog) — Pro territory.
- Real-time link monitoring — Pro territory.
- Fixing broken links automatically — out of scope.
- Checking links in widgets, menus, or theme templates — post content only.

## 4. User Stories

| # | As a... | I want to... | So that... |
|---|---------|--------------|------------|
| US1 | Content author | See broken links flagged in the editor | I can fix them before publishing |
| US2 | Site admin | See a dashboard of all pages with broken links | I can prioritize fixing the worst pages |
| US3 | Site admin | Schedule automatic link checking | Broken links are caught even on old content |
| US4 | Content author | Click a broken link to see its HTTP status | I understand why it's broken |

## 5. Functional Requirements

### 5.1 Link Extraction
- **FR-1:** Parse post content HTML to extract all `<a href>` links.
- **FR-2:** Filter to HTTP/HTTPS links only (ignore mailto:, tel:, anchors).
- **FR-3:** Resolve relative URLs to absolute using site URL.
- **FR-4:** Deduplicate links within a post.

### 5.2 Link Checking
- **FR-5:** Perform HTTP HEAD request for each link (fallback to GET if HEAD returns 405).
- **FR-6:** A link is "broken" if: HTTP status ≥ 400, connection timeout (>10s), DNS failure, or SSL error.
- **FR-7:** Rate-limit outbound requests: max 5 concurrent, 200ms delay between requests to same domain.
- **FR-8:** Cache results per URL for 7 days to avoid rechecking unchanged links.
- **FR-9:** Allow force-recheck of individual links or all links on a page.

### 5.3 Storage
- **FR-10:** Store results in a custom table `{prefix}statute_seo_broken_links`:
  - `id`, `post_id`, `url`, `status_code`, `error_message`, `first_detected`, `last_checked`, `is_resolved`
- **FR-11:** Clean up entries for deleted posts via `delete_post` hook.

### 5.4 Editor Integration
- **FR-12:** Show broken link count as a warning badge in the SEO panel.
- **FR-13:** List each broken link with: URL (truncated), status code, and "Recheck" button.
- **FR-14:** Auto-check links on post save (debounced, async via background job).

### 5.5 Dashboard
- **FR-15:** Dashboard widget: "Pages with Broken Links" — top 10 pages by broken link count.
- **FR-16:** Each entry shows: page title, broken link count, link to edit page.

### 5.6 Background Scan
- **FR-17:** Scheduled scan via Action Scheduler: daily scan of N posts (configurable, default 50).
- **FR-18:** Posts are checked in order of `last_checked ASC` (least recently checked first).
- **FR-19:** Settings: `enabled` (bool), `posts_per_batch` (int), `check_external` (bool).

## 6. Security

- HTTP requests use `wp_safe_remote_head()` / `wp_safe_remote_get()` with `sslverify => true`.
- No user-supplied URLs are passed to `wp_remote_*` — only URLs extracted from post content.
- Request timeout set to 10 seconds max.
