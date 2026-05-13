# 041 — Import / Export Settings — Task Breakdown

## Phase 1: Backend Export (Day 1)

- [ ] **T1.1** Create `src/PHP/REST/ImportExportController.php`
  - [ ] Class skeleton with `register_routes()` and `check_permission()`
  - [ ] Implement `GET /import-export/export` endpoint
  - [ ] Accept optional `groups` query parameter
  - [ ] Filter password-type fields from output

- [ ] **T1.2** Add `Settings::get_for_export()` helper
  - [ ] Returns raw stored values filtered by group IDs
  - [ ] Excludes fields with `'type' => 'password'`

- [ ] **T1.3** Register controller in `Plugin::register_rest_routes()`

### ✅ Acceptance Checklist — Phase 1
- [ ] `GET /wp-json/statute-seo/v1/import-export/export` returns valid JSON with `statute_seo_export: true` marker
- [ ] Response includes `version`, `wp_version`, `exported_at` metadata
- [ ] Password fields (e.g. IndexNow API key) are excluded
- [ ] `?groups=optimization,titles` filters to only those groups
- [ ] Unauthenticated requests return 403
- [ ] Non-admin users without `statute_seo_settings` cap return 403

---

## Phase 2: Backend Import (Day 1–2)

- [ ] **T2.1** Implement `POST /import-export/import` endpoint
  - [ ] Parse JSON body from request
  - [ ] Validate `statute_seo_export` marker
  - [ ] Validate `settings` key is an object

- [ ] **T2.2** Implement schema-aware field validation
  - [ ] Boolean fields: reject non-bool, cast truthy strings
  - [ ] Integer fields: reject non-numeric, cast to int
  - [ ] String fields: sanitize via `sanitize_text_field()`
  - [ ] Array fields: reject non-arrays
  - [ ] Select fields: validate value exists in `options`
  - [ ] Multiselect fields: validate each value exists in `options`
  - [ ] Skip unknown groups with warning
  - [ ] Skip invalid fields with warning

- [ ] **T2.3** Apply validated settings via `Settings::update_from_nested()`
  - [ ] Return imported groups list and warnings array

### ✅ Acceptance Checklist — Phase 2
- [ ] Valid export file imports successfully with `success: true`
- [ ] `imported_groups` array lists all applied groups
- [ ] Invalid JSON returns 400 with descriptive error
- [ ] Missing `statute_seo_export` marker returns 400
- [ ] File with unknown groups imports valid groups, skips unknown with warning
- [ ] File with wrong field types skips those fields with warning, imports rest
- [ ] Empty file with no valid groups returns 400
- [ ] Settings are actually persisted (verify via `GET /settings`)

---

## Phase 3: Frontend UI (Day 2–3)

- [ ] **T3.1** Create `ImportExportCard.vue` component
  - [ ] Export section with group checkboxes
  - [ ] "Select All" / "Deselect All" toggle
  - [ ] "Download Export" button

- [ ] **T3.2** Implement client-side export download
  - [ ] Call export endpoint with selected groups
  - [ ] Create `Blob` from response JSON
  - [ ] Trigger download as `statute-seo-settings-YYYY-MM-DD.json`

- [ ] **T3.3** Implement import upload UI
  - [ ] Drag-and-drop file area
  - [ ] Accept only `.json` files
  - [ ] Client-side file size check (max 1 MB)
  - [ ] Parse JSON client-side and show group preview

- [ ] **T3.4** Implement import confirmation flow
  - [ ] Confirmation modal listing groups to overwrite
  - [ ] On confirm: POST to import endpoint
  - [ ] Success/warning toast with details
  - [ ] Error toast on failure

- [ ] **T3.5** Add card to Status & Tools page
  - [ ] Import `ImportExportCard` in the tools view
  - [ ] Position after existing tool cards

### ✅ Acceptance Checklist — Phase 3
- [ ] Export card displays all setting groups as checkboxes
- [ ] Clicking "Download Export" downloads a valid `.json` file
- [ ] Downloaded file can be re-imported successfully (round-trip)
- [ ] Drag-and-drop file upload works
- [ ] Click-to-browse file upload works
- [ ] Non-JSON file shows error message
- [ ] File > 1 MB shows error message
- [ ] Confirmation modal shows correct group names
- [ ] After import, navigating to Settings page shows imported values
- [ ] Warning messages display for skipped fields/groups

---

## Phase 4: Testing & Polish (Day 3)

- [ ] **T4.1** Write PHPUnit tests
  - [ ] Test `Settings::get_for_export()` group filtering
  - [ ] Test `Settings::get_for_export()` password exclusion
  - [ ] Test export endpoint response format
  - [ ] Test import with valid file
  - [ ] Test import with invalid JSON
  - [ ] Test import with missing marker
  - [ ] Test import with type mismatches

- [ ] **T4.2** Manual end-to-end test
  - [ ] Export settings from site A
  - [ ] Modify settings on site A
  - [ ] Import exported file on site A
  - [ ] Verify settings restored to exported state

### ✅ Acceptance Checklist — Phase 4
- [ ] All PHPUnit tests pass
- [ ] Round-trip export→import preserves all non-password settings
- [ ] No PHP notices/warnings during export or import
- [ ] No JavaScript console errors in the UI
