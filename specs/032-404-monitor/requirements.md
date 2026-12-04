# 032 - 404 Monitor Module

**Priority:** P2 (Medium)
**Depends on:** None
**Blocks:** None

---

## Problem Statement

The 404 Monitor module is registered but not implemented. Users need to track 404 errors on their site to identify broken links and redirect them appropriately.

---

## Requirements

### R1: Module Enable/Disable

- Check `ModuleRegistry::is_enabled('404-monitor')` before activating monitor
- When disabled, no 404 logging occurs
- When enabled, log 404 errors to database

### R2: Database Table

- Create table on module activation: `{prefix}_seo_maestro_404_logs`
  - `id` (bigint, auto increment, primary key)
  - `uri` (varchar 255, indexed) - Request URI
  - `hits` (int, default 1) - Number of times hit
  - `status` (enum: active, redirected, ignored) - Log status
  - `redirect_to` (varchar 2048, nullable) - Redirect target URL
  - `redirect_type` (int, nullable) - HTTP status code (301, 302)
  - `created_at` (datetime)
  - `updated_at` (datetime)
- Drop table on plugin uninstall (not on module disable)

### R3: 404 Capture

- Hook on `get_header` or `wp` action
- Check `is_404()` before logging
- Exclude certain patterns:
  - `/wp-admin/`, `/wp-includes/`, `/wp-content/`
  - `/favicon.ico`
  - `/robots.txt`
  - `.php`, `.css`, `.js` direct requests
  - Query parameters (optional, configurable)
- Log mode:
  - **Simple**: Log URI and hit count only (default)
  - **Advanced**: Log full details (referer, user agent, timestamp per hit)

### R4: Admin Page - 404 Monitor

- Add submenu page: SEO Maestro > 404 Monitor
- URL: `admin.php?page=seo-maestro-404-monitor`
- Vue app mount point: `seo-maestro-404-monitor`

### R5: Admin UI - Log List

- Table columns:
  - URI (clickable to view)
  - Hits
  - Status (active/redirected/ignored)
  - Redirect To (if redirected)
  - Created
  - Last Hit
- Filters:
  - Status: All / Active / Redirected / Ignored
  - Date range
  - Search by URI
- Bulk actions:
  - Redirect (opens modal)
  - Ignore
  - Delete
- Per-row actions:
  - Redirect
  - Ignore
  - Delete

### R6: Redirect Modal

- When clicking "Redirect" on a log entry:
  - Modal with:
    - From URI (readonly, pre-filled)
    - To URL (text input)
    - Redirect Type (select: 301 Permanent, 302 Temporary)
  - Save creates redirect AND marks log as redirected
  - After redirect: 404 page redirects to target

### R7: REST API Endpoints

- `GET /404-monitor/logs` - List logs with pagination/filters
- `POST /404-monitor/redirect` - Create redirect from log entry
- `POST /404-monitor/ignore` - Mark log as ignored
- `DELETE /404-monitor/logs/{id}` - Delete single log
- `POST /404-monitor/bulk` - Bulk actions (redirect/ignore/delete)
- `DELETE /404-monitor/logs` - Clear all logs
- All require `manage_options` capability

### R8: Settings

- Add 404 Monitor settings section:
  - `monitor_mode` (select: Simple, Advanced)
  - `ignore_query_params` (boolean, default: true)
  - `exclude_patterns` (textarea: one pattern per line)
  - `log_limit` (int, default: 1000) - Auto-delete oldest when exceeded
  - `auto_redirect` (boolean, default: false) - Auto-redirect common patterns

### R9: Dashboard Widget

- Show 404 stats in SEO Maestro dashboard:
  - Total 404s logged
  - Active (unaddressed) count
  - Top 5 URIs by hits
- Link to full 404 Monitor page

### R10: Redirect Execution

- When redirect is set, execute on frontend:
  - Hook `template_redirect` or `init`
  - Check if current URI matches a redirected log entry
  - If match, perform redirect with configured status code
- Cache redirects in transient for performance

### R11: Integration with Redirections Module

- If redirections module enabled, create proper redirect entry
- 404 monitor redirect UI can create redirections module entries
- Avoid duplication between modules

---

## Settings Schema

```php
'404_monitor' => [
    'label' => '404 Monitor',
    'fields' => [
        'mode' => [
            'label' => 'Log mode',
            'type' => 'select',
            'default' => 'simple',
            'options' => [
                ['value' => 'simple', 'label' => 'Simple (URI only)'],
                ['value' => 'advanced', 'label' => 'Advanced (full details)'],
            ],
        ],
        'ignore_query_params' => [
            'label' => 'Ignore query parameters',
            'type' => 'boolean',
            'default' => true,
        ],
        'exclude_patterns' => [
            'label' => 'Exclude patterns',
            'type' => 'textarea',
            'default' => "/wp-admin/\n/wp-includes/\n/favicon.ico",
        ],
        'log_limit' => [
            'label' => 'Maximum log entries',
            'type' => 'integer',
            'default' => 1000,
        ],
    ],
],
```

---

## Acceptance Criteria

1. When module is disabled, no 404 logging occurs
2. Database table is created on module activation
3. 404 errors are logged with correct URI and hit count
4. Admin page shows paginated list of 404 logs
5. Redirect modal creates working redirect
6. Redirected URIs actually redirect on frontend
7. Bulk actions work correctly
8. Dashboard widget shows 404 stats
9. Excluded patterns are not logged
10. Log limit is enforced (oldest deleted)

---

## Implementation Notes

- Reference: Rank Math `includes/modules/404-monitor/class-monitor.php`
- Hook: `get_header` or `wp` for 404 detection
- Use `$wp_query->is_404()` for detection
- URI: `untrailingslashit($_SERVER['REQUEST_URI'])`
- Cache redirects in transient: `seo_maestro_redirects_cache`
- Clear cache when redirect is added/modified/deleted
- Consider performance: batch insert for high-traffic sites
