# 005 - Site Auditor: Requirements

**Priority:** P1 (High)
**Depends on:** 003-frontend-meta-output
**Blocks:** 008-dashboard-redesign, 014-external-audit-services

---

## Problem Statement

The SiteAuditor Vue page is a stub that displays "will appear here." There is no site-wide SEO health analysis. The existing `AuditService` only audits individual posts. Site owners need a bird's-eye view of SEO health across all published content.

---

## Requirements

### R1: Site-Wide Crawl

- Crawl all published posts across configured post types (`Settings::get('optimization', 'post_types')`).
- Run the existing `AuditService::run_quick_audit()` on each post and aggregate results.
- Track crawl progress (total posts, completed, current post).
- Use Action Scheduler for background processing to avoid timeouts.
- Support cancellation of in-progress crawls.

### R2: Site-Wide Issue Detection

Beyond per-post audits, detect site-level SEO issues:

- **Missing sitemap** -- Check if `/sitemap_index.xml` is accessible (after 004 is implemented).
- **No SSL** -- Check if `home_url()` uses HTTPS.
- **Duplicate titles** -- Identify posts sharing the same SEO title.
- **Missing meta descriptions** -- Count posts without `_seo_maestro_meta_description`.
- **Missing focus keywords** -- Count posts without `_seo_maestro_focus_keywords`.
- **Orphaned content** -- Posts with no internal links pointing to them (basic check via post content link scanning).
- **Thin content** -- Posts under 300 words.
- **Missing alt text** -- Posts with images lacking alt attributes.

### R3: Results Storage and Display

- Store crawl results in an option or custom table with timestamp.
- Provide an overall site health score (0-100) based on weighted issue counts.
- Categorize issues by severity: critical, warning, info.
- Display results in the SiteAuditor.vue page with:
  - Overall health score gauge/ring
  - Issue breakdown by category
  - Expandable issue lists showing affected posts with links to edit them
  - Last crawl timestamp and "Run Audit" button

### R4: REST API Endpoints

- `POST /seo-maestro/v1/site-audit/run` -- Start a new site-wide audit (schedules background job).
- `GET /seo-maestro/v1/site-audit/results` -- Get latest audit results.
- `GET /seo-maestro/v1/site-audit/status` -- Get current crawl progress (running/idle, posts completed/total).
- `POST /seo-maestro/v1/site-audit/cancel` -- Cancel a running audit.
- Permission: `manage_options`.

### R5: Progress Tracking

- The Vue frontend polls `/site-audit/status` while a crawl is in progress.
- Display a progress bar with percentage and currently-processing post title.
- Show estimated time remaining based on average processing time per post.

---

## Acceptance Criteria

1. Clicking "Run Audit" starts a background crawl visible via progress polling.
2. After completion, the SiteAuditor page shows an overall health score and categorized issues.
3. Each issue links to the affected post's edit screen.
4. Duplicate titles are correctly identified and listed.
5. Posts with missing meta descriptions are counted and listed.
6. A running audit can be cancelled.
7. Results persist across page refreshes (stored server-side).

---

## Out of Scope

- External link checking (broken links)
- Competitor analysis
- Integration with external audit services (covered by 014)
