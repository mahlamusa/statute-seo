# 042 — Crawl Optimization — Task Breakdown

## Phase 1: Settings Schema (0.5 day)

- [ ] **T1.1** Add `get_crawl_optimization_schema()` to `Settings.php`
  - [ ] 11 boolean fields, all defaulting to `false`
  - [ ] Each field has descriptive `help` text

- [ ] **T1.2** Register group in `get_schema()` return array
  - [ ] Add `'crawl_optimization' => self::get_crawl_optimization_schema()`

### ✅ Acceptance Checklist — Phase 1
- [ ] `GET /wp-json/statute-seo/v1/settings` includes `crawl_optimization` group with 11 fields
- [ ] All fields default to `false`
- [ ] Saving settings via `POST /settings` persists crawl optimization values

---

## Phase 2: Backend Hook Removals (0.5 day)

- [ ] **T2.1** Create `src/PHP/Frontend/CrawlOptimization.php`
  - [ ] `register_hooks()` with `is_admin()` guard
  - [ ] 11 `maybe_remove_*` private methods

- [ ] **T2.2** Implement each removal method
  - [ ] `remove_shortlinks` — `wp_shortlink_wp_head` + HTTP header
  - [ ] `remove_rsd` — `rsd_link`
  - [ ] `remove_wlw` — `wlwmanifest_link`
  - [ ] `remove_generator` — `wp_generator`
  - [ ] `remove_emoji` — all emoji actions/filters + TinyMCE plugin
  - [ ] `remove_rest_api_link` — `rest_output_link_wp_head` + HTTP header
  - [ ] `remove_oembed` — `wp_oembed_add_discovery_links`
  - [ ] `remove_adjacent` — `adjacent_posts_rel_link_wp_head`
  - [ ] `remove_feed_links` — `feed_links` + `feed_links_extra`
  - [ ] `remove_dns_prefetch` — filter `wp_resource_hints` for s.w.org
  - [ ] `remove_global_styles` — `wp_enqueue_global_styles`

- [ ] **T2.3** Register in `Plugin::register_hooks()`

### ✅ Acceptance Checklist — Phase 2
- [ ] With all toggles OFF: page source is unchanged from baseline
- [ ] Toggling `remove_shortlinks` ON: no `<link rel="shortlink">` in source
- [ ] Toggling `remove_rsd` ON: no `<link rel="EditURI">` in source
- [ ] Toggling `remove_wlw` ON: no `<link rel="wlwmanifest">` in source
- [ ] Toggling `remove_generator` ON: no `<meta name="generator">` in source
- [ ] Toggling `remove_emoji` ON: no `wp-emoji-release.min.js` script in source
- [ ] Toggling `remove_rest_api_link` ON: no `<link rel="https://api.w.org/">` in source
- [ ] Toggling `remove_oembed` ON: no `<link rel="alternate" type="application/json+oembed">` in source
- [ ] Toggling `remove_adjacent` ON: no `<link rel="prev/next">` in source
- [ ] All removals are frontend-only — wp-admin is unaffected
- [ ] No PHP warnings or notices when all toggles are ON

---

## Phase 3: Frontend UI (0.5 day)

- [ ] **T3.1** Settings page renders `crawl_optimization` group correctly
  - [ ] All 11 toggles display with help text
  - [ ] Saving persists values

- [ ] **T3.2** Add "Enable Recommended" action button
  - [ ] Enables CO-1 through CO-8 in one click
  - [ ] Shows confirmation before applying

### ✅ Acceptance Checklist — Phase 3
- [ ] All 11 toggle switches render on Settings page
- [ ] "Enable Recommended" sets first 8 toggles to ON
- [ ] Settings save and persist across page reloads

---

## Phase 4: Testing (0.5 day)

- [ ] **T4.1** PHPUnit test: each toggle removes correct hook from `$wp_filter`
- [ ] **T4.2** Manual test: view-source comparison before/after each toggle

### ✅ Acceptance Checklist — Phase 4
- [ ] PHPUnit tests pass for all 11 toggles
- [ ] View-source confirms each tag/script is removed when toggled ON
