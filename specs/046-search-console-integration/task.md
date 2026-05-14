# 046 — Google Search Console Integration — Task Breakdown

## Phase 1: OAuth & Token Management (Day 1–2)

- [ ] **T1.1** Create `src/PHP/Services/TokenEncryption.php`
  - [ ] `encrypt()` — AES-256-CBC with `wp_salt('auth')` derived key
  - [ ] `decrypt()` — reverse operation
  - [ ] Unit-testable standalone class

- [ ] **T1.2** Implement OAuth flow endpoints in `GscController.php`
  - [ ] `GET /gsc/auth-url` — calls Statute Connect for consent URL
  - [ ] `POST /gsc/callback` — exchanges session token for refresh token
  - [ ] Store encrypted refresh token in `statute_seo_gsc_credentials` option

- [ ] **T1.3** Implement disconnect
  - [ ] `DELETE /gsc/disconnect` — revokes token via Connect, clears local data
  - [ ] Delete `statute_seo_gsc_credentials`, `statute_seo_gsc_property`, clear cache table

- [ ] **T1.4** Implement connection status
  - [ ] `GET /gsc/status` — returns connected bool, site URL, account email
  - [ ] Decrypt token, validate it's still present

### ✅ Acceptance Checklist — Phase 1
- [ ] "Connect" flow opens Google consent screen via proxy
- [ ] Successful OAuth stores encrypted refresh token in `wp_options`
- [ ] `/gsc/status` correctly reports connected state
- [ ] "Disconnect" clears all tokens and cached data
- [ ] Encrypted tokens cannot be read without the correct `wp_salt`

---

## Phase 2: Property Selection & API Client (Day 2–3)

- [ ] **T2.1** Create `src/PHP/Services/GscService.php`
  - [ ] Constructor initializes `CloudApiClient`
  - [ ] `api_call()` proxies requests through Statute Connect

- [ ] **T2.2** Implement property listing
  - [ ] `list_properties()` — calls Connect `/gsc/proxy` for `webmasters.sites.list`
  - [ ] Returns array of `[siteUrl, permissionLevel]`

- [ ] **T2.3** Implement property selection
  - [ ] `select_property()` — stores selected property URL
  - [ ] Auto-detect: if a property matches the WP site URL, pre-select it

- [ ] **T2.4** Implement `GET /gsc/properties` and `POST /gsc/property` endpoints

### ✅ Acceptance Checklist — Phase 2
- [ ] After connection, available GSC properties are listed
- [ ] User can select a property
- [ ] Auto-detection correctly identifies matching site URL
- [ ] Selected property persists across page reloads

---

## Phase 3: Search Performance Data (Day 3–5)

- [ ] **T3.1** Create `src/PHP/Database/GscCacheTable.php`
  - [ ] Table with `cache_key`, `data` (JSON), `expires_at`

- [ ] **T3.2** Implement search performance queries in `GscService`
  - [ ] `get_search_performance()` — calls Search Analytics API
  - [ ] Parameters: date range, dimension (query/page/date)
  - [ ] Cache results for 12 hours

- [ ] **T3.3** Implement index coverage queries
  - [ ] `get_index_coverage()` — calls URL Inspection API (or proxy summary)
  - [ ] Cache results for 24 hours

- [ ] **T3.4** Implement cache logic
  - [ ] Check cache by key before API call
  - [ ] Store results with TTL
  - [ ] `refresh_cache()` bypasses cache and re-fetches all data

- [ ] **T3.5** Implement REST endpoints
  - [ ] `GET /gsc/performance?start_date=...&end_date=...&dimension=query`
  - [ ] `GET /gsc/coverage`
  - [ ] `POST /gsc/refresh`

### ✅ Acceptance Checklist — Phase 3
- [ ] Performance endpoint returns clicks, impressions, CTR, position
- [ ] Data is cached and subsequent calls are fast (< 100ms)
- [ ] Force refresh fetches fresh data from Google
- [ ] Cache expires after configured hours
- [ ] Index coverage shows indexed/error/warning/excluded counts

---

## Phase 4: Background Sync Job (Day 5)

- [ ] **T4.1** Create `src/PHP/Jobs/GscSyncJob.php`
  - [ ] Check connection status before proceeding
  - [ ] Refresh search performance cache for last 28 days
  - [ ] Refresh index coverage cache

- [ ] **T4.2** Schedule daily action when GSC is connected
  - [ ] `as_schedule_recurring_action('statute_seo_gsc_sync', [], 86400)`
  - [ ] Unschedule on disconnect

- [ ] **T4.3** Register in `Plugin.php`

### ✅ Acceptance Checklist — Phase 4
- [ ] Daily sync job runs and refreshes cached data
- [ ] Job skips gracefully when GSC is not connected
- [ ] Connecting GSC schedules the sync job
- [ ] Disconnecting GSC unschedules the sync job

---

## Phase 5: Dashboard UI (Day 5–8)

- [ ] **T5.1** Create Vue page: "Search Console"
  - [ ] Register admin menu item under Statute SEO
  - [ ] Three state views: not connected, no property, connected

- [ ] **T5.2** Build connection UI
  - [ ] "Connect" button with explanation text
  - [ ] Connected state: show site URL, account email, "Disconnect" button

- [ ] **T5.3** Build property selection UI
  - [ ] Dropdown of available properties
  - [ ] "Confirm" button

- [ ] **T5.4** Build summary cards
  - [ ] Clicks, Impressions, CTR, Position cards
  - [ ] Trend arrows showing change vs previous period
  - [ ] Date range selector (7d, 28d, 3mo, 6mo)

- [ ] **T5.5** Build sparkline charts
  - [ ] Inline SVG sparklines for clicks and impressions over time
  - [ ] No external chart library

- [ ] **T5.6** Build Top Queries table
  - [ ] Columns: query, clicks, impressions, CTR, position
  - [ ] Sortable by any column
  - [ ] Top 10 by default, expandable

- [ ] **T5.7** Build Top Pages table
  - [ ] Same columns as queries
  - [ ] Links to edit page in WP

- [ ] **T5.8** Build Index Coverage card
  - [ ] Indexed / Error / Warning / Excluded counts
  - [ ] Error list with page URL and error type

### ✅ Acceptance Checklist — Phase 5
- [ ] "Search Console" menu item appears under Statute SEO
- [ ] Not-connected state shows clear connect CTA
- [ ] Connected state shows correct summary metrics
- [ ] Date range selector updates all data
- [ ] Tables are sortable and show correct data
- [ ] Sparklines render correctly
- [ ] All UI states handle loading and error states gracefully

---

## Phase 6: Testing (Day 8–10)

- [ ] **T6.1** Unit tests for token encryption/decryption
- [ ] **T6.2** Unit tests for cache hit/miss/expiry
- [ ] **T6.3** Integration tests with mocked Connect proxy responses
- [ ] **T6.4** Manual test: full OAuth → dashboard → disconnect flow
- [ ] **T6.5** Manual test: verify data matches Google Search Console web UI

### ✅ Acceptance Checklist — Phase 6
- [ ] All unit/integration tests pass
- [ ] OAuth flow works end-to-end
- [ ] Dashboard data matches GSC web interface (within caching delay)
- [ ] Disconnect fully cleans up all stored data
