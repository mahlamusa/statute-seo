# 043 — Extended Migration — Task Breakdown

## Phase 1: Fix AIOSEO Mapping & Add SEOPress Detection (Day 1)

- [ ] **T1.1** Fix AIOSEO meta key mapping in `get_meta_mapping()`
  - [ ] Change `_aio_seo_title` → `_aioseo_title`
  - [ ] Change `_aio_seo_description` → `_aioseo_description`
  - [ ] Add `_aioseo_keywords`, `_aioseo_og_title`, `_aioseo_og_description`, `_aioseo_twitter_title`, `_aioseo_twitter_description`

- [ ] **T1.2** Add SEOPress to `detect_installed_plugins()`
  - [ ] Plugin file: `wp-seopress/seopress.php`
  - [ ] Key: `seopress`, Name: `SEOPress`

- [ ] **T1.3** Add SEOPress mapping to `get_meta_mapping()`
  - [ ] All 13 fields from spec Section 3.3

### ✅ Acceptance Checklist — Phase 1
- [ ] `MigrationService::detect_installed_plugins()` detects Yoast, AIOSEO, SEOPress when installed
- [ ] AIOSEO migration correctly reads `_aioseo_title` (not old `_aio_seo_title`)
- [ ] SEOPress mapping includes all 13 meta keys

---

## Phase 2: Expand Post Migration (Day 1–2)

- [ ] **T2.1** Expand `migrate_post()` for new fields
  - [ ] Social: `og_title`, `og_description`, `og_image`, `twitter_title`, `twitter_description`, `twitter_image`
  - [ ] Technical: `canonical`, `noindex`, `nofollow`
  - [ ] Content: `primary_category`, `is_pillar`

- [ ] **T2.2** Add skip-if-exists logic
  - [ ] Each Statute field checked: only write if empty/absent

- [ ] **T2.3** Handle plugin-specific value transformations
  - [ ] Yoast noindex: `1` → `true`, everything else → skip
  - [ ] SEOPress noindex: `'yes'` → `true`, everything else → skip
  - [ ] AIOSEO keywords: JSON `[{keyphrase: "..."}]` → flat array `["..."]`
  - [ ] SEOPress keywords: comma-separated → array
  - [ ] Yoast cornerstone: `1` → `true`

- [ ] **T2.4** Create `SEOPressMigrationService.php`
  - [ ] Handles SEOPress-specific value transformations
  - [ ] Route `seopress` key through this service in `migrate_from()`

- [ ] **T2.5** Create `AioseoMigrationService.php`
  - [ ] Query `aioseo_posts` table when it exists
  - [ ] Handle JSON keyword format
  - [ ] Merge with postmeta data

### ✅ Acceptance Checklist — Phase 2
- [ ] Migrating from Yoast transfers: title, desc, keywords, canonical, OG (3 fields), Twitter (3 fields), noindex, nofollow, primary category, cornerstone
- [ ] Migrating from AIOSEO transfers: title, desc, keywords (parsed from JSON), OG title/desc, Twitter title/desc
- [ ] Migrating from SEOPress transfers: all 13 mapped fields
- [ ] Existing Statute data is never overwritten
- [ ] Re-running migration on same data produces 0 new migrations
- [ ] AIOSEO migration works when `aioseo_posts` table exists AND when it doesn't

---

## Phase 3: Term Meta Migration (Day 2)

- [ ] **T3.1** Add `get_term_meta_mapping()` to `MigrationService`
  - [ ] Yoast term meta keys: `wpseo_title`, `wpseo_desc`, `wpseo_canonical`, `wpseo_noindex`
  - [ ] SEOPress term meta keys: `_seopress_titles_title`, `_seopress_titles_desc`, `_seopress_robots_canonical`, `_seopress_robots_index`

- [ ] **T3.2** Add `migrate_terms()` method
  - [ ] Query `wp_termmeta` for source keys
  - [ ] Map to `_statute_seo_title`, `_statute_seo_meta_description`, `_statute_seo_canonical_url`, `_statute_seo_robots_noindex`
  - [ ] Skip if Statute value already exists

- [ ] **T3.3** Call `migrate_terms()` from `migrate_from()` after post migration

### ✅ Acceptance Checklist — Phase 3
- [ ] Yoast category/tag SEO titles and descriptions migrate to Statute term meta
- [ ] SEOPress category/tag SEO titles and descriptions migrate to Statute term meta
- [ ] Term noindex values migrate correctly
- [ ] Existing Statute term data is never overwritten

---

## Phase 4: Plugin Settings Migration (Day 2–3)

- [ ] **T4.1** Create `src/PHP/Services/SettingsMigrator.php`
  - [ ] `migrate()` method accepting plugin key
  - [ ] `get_settings_mapping()` returning source→target entries
  - [ ] `read_source()` reads from competitor option(s)
  - [ ] Only writes to empty Statute settings

- [ ] **T4.2** Create `src/PHP/Services/TemplateVariableConverter.php`
  - [ ] Yoast `%%title%%` → Statute `%title%` (and all other variables)
  - [ ] SEOPress `%%sitetitle%%` → Statute `%sitename%`
  - [ ] Rank Math variables (mostly same format, minor differences)
  - [ ] AIOSEO variables (tag format conversion)

- [ ] **T4.3** Implement Yoast settings migration
  - [ ] Read `wpseo`, `wpseo_titles`, `wpseo_social` options
  - [ ] Map separator, title templates, social defaults, webmaster codes

- [ ] **T4.4** Implement AIOSEO settings migration
  - [ ] Read `aioseo_options` (JSON-decoded nested object)
  - [ ] Navigate nested paths (e.g. `searchAppearance.global.separator`)
  - [ ] Map to flat Statute settings

- [ ] **T4.5** Implement SEOPress settings migration
  - [ ] Read `seopress_titles_option_name`, `seopress_social_option_name`, `seopress_advanced_option_name`, `seopress_xml_sitemap_option_name`
  - [ ] Handle nested arrays (e.g. `seopress_titles_single_titles[post][title]`)

- [ ] **T4.6** Implement Rank Math settings migration
  - [ ] Read `rank-math-options-general`, `rank-math-options-titles`, `rank-math-options-sitemap`

- [ ] **T4.7** Implement SureRank settings migration
  - [ ] Read `surerank_settings` nested option

- [ ] **T4.8** Call `SettingsMigrator::migrate()` from `migrate_from()` when settings migration is enabled

### ✅ Acceptance Checklist — Phase 4
- [ ] Title separator migrates correctly from all 5 competitors
- [ ] Homepage title template migrates with variables converted
- [ ] Webmaster verification codes (Google, Bing, Yandex, Pinterest) migrate from all competitors
- [ ] Social defaults (OG image, Twitter card type, profile URLs) migrate correctly
- [ ] Sitemap config (enabled, items per page) migrates where applicable
- [ ] Template variables are converted (Yoast `%%title%%` → `%title%`, etc.)
- [ ] Settings that already have values in Statute are skipped
- [ ] Re-running settings migration produces 0 new migrations

---

## Phase 5: UI & History Updates (Day 3)

- [ ] **T5.1** Update `MigrationController` response
  - [ ] Include `terms_migrated` count in response
  - [ ] Include `settings_migrated` count in response
  - [ ] Include `fields_migrated` breakdown

- [ ] **T5.2** Update migration history entry
  - [ ] Add `terms_count` to history record
  - [ ] Add `settings_count` to history record
  - [ ] Add `fields` summary (which fields were found)

- [ ] **T5.3** Update migration UI card
  - [ ] Show SEOPress as an option when detected
  - [ ] Show post + term + settings count in results
  - [ ] Add checkboxes: "Migrate post/term data" ✓, "Migrate plugin settings" ✓

### ✅ Acceptance Checklist — Phase 5
- [ ] Migration UI shows Yoast, AIOSEO, SEOPress, Rank Math, SureRank when installed
- [ ] After migration, results show "150 posts, 25 terms, 18 settings migrated"
- [ ] Checkboxes control what gets migrated
- [ ] Migration history records are complete and accurate

---

## Phase 6: Testing (Day 3–4)

- [ ] **T6.1** Unit tests for each meta mapping
- [ ] **T6.2** Unit tests for value transformation (noindex, keywords)
- [ ] **T6.3** Unit tests for `TemplateVariableConverter` — all 3 plugin formats
- [ ] **T6.4** Unit tests for `SettingsMigrator` with mock option data
- [ ] **T6.5** Integration test: full Yoast migration round-trip (posts + terms + settings)
- [ ] **T6.6** Integration test: full SEOPress migration round-trip
- [ ] **T6.7** Integration test: AIOSEO with and without `aioseo_posts` table
- [ ] **T6.8** Edge case: post with data from multiple SEO plugins
- [ ] **T6.9** Edge case: settings with mixed empty/non-empty values

### ✅ Acceptance Checklist — Phase 6
- [ ] All unit tests pass
- [ ] All integration tests pass
- [ ] Migration from each plugin produces correct Statute meta AND settings values
- [ ] No PHP warnings/notices during migration

