# 034 - Redirections Module

**Priority:** P1 (High - Complex)
**Depends on:** None
**Blocks:** None

---

## Problem Statement

The Redirections module is registered but not implemented. Users need to manage URL redirects for SEO, site migrations, and broken link fixes without editing .htaccess manually.

---

## Requirements

### R1: Module Enable/Disable

- Check `ModuleRegistry::is_enabled('redirections')` before activating redirections
- When disabled, no redirects are processed or managed
- When enabled, load redirections system and process URLs

### R2: Database Table

- Create table on module activation: `{prefix}_seo_maestro_redirections`
  - `id` (bigint, auto increment, primary key)
  - `source_url` (varchar 2048, indexed) - URL pattern to match
  - `source_regex` (boolean, default false) - Whether source is regex
  - `target_url` (varchar 2048) - Redirect destination
  - `header_code` (int, default 301) - HTTP status code
  - `status` (enum: active, inactive, trashed)
  - `position` (int, default 0) - Order of evaluation
  - `hits` (int, default 0) - Number of times matched
  - `created_at` (datetime)
  - `updated_at` (datetime)
  - `last_accessed` (datetime, nullable)
- Indexes: `source_url`, `status`, `position`
- Drop table on plugin uninstall

### R3: Admin Page - Redirections

- Add submenu page: SEO Maestro > Redirections
- URL: `admin.php?page=seo-maestro-redirections`
- Vue app mount point: `seo-maestro-redirections`
- Only show when module is enabled

### R4: Admin UI - Redirection List

- Table columns:
  - Source URL
  - Target URL
  - Type (301, 302, 307, 410, 451)
  - Hits
  - Last Accessed
  - Status (active/inactive)
- Filters:
  - Status: All / Active / Inactive / Trashed
  - HTTP Code: 301 / 302 / 307 / 410 / 451
  - Search by source/target URL
- Bulk actions:
  - Activate
  - Deactivate
  - Delete
  - Export
- Per-row actions:
  - Edit
  - Deactivate/Activate
  - Delete
  - View Hits

### R5: Add/Edit Redirect Modal

- Form fields:
  - Source URL (text, required)
    - Placeholder: `/old-page/` or regex pattern
    - Validation: Must start with /
  - Target URL (text, required for 301/302/307)
    - Placeholder: `https://example.com/new-page/`
    - Validation: Valid URL
  - Redirect Type (select, required)
    - 301 Moved Permanently (default)
    - 302 Found (Temporary)
    - 307 Temporary Redirect
    - 410 Gone (no target needed)
    - 451 Unavailable For Legal Reasons (no target needed)
  - Regex (checkbox)
    - When checked, source URL is treated as regex
    - Show regex syntax help
  - Position (number)
    - Order in which redirects are evaluated
    - Lower numbers = higher priority
- Save creates/updates redirect entry

### R6: REST API Endpoints

- `GET /redirections` - List redirects with pagination/filters
- `POST /redirections` - Create new redirect
- `PUT /redirections/{id}` - Update redirect
- `DELETE /redirections/{id}` - Delete redirect
- `POST /redirections/bulk` - Bulk actions (activate/deactivate/delete)
- `GET /redirections/{id}/hits` - Get hit log for redirect
- `POST /redirections/import` - Import redirects from CSV/JSON
- `GET /redirections/export` - Export redirects as CSV/JSON
- All require `manage_options` capability

### R7: Redirect Processing

- Hook `init` or `template_redirect` for URL matching
- Process flow:
  1. Get current request URI
  2. Query active redirects ordered by position
  3. For each redirect:
     - If regex: `preg_match($source, $uri)`
     - If exact: `$source === $uri`
  4. On match:
     - Increment hit count
     - Update last_accessed
     - Perform redirect with configured status code
- Cache matched redirects in transient for performance
- Clear cache on redirect add/edit/delete

### R8: Regex Support

- Common regex patterns:
  - `/old-blog/(.*)` → `/blog/$1`
  - `/category/(.*)/page/(\d+)` → `/category/$1/page/$2`
- Sanitize regex patterns
- Validate regex syntax before saving
- Show error for invalid regex

### R9: Import/Export

- **Import**:
  - CSV format: `source_url,target_url,header_code,regex`
  - JSON format: Array of redirect objects
  - Validate each row before import
  - Skip duplicates or update existing
- **Export**:
  - Export all or filtered
  - CSV/JSON format options
  - Compatible with .htaccess format option

### R10: .htaccess Integration (Optional)

- Option to write redirects to .htaccess for performance
- Only for Apache servers with writeable .htaccess
- Sync plugin redirects with .htaccess file
- Backup .htaccess before modification

### R11: Hit Logging

- Log each redirect hit:
  - `redirect_id`
  - `ip` (hashed for privacy)
  - `user_agent`
  - `referer`
  - `timestamp`
- Store in separate table: `{prefix}_seo_maestro_redirect_hits`
- Auto-prune logs older than 30 days
- Show hits in redirect detail view

### R12: URL Change Auto-Redirect

- When post slug changes:
  - Auto-create redirect from old URL to new URL
  - Setting: `auto_redirect_slug_changes` (boolean, default: true)
- When post is deleted:
  - Option to create 410 Gone redirect
  - Setting: `auto_redirect_deleted` (boolean, default: false)

### R13: 404 Monitor Integration

- If 404 Monitor module enabled:
  - "Create Redirect" action on 404 log entries
  - Pre-fill source URL from 404 log
- Cross-module integration

---

## Settings Schema

```php
'redirections' => [
    'label' => 'Redirections',
    'fields' => [
        'auto_redirect_slug_changes' => [
            'label' => 'Auto-redirect slug changes',
            'type' => 'boolean',
            'default' => true,
        ],
        'auto_redirect_deleted' => [
            'label' => 'Create 410 for deleted posts',
            'type' => 'boolean',
            'default' => false,
        ],
        'log_hits' => [
            'label' => 'Log redirect hits',
            'type' => 'boolean',
            'default' => true,
        ],
        'log_retention_days' => [
            'label' => 'Log retention (days)',
            'type' => 'integer',
            'default' => 30,
        ],
        'cache_redirects' => [
            'label' => 'Cache redirect matches',
            'type' => 'boolean',
            'default' => true,
        ],
    ],
],
```

---

## Acceptance Criteria

1. When module is disabled, no redirects are processed
2. Database table is created on module activation
3. Exact match redirects work correctly
4. Regex redirects work with capture groups
5. 301/302/307/410/451 status codes work correctly
6. Admin page shows paginated list with filters
7. Import CSV creates multiple redirects
8. Export generates valid CSV/JSON
9. Hit counter increments on each match
10. Slug change auto-creates redirect
11. 404 Monitor integration works

---

## Implementation Notes

- Reference: Rank Math `includes/modules/redirections/` directory
- Reference: Redirection plugin by John Godley
- Performance: Cache redirect rules in transient
- Use `wp_redirect($url, $status)` for redirects
- Exit after `wp_redirect()` to prevent further processing
- Regex: Use `preg_match()` with delimiters
- Consider caching: Store all active redirects in object cache
- Test with various URL encodings (%20, etc.)
- Handle query strings: Include or strip from matching
- Support trailing slash variations
