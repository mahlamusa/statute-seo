# 047 — Basic Redirections — Task Breakdown

## Phase 1: Database Tables (Day 1)

- [ ] **T1.1** Create `src/PHP/Database/RedirectionsTable.php`
  - [ ] Schema: id, source_url, source_regex, target_url, header_code, status, position, hits, timestamps
  - [ ] Indexes on source_url(191), status, position

- [ ] **T1.2** Create `src/PHP/Database/RedirectHitsTable.php`
  - [ ] Schema: id, redirect_id, ip_hash, user_agent, referer, created_at
  - [ ] Indexes on redirect_id, created_at

- [ ] **T1.3** Register tables in `Plugin.php` migration system

### ✅ Acceptance Checklist — Phase 1
- [ ] Both tables created on module activation
- [ ] Tables dropped on plugin uninstall
- [ ] Schema matches spec 034 requirements (R2, R11)

---

## Phase 2: Service Layer (Day 1–2)

- [ ] **T2.1** Create `src/PHP/Services/RedirectionService.php`
  - [ ] `create()` — validate + insert redirect
  - [ ] `update()` — validate + update
  - [ ] `delete()` — soft delete (move to trashed) or hard delete
  - [ ] `get()` — single redirect by ID
  - [ ] `list()` — paginated + filtered query

- [ ] **T2.2** Implement redirect matching
  - [ ] `find_match()` — exact match against request URI
  - [ ] Handle trailing slash variations
  - [ ] Handle query string inclusion/exclusion

- [ ] **T2.3** Implement redirect processing
  - [ ] `process_redirect()` — hook on `template_redirect`, priority 1
  - [ ] `is_admin()` guard
  - [ ] Increment hits on match
  - [ ] Update last_accessed timestamp
  - [ ] `wp_redirect()` for 301/302/307, `status_header()` for 410/451

- [ ] **T2.4** Implement redirect caching
  - [ ] Cache all active redirects in transient (1 hour TTL)
  - [ ] Clear cache on any CRUD operation
  - [ ] `get_cached_redirects()` method

- [ ] **T2.5** Implement hit logging
  - [ ] `log_hit()` — hash IP, store user agent + referer
  - [ ] `get_hits()` — paginated hit log per redirect
  - [ ] `prune_hits()` — delete entries older than N days

### ✅ Acceptance Checklist — Phase 2
- [ ] Creating a 301 redirect from `/old/` to `/new/` works
- [ ] Visiting `/old/` returns HTTP 301 with `Location: /new/`
- [ ] Hit count increments on each visit
- [ ] 410 redirect returns proper status without redirect
- [ ] Cached redirects are served without DB query
- [ ] Cache clears when redirect is modified
- [ ] `/old` and `/old/` both match (trailing slash normalization)

---

## Phase 3: Auto-Redirect & 404 Integration (Day 2–3)

- [ ] **T3.1** Implement auto-redirect on slug change
  - [ ] Hook `post_updated` to detect slug changes
  - [ ] Auto-create 301 from old permalink to new permalink
  - [ ] Check `auto_redirect_slug_changes` setting
  - [ ] Don't create duplicate if redirect already exists

- [ ] **T3.2** Implement 404 Monitor integration
  - [ ] "Create Redirect" action on 404 log entries (if module enabled)
  - [ ] Pre-fill source URL from 404 URL
  - [ ] Cross-module capability check

- [ ] **T3.3** Add `redirections` settings group to `Settings.php`
  - [ ] `auto_redirect_slug_changes` (bool, default true)
  - [ ] `auto_redirect_deleted` (bool, default false)
  - [ ] `log_hits` (bool, default true)
  - [ ] `log_retention_days` (int, default 30)
  - [ ] `cache_redirects` (bool, default true)

### ✅ Acceptance Checklist — Phase 3
- [ ] Changing a post slug auto-creates a 301 redirect
- [ ] Auto-redirect respects the `auto_redirect_slug_changes` setting (off = no redirect)
- [ ] 404 Monitor shows "Create Redirect" action when redirections module is enabled
- [ ] Clicking "Create Redirect" opens form with pre-filled source URL
- [ ] Settings save and persist correctly

---

## Phase 4: REST API (Day 3–4)

- [ ] **T4.1** Create `src/PHP/REST/RedirectionsController.php`
  - [ ] `GET /redirections` — list with pagination, status/code filters, search
  - [ ] `POST /redirections` — create redirect
  - [ ] `PUT /redirections/{id}` — update redirect
  - [ ] `DELETE /redirections/{id}` — delete redirect

- [ ] **T4.2** Implement bulk actions
  - [ ] `POST /redirections/bulk` — activate/deactivate/delete multiple

- [ ] **T4.3** Implement hits endpoint
  - [ ] `GET /redirections/{id}/hits` — paginated hit log

- [ ] **T4.4** Implement JSON import/export
  - [ ] `POST /redirections/import` — import JSON array of redirects
  - [ ] `GET /redirections/export` — export all/filtered as JSON

- [ ] **T4.5** Register controller in `Plugin.php`

### ✅ Acceptance Checklist — Phase 4
- [ ] All CRUD endpoints work correctly
- [ ] Pagination returns correct total count and pages
- [ ] Filtering by status (active/inactive/trashed) works
- [ ] Filtering by HTTP code works
- [ ] Search by source/target URL works
- [ ] Bulk activate/deactivate/delete works
- [ ] JSON import creates redirects correctly
- [ ] JSON export produces valid JSON with all fields
- [ ] All endpoints require `manage_options` capability

---

## Phase 5: Admin UI (Day 4–6)

- [ ] **T5.1** Register admin menu page for Redirections
  - [ ] Submenu under Statute SEO
  - [ ] Vue app mount point
  - [ ] Only show when module enabled

- [ ] **T5.2** Create `RedirectionsPage.vue`
  - [ ] Data table with columns: Source, Target, Type (badge), Hits, Last Accessed, Status
  - [ ] Status filters: All / Active / Inactive / Trashed
  - [ ] HTTP code filter
  - [ ] Search input
  - [ ] Pagination
  - [ ] Bulk action checkbox + dropdown

- [ ] **T5.3** Create `RedirectForm.vue` modal
  - [ ] Source URL input (must start with `/`)
  - [ ] Target URL input (required for 301/302/307, hidden for 410/451)
  - [ ] Redirect type select (301/302/307/410/451)
  - [ ] Position number input
  - [ ] Create / Update modes

- [ ] **T5.4** Create `RedirectHitsModal.vue`
  - [ ] Paginated hit log table
  - [ ] Columns: Date, IP (hashed), User Agent, Referer

- [ ] **T5.5** Create `ImportExportPanel.vue`
  - [ ] JSON export download button
  - [ ] JSON file import with validation

### ✅ Acceptance Checklist — Phase 5
- [ ] Redirections menu item appears under Statute SEO
- [ ] Table displays all redirects with correct data
- [ ] Filters narrow results correctly
- [ ] Create redirect form validates inputs
- [ ] Editing redirect pre-fills form with current values
- [ ] Delete shows confirmation dialog
- [ ] Hit log modal shows correct data
- [ ] Import/export round-trip preserves all data

---

## Phase 6: Background Jobs & Testing (Day 6–7)

- [ ] **T6.1** Create `RedirectHitsPruneJob.php`
  - [ ] Daily Action Scheduler job
  - [ ] Prune hits older than configured retention days

- [ ] **T6.2** Register prune job in `Plugin.php`

- [ ] **T6.3** Unit tests
  - [ ] RedirectionService CRUD operations
  - [ ] URL matching with trailing slashes
  - [ ] Hit logging and pruning
  - [ ] Cache invalidation

- [ ] **T6.4** Integration tests
  - [ ] Full redirect flow: create → visit → verify 301
  - [ ] Auto-redirect on slug change
  - [ ] JSON import/export round-trip

- [ ] **T6.5** Manual end-to-end test

### ✅ Acceptance Checklist — Phase 6
- [ ] Hit prune job runs daily and removes old entries
- [ ] All unit and integration tests pass
- [ ] Full manual workflow verified: create, visit, check hits, edit, delete
