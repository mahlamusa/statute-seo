# 046 — Google Search Console Integration

> **Priority:** P1
> **Effort:** Hard | **Est.:** 7–10 days
> **Status:** Not started

---

## 1. Problem

Statute SEO has no Google Search Console (GSC) integration. Users must leave the WordPress dashboard to check search performance data. Competitors offer varying levels of GSC integration — Statute needs a basic free-tier dashboard showing key metrics directly in wp-admin.

## 2. Goals

- Connect to Google Search Console via OAuth 2.0 (using the Statute Connect proxy).
- Display a "Search Performance" dashboard card with: clicks, impressions, CTR, average position.
- Show top queries and top pages tables for configurable date ranges.
- Store cached metrics in the local DB to avoid rate limits and provide fast loading.
- Provide index coverage summary (pages indexed, pages with errors).

## 3. Non-Goals

- Full GSC feature parity (that's the standalone GSC in Google's interface).
- Submitting URLs for indexing (handled by existing Instant Indexing module).
- Advanced analytics correlations (Pro feature).
- Google Analytics integration (separate spec or Pro).

## 4. User Stories

| # | As a... | I want to... | So that... |
|---|---------|--------------|------------|
| US1 | Site admin | Connect my Google Search Console with one click | I don't need to manage API credentials |
| US2 | Site admin | See my clicks and impressions trend on the dashboard | I track organic traffic without leaving WP |
| US3 | Content author | See which queries bring traffic to my pages | I can optimize content for those queries |
| US4 | Site admin | See which pages are not indexed | I can fix crawl/index issues |
| US5 | Site admin | Disconnect GSC at any time | I maintain control over data access |

## 5. Functional Requirements

### 5.1 Authentication
- **FR-1:** OAuth 2.0 via Statute Connect proxy (no client-side API keys needed).
- **FR-2:** "Connect" button opens OAuth consent screen, handles callback, stores encrypted refresh token.
- **FR-3:** Refresh token stored in `statute_seo_gsc_credentials` option, encrypted with `wp_salt()`.
- **FR-4:** Access tokens are refreshed automatically on expiry (typically 1 hour).
- **FR-5:** "Disconnect" button revokes token and clears all stored GSC data.
- **FR-6:** Connection status shown clearly: connected site URL, connected account email.

### 5.2 Property Selection
- **FR-7:** After OAuth, list available GSC properties (URL and Domain types).
- **FR-8:** User selects which property to monitor (auto-detect site URL match if possible).
- **FR-9:** Selected property stored in settings and used for all API calls.

### 5.3 Search Performance Dashboard
- **FR-10:** Dashboard card showing: Total clicks, Total impressions, Avg CTR, Avg position — for selected date range.
- **FR-11:** Date range presets: Last 7 days, Last 28 days, Last 3 months, Last 6 months.
- **FR-12:** Sparkline charts for clicks and impressions trends.
- **FR-13:** Top 10 queries table: query, clicks, impressions, CTR, position.
- **FR-14:** Top 10 pages table: page URL, clicks, impressions, CTR, position.

### 5.4 Index Coverage
- **FR-15:** Summary card: total pages indexed, pages with errors, pages with warnings, excluded pages.
- **FR-16:** List of pages with indexing errors (top 10 by severity).

### 5.5 Caching
- **FR-17:** Cache GSC data locally for 12 hours (search performance) and 24 hours (index coverage).
- **FR-18:** Force-refresh button to bypass cache.
- **FR-19:** Data stored in custom table `{prefix}statute_seo_gsc_cache` or transients.

### 5.6 Background Sync
- **FR-20:** Daily Action Scheduler job refreshes cached data automatically.
- **FR-21:** Job only runs if GSC is connected and property is selected.

## 6. API Scopes Required

```
https://www.googleapis.com/auth/webmasters.readonly
```

Read-only access — no write operations to GSC.

## 7. Security

- OAuth tokens encrypted at rest using `wp_salt('auth')`.
- All API calls go through Statute Connect proxy — no direct API key exposure.
- Only users with `statute_seo_settings` can connect/disconnect or view GSC data.
- Refresh tokens are revoked on disconnect.
- No GSC data is sent externally — all cached locally.
