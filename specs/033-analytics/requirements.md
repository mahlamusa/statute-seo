# 033 - Analytics Module

**Priority:** P1 (High - Complex)
**Depends on:** None
**Blocks:** None

---

## Problem Statement

The Analytics module is registered but not implemented. Users need to connect Google Search Console and Google Analytics to view SEO metrics directly in WordPress admin.

---

## Requirements

### R1: Module Enable/Disable

- Check `ModuleRegistry::is_enabled('analytics')` before loading analytics features
- When disabled, no analytics connection or data display
- When enabled, show analytics settings and dashboard widgets

### R2: Google OAuth Integration

- Implement OAuth 2.0 flow for Google APIs
- Required scopes:
  - `https://www.googleapis.com/auth/webmasters.readonly` (Search Console)
  - `https://www.googleapis.com/auth/analytics.readonly` (Analytics)
- OAuth flow:
  1. User clicks "Connect Google Account"
  2. Redirect to Google consent screen
  3. Callback to plugin with auth code
  4. Exchange code for access/refresh tokens
  5. Store tokens securely (encrypted in options)
- Token refresh: Automatically refresh expired access tokens

### R3: Settings - API Credentials

- Add settings for Google OAuth:
  - `client_id` (text, required)
  - `client_secret` (password, required)
  - `redirect_uri` (text, auto-generated, readonly)
- Instructions for creating Google Cloud project and OAuth credentials
- Link to Google Cloud Console

### R4: Settings - Property Selection

- After OAuth connection:
  - Fetch list of Search Console properties
  - Fetch list of Analytics properties/views
  - User selects which property to use
- Settings:
  - `search_console_property` (select from available sites)
  - `analytics_property` (select from GA4 properties)
  - `analytics_view` (select from Universal Analytics views, if applicable)

### R5: Search Console Data

- API: Google Search Console API
- Fetch and cache data:
  - Search impressions
  - Clicks
  - Average position
  - CTR
- Time ranges: 7 days, 28 days, 3 months, 12 months
- Data views:
  - Overview graph (impressions/clicks over time)
  - Top queries table
  - Top pages table
  - Country breakdown
  - Device breakdown

### R6: Google Analytics Data

- API: Google Analytics Data API (GA4)
- Fetch and cache data:
  - Sessions
  - Users
  - Pageviews
  - Bounce rate
  - Average session duration
- Data views:
  - Traffic overview graph
  - Top landing pages
  - Traffic sources
  - Device categories

### R7: Dashboard Widget - SEO Overview

- Add to SEO Maestro dashboard:
  - Search Console summary card:
    - Impressions (with trend)
    - Clicks (with trend)
    - Average position (with trend)
    - CTR
  - Top 5 queries (with clicks/impressions)
  - Top 5 pages (with clicks/impressions)
- Date range selector (7d, 28d, 3m)
- "View Full Report" link

### R8: Admin Page - Analytics

- Add submenu: SEO Maestro > Analytics
- Full analytics dashboard:
  - Search Console tab
    - Performance graph
    - Queries table (sortable, filterable)
    - Pages table
    - Countries table
    - Devices table
  - Analytics tab
    - Traffic graph
    - Landing pages
    - Sources
  - Compare tab
    - Compare two date ranges
    - Show percentage changes

### R9: REST API Endpoints

- `GET /analytics/search-console` - Get Search Console data
- `GET /analytics/analytics` - Get Analytics data
- `POST /analytics/connect` - Initiate OAuth flow
- `GET /analytics/status` - Check connection status
- `DELETE /analytics/disconnect` - Revoke tokens and disconnect
- All require `manage_options` capability

### R10: Caching

- Cache API responses in transients:
  - Search Console data: 12 hours
  - Analytics data: 4 hours
- Force refresh button in UI
- Clear cache on settings change

### R11: Per-Post Analytics

- Add analytics column to post list:
  - Impressions
  - Clicks
  - Position
- Show in SEO meta box:
  - Performance metrics for this post
  - Queries leading to this post
- Requires Search Console connection

### R12: Error Handling

- Handle API errors gracefully:
  - Quota exceeded
  - Invalid credentials
  - Rate limiting
- Show user-friendly error messages
- Log errors for debugging

---

## Settings Schema

```php
'analytics' => [
    'label' => 'Analytics',
    'fields' => [
        'google_client_id' => [
            'label' => 'Google Client ID',
            'type' => 'string',
            'default' => '',
        ],
        'google_client_secret' => [
            'label' => 'Google Client Secret',
            'type' => 'password',
            'default' => '',
        ],
        'search_console_property' => [
            'label' => 'Search Console Property',
            'type' => 'select',
            'default' => '',
            'options' => [], // Populated after OAuth
        ],
        'analytics_property' => [
            'label' => 'Analytics Property',
            'type' => 'select',
            'default' => '',
            'options' => [], // Populated after OAuth
        ],
        'cache_duration' => [
            'label' => 'Cache duration (hours)',
            'type' => 'integer',
            'default' => 12,
        ],
    ],
],
```

---

## Acceptance Criteria

1. OAuth flow successfully connects Google account
2. Access/refresh tokens are stored securely
3. Search Console data displays in dashboard widget
4. Analytics data displays in analytics page
5. Property selection shows available properties
6. Caching prevents excessive API calls
7. Per-post analytics show in post list
8. Error messages are user-friendly
9. Disconnect revokes tokens properly
10. Data is accurate and matches Google interfaces

---

## Implementation Notes

- Reference: Rank Math `includes/modules/analytics/` directory
- Google API Client Library: `google/apiclient` Composer package
- Search Console API: https://developers.google.com/webmaster-tools/search-console-api-original
- Analytics Data API: https://developers.google.com/analytics/devguides/reporting/data/v1
- OAuth redirect URI: `admin.php?page=seo-maestro-settings&analytics_callback=1`
- Store tokens in: `get_option('seo_maestro_analytics_tokens')`
- Encrypt tokens using `wp_encrypt()` if available
- Consider using WordPress.com OAuth as alternative (simpler setup)
