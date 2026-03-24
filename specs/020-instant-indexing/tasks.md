# 020 - Instant Indexing - Tasks

**Depends on:** 003 (frontend hook pattern in Plugin.php)
**Blocks:** none

---

## Settings & Admin Setup

- [ ] Add `auto_submit_post_types` multiselect field and `enabled` boolean field to `instant_indexing` group in `Settings.php` (`wp-plugin-development`) **[S]**
- [ ] Add `seo-maestro-instant-indexing` to `$page_apps` in `Admin.php` with mount ID and JS file (`wp-plugin-development`) **[S]**
- [ ] Add "Instant Indexing" submenu page in `Admin::register_menu()` (`wp-plugin-development`) **[S]**
- [ ] Add `instant-indexing` entry point to `vite.config.js` (`wp-plugin-development`) **[S]**
- [ ] Auto-generate UUID API key on activation in `seo-maestro.php` if not already set (`wp-plugin-development`) **[S]**

## IndexNow Service (Backend)

- [ ] Create `src/PHP/Services/IndexNowService.php` with `submit_urls($urls, $source)` method that POSTs to `https://api.indexnow.org/indexnow` via `wp_remote_post()` (`wp-plugin-development`) **[L]**
- [ ] Implement `get_api_key()` - read from settings, auto-generate UUID if empty (`wp-plugin-development`) **[S]**
- [ ] Implement `regenerate_key()` - generate new UUID, update settings, flush rewrite rules (`wp-plugin-development`) **[S]**
- [ ] Implement `check_key_file()` - `wp_remote_get()` on `home_url('/{key}.txt')`, return status code (`wp-plugin-development`) **[S]**
- [ ] Implement `log_submission($url, $response_code, $source)` - append to `seo_maestro_indexnow_history` option, cap at 1000 entries (`wp-plugin-development`) **[M]**
- [ ] Implement `get_history($filter, $page, $per_page)` - read and filter/paginate history (`wp-plugin-development`) **[M]**
- [ ] Implement `clear_history()` - delete option (`wp-plugin-development`) **[S]**
- [ ] Validate URLs: must belong to current host, must be valid URLs (`harden`) **[S]**

## Key Verification File

- [ ] Create `src/PHP/Frontend/IndexNowKeyFile.php` with rewrite rule for `^{api-key}\.txt$` serving plain text key (`wp-plugin-development`) **[M]**
- [ ] Register hooks in `Plugin.php` outside `is_admin()` block (`wp-plugin-development`) **[S]**
- [ ] Flush rewrite rules on activation for key file route in `seo-maestro.php` (`wp-plugin-development`) **[S]**

## REST API

- [ ] Create `src/PHP/REST/InstantIndexingController.php` with all 5 endpoints (`wp-rest-api`) **[L]**
- [ ] `POST /instant-indexing/submit` - accept `{ urls: string[] }`, validate, call IndexNowService, return per-URL results (`wp-rest-api`) **[M]**
- [ ] `GET /instant-indexing/history` - accept filter (all/manual/auto), page, per_page params (`wp-rest-api`) **[M]**
- [ ] `POST /instant-indexing/clear-history` - call service, return success (`wp-rest-api`) **[S]**
- [ ] `POST /instant-indexing/regenerate-key` - call service, return new key (`wp-rest-api`) **[S]**
- [ ] `GET /instant-indexing/check-key` - call service, return status and URL (`wp-rest-api`) **[S]**
- [ ] Register controller in `Plugin.php` REST routes (`wp-plugin-development`) **[S]**

## Auto-Submit on Publish/Update/Delete

- [ ] Hook `transition_post_status` in `Plugin.php` for auto-submit (`wp-plugin-development`) **[M]**
- [ ] Check if post type is in `auto_submit_post_types` setting (`wp-plugin-development`) **[S]**
- [ ] On publish/update: queue URL for submission via transient batch (debounce 30s) (`wp-plugin-development`) **[M]**
- [ ] On unpublish/delete: submit URL for removal notification (`wp-plugin-development`) **[S]**
- [ ] Process batched URLs via `wp_schedule_single_event` callback (`wp-plugin-development`) **[M]**
- [ ] Log each auto-submission with source='auto' (`wp-plugin-development`) **[S]**

## Vue Frontend

- [ ] Create `assets/js/entries/instant-indexing.js` - mount with Pinia + Antd + design-system.css (`wp-plugin-development`) **[S]**
- [ ] Create `assets/js/pages/InstantIndexing.vue` with left-sidebar tab layout matching screenshots (`frontend-design`) **[L]**
- [ ] **Submit URLs tab:** heading + subtitle + textarea (placeholder: site URL) + "Submit URLs" button + results display with per-URL status badges (`frontend-design`) **[M]**
- [ ] **Settings tab:** auto-submit post types multiselect with Select/Deselect All toggle, API Key display with Change Key button, Key Location URL with Check Key button, descriptions matching screenshots (`frontend-design`) **[L]**
- [ ] **History tab:** filter tabs (All | Manual | Auto), Clear History button, a-table with Time/URL/Response columns, relative timestamps, response code color badges (`frontend-design`) **[L]**
- [ ] **Response Code Help:** dropdown or popover showing all 6 status codes (200/202/400/403/422/429) with messages and reasons matching screenshot (`frontend-design`) **[M]**
- [ ] Footer: "Reset Options" secondary button + "Save Changes" primary button on Settings tab (`frontend-design`) **[S]**
- [ ] Use design system CSS classes throughout (`.seo-card`, `.seo-flex-between`, score badges for response codes) (`frontend-design`) **[S]**
- [ ] Add loading states on submit, history fetch, key check (`harden`) **[S]**
- [ ] Add error states with retry on API failures (`harden`) **[S]**
- [ ] Add empty state on History tab when no submissions exist (`harden`) **[S]**

## Verification

- [ ] Test: submit a URL manually, verify it appears in history with response code (`wp-plugin-development`) **[M]**
- [ ] Test: publish a post with auto-submit enabled, verify auto-submission logged (`wp-plugin-development`) **[M]**
- [ ] Test: visit `/{api-key}.txt` and verify plain text key returned (`wp-plugin-development`) **[S]**
- [ ] Test: click "Check Key" and verify success response (`wp-plugin-development`) **[S]**
- [ ] Test: regenerate key and verify new key displayed and old key file 404s (`wp-plugin-development`) **[S]**
- [ ] Test: clear history and verify table is empty (`wp-plugin-development`) **[S]**
- [ ] Test: filter history by Manual/Auto and verify correct filtering (`wp-plugin-development`) **[S]**
- [ ] Verify 0 JS errors on the page via browser console (`wp-plugin-development`) **[S]**
