# 045 — Broken Link Detection — Task Breakdown

## Phase 1: Database & Service Skeleton (Day 1)

- [ ] **T1.1** Create `src/PHP/Database/BrokenLinksTable.php`
  - [ ] Table schema with post_id, url, status_code, error_message, first_detected, last_checked, is_resolved
  - [ ] Indexes on post_id, is_resolved, last_checked

- [ ] **T1.2** Create `src/PHP/Services/BrokenLinkService.php` skeleton
  - [ ] `extract_links()` — DOMDocument parsing, URL filtering, deduplication
  - [ ] `is_checkable_url()` — HTTP/HTTPS only, no mailto/tel/anchors
  - [ ] `resolve_url()` — relative to absolute URL resolution

- [ ] **T1.3** Add `broken_links` settings group to `Settings.php`

- [ ] **T1.4** Register table migration in `Plugin.php`

### ✅ Acceptance Checklist — Phase 1
- [ ] DB table creates successfully on plugin activation
- [ ] `extract_links()` correctly parses `<a href>` from HTML content
- [ ] Relative URLs are resolved to absolute
- [ ] `mailto:`, `tel:`, `#anchor`, empty hrefs are filtered out
- [ ] Duplicate URLs within a post are deduplicated

---

## Phase 2: HTTP Link Checking (Day 1–2)

- [ ] **T2.1** Implement `perform_check()` in `BrokenLinkService`
  - [ ] HEAD request first, GET fallback on 405
  - [ ] Timeout: 10 seconds
  - [ ] Detect: HTTP 4xx/5xx, connection failure, DNS failure, SSL error

- [ ] **T2.2** Implement per-domain rate limiting
  - [ ] Track last request time per domain
  - [ ] 200ms minimum gap between requests to same domain

- [ ] **T2.3** Implement URL-level result caching
  - [ ] Cache in `wp_options` or transients with 7-day TTL
  - [ ] Cache key based on URL hash
  - [ ] Skip recheck if cached and not expired

- [ ] **T2.4** Implement `check_post()` orchestrator
  - [ ] Extract links → check each → store results in DB

### ✅ Acceptance Checklist — Phase 2
- [ ] 200 URL returns no broken link entry
- [ ] 404 URL creates broken link entry with status_code=404
- [ ] 500 URL creates broken link entry with status_code=500
- [ ] Timeout creates entry with error_message="Connection timed out"
- [ ] Same URL checked twice within 7 days uses cache on second check
- [ ] Requests to same domain are spaced ≥200ms apart

---

## Phase 3: Background Scan Job (Day 2–3)

- [ ] **T3.1** Create `src/PHP/Jobs/BrokenLinkScanJob.php`
  - [ ] Query published posts, ordered by last_checked ASC
  - [ ] Process `posts_per_batch` posts per execution
  - [ ] Mark each post as checked after processing

- [ ] **T3.2** Schedule daily recurring action when `broken_links.enabled` is true
  - [ ] Unschedule when disabled

- [ ] **T3.3** Implement post-save hook for async checking
  - [ ] On `save_post`, dispatch single-post check as background job
  - [ ] Debounce: don't recheck if checked within last hour

### ✅ Acceptance Checklist — Phase 3
- [ ] Daily scan processes correct batch of posts
- [ ] Posts are scanned in least-recently-checked order
- [ ] Saving a post triggers background link check
- [ ] Rapid saves (multiple within 1 hour) don't trigger multiple checks

---

## Phase 4: REST API & Editor Panel (Day 3–4)

- [ ] **T4.1** Create `src/PHP/REST/BrokenLinksController.php`
  - [ ] `GET /broken-links/{post_id}` — list broken links for post
  - [ ] `POST /broken-links/{post_id}/check` — trigger recheck
  - [ ] `POST /broken-links/{link_id}/recheck` — recheck single link
  - [ ] `GET /broken-links/dashboard` — top 10 pages by broken link count

- [ ] **T4.2** Add broken links section to editor SEO panel
  - [ ] Warning badge with count
  - [ ] List of broken links: URL (truncated), status code, "Recheck" button
  - [ ] Loading state while checking
  - [ ] Empty state when no broken links found

- [ ] **T4.3** Add dashboard widget
  - [ ] "Pages with Broken Links" card
  - [ ] Top 10 pages with broken link count
  - [ ] Link to edit page for each entry

### ✅ Acceptance Checklist — Phase 4
- [ ] Editor panel shows broken link count and list for current post
- [ ] "Recheck" button updates link status in real-time
- [ ] Dashboard widget shows correct top 10 pages
- [ ] All REST endpoints require appropriate capabilities

---

## Phase 5: Cleanup & Testing (Day 4–5)

- [ ] **T5.1** Implement `delete_post` hook to clean up broken link entries
- [ ] **T5.2** Unit tests for `extract_links()` — various HTML patterns
- [ ] **T5.3** Unit tests for `is_checkable_url()` — edge cases
- [ ] **T5.4** Integration tests with mocked HTTP responses
- [ ] **T5.5** Manual test: full workflow — create post with broken link → check → see in editor → fix → recheck

### ✅ Acceptance Checklist — Phase 5
- [ ] Deleting a post removes its broken link entries
- [ ] All unit/integration tests pass
- [ ] Full editor workflow functions end-to-end
- [ ] No PHP warnings during link checking
