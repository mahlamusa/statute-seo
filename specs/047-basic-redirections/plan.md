# 047 — Basic Redirections — Architecture Plan

## 1. Technical Decisions

| Decision | Choice | Rationale |
|----------|--------|-----------|
| Storage | Custom DB table `{prefix}statute_seo_redirections` | Need indexes, hit counts, fast lookups by URL |
| Matching | Exact match only (free); regex gated by Pro | Keeps free tier simple and performant |
| Hook point | `template_redirect` at priority 1 | Before WordPress processes the request |
| Caching | Object cache / transient for active redirect map | Avoid DB query on every page load |
| Hit logging | Separate `{prefix}statute_seo_redirect_hits` table | Lightweight per-hit rows, auto-prunable |
| UI | Dedicated admin page (Vue) | Too complex for settings; needs CRUD table |

## 2. File Changes

### 2.1 New Files

#### `src/PHP/Database/RedirectionsTable.php`

```sql
CREATE TABLE {prefix}statute_seo_redirections (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    source_url VARCHAR(2048) NOT NULL,
    source_regex TINYINT(1) DEFAULT 0,
    target_url VARCHAR(2048) DEFAULT NULL,
    header_code SMALLINT DEFAULT 301,
    status ENUM('active', 'inactive', 'trashed') DEFAULT 'active',
    position INT DEFAULT 0,
    hits INT DEFAULT 0,
    created_at DATETIME NOT NULL,
    updated_at DATETIME NOT NULL,
    last_accessed DATETIME DEFAULT NULL,
    INDEX idx_source (source_url(191)),
    INDEX idx_status (status),
    INDEX idx_position (position)
) {charset_collate};
```

#### `src/PHP/Database/RedirectHitsTable.php`

```sql
CREATE TABLE {prefix}statute_seo_redirect_hits (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    redirect_id BIGINT UNSIGNED NOT NULL,
    ip_hash VARCHAR(64) NOT NULL,
    user_agent VARCHAR(500) DEFAULT NULL,
    referer VARCHAR(2048) DEFAULT NULL,
    created_at DATETIME NOT NULL,
    INDEX idx_redirect (redirect_id),
    INDEX idx_created (created_at)
) {charset_collate};
```

#### `src/PHP/Services/RedirectionService.php`

Core service:

```php
class RedirectionService {
    // CRUD
    public function create( array $data ): int { ... }
    public function update( int $id, array $data ): bool { ... }
    public function delete( int $id ): bool { ... }
    public function get( int $id ): ?object { ... }
    public function list( array $filters = [], int $page = 1, int $per_page = 20 ): array { ... }

    // Matching
    public function find_match( string $uri ): ?object { ... }
    public function process_redirect(): void { ... }

    // Cache
    public function get_cached_redirects(): array { ... }
    public function clear_cache(): void { ... }

    // Auto-redirect
    public function on_slug_change( int $post_id, string $old_slug, string $new_slug ): void { ... }

    // Hits
    public function log_hit( int $redirect_id, string $ip, string $ua, string $referer ): void { ... }
    public function get_hits( int $redirect_id, int $page = 1, int $per_page = 20 ): array { ... }
    public function prune_hits( int $days = 30 ): int { ... }
}
```

**Redirect processing flow (on every frontend request):**

```php
public function process_redirect(): void {
    if ( is_admin() ) return;

    $uri = $this->get_request_uri();
    $redirects = $this->get_cached_redirects();

    foreach ( $redirects as $redirect ) {
        if ( $this->matches( $redirect, $uri ) ) {
            $this->log_hit( $redirect->id, ... );
            $this->increment_hits( $redirect->id );

            if ( in_array( $redirect->header_code, [410, 451], true ) ) {
                status_header( $redirect->header_code );
                exit;
            }

            wp_redirect( $redirect->target_url, $redirect->header_code );
            exit;
        }
    }
}
```

**Cached redirects:** On first request, query all active redirects ordered by position and cache as a serialized array in a transient (TTL: 1 hour). Clear on any CRUD operation.

**Slug change auto-redirect:**

```php
// Hook: 'post_updated', priority 10, 3 args
public function on_slug_change( int $post_id, WP_Post $post_after, WP_Post $post_before ): void {
    if ( $post_after->post_name === $post_before->post_name ) return;
    if ( ! Settings::get( 'redirections', 'auto_redirect_slug_changes', true ) ) return;

    $old_url = '/' . $post_before->post_name . '/';
    $new_url = get_permalink( $post_id );

    // Don't create duplicate
    if ( $this->exists( $old_url ) ) return;

    $this->create([
        'source_url'  => $old_url,
        'target_url'  => $new_url,
        'header_code' => 301,
        'status'      => 'active',
    ]);
}
```

#### `src/PHP/REST/RedirectionsController.php`

| Method | Route | Purpose |
|--------|-------|---------|
| `GET` | `/redirections` | List with pagination + filters |
| `POST` | `/redirections` | Create redirect |
| `PUT` | `/redirections/{id}` | Update redirect |
| `DELETE` | `/redirections/{id}` | Delete redirect |
| `POST` | `/redirections/bulk` | Bulk activate/deactivate/delete |
| `GET` | `/redirections/{id}/hits` | Hit log for redirect |
| `POST` | `/redirections/import` | Import JSON |
| `GET` | `/redirections/export` | Export JSON |

#### `src/PHP/Jobs/RedirectHitsPruneJob.php`

Daily Action Scheduler job to prune old hit log entries:
```php
$service->prune_hits( Settings::get('redirections', 'log_retention_days', 30) );
```

### 2.2 Frontend (Vue)

#### New admin page: Redirections

Components:
- `RedirectionsPage.vue` — main page with table and actions
- `RedirectForm.vue` — modal for create/edit
- `RedirectHitsModal.vue` — hits log viewer
- `ImportExportPanel.vue` — JSON import/export section

Table columns: Source URL, Target URL, Type (badge), Hits, Last Accessed, Status (active/inactive toggle).

Filters: Status dropdown, HTTP code dropdown, search input.

### 2.3 Modified Files

#### `src/PHP/Plugin.php`

- Register `RedirectionsController`, tables, `RedirectionService` hooks, prune job
- Add admin menu page for redirections (conditional on module enabled)

#### `src/PHP/Settings.php`

Settings already defined in spec 034 — add as `redirections` group.

#### `src/PHP/REST/NotFoundController.php` (if 404 Monitor exists)

Add "Create Redirect" action that pre-fills source URL from the 404 entry.

## 3. Performance Considerations

- **Hot path:** The `process_redirect()` method runs on every frontend page load. Must be fast.
- All active redirects are cached in a transient — single DB read per cache miss.
- Exact matching is O(n) where n = active redirects. For most sites (< 1000 redirects), this is <1ms.
- Cache is invalidated on any CRUD change.
- Hit logging is fire-and-forget (non-blocking).

## 4. Testing Strategy

- **Unit:** Test `matches()` with exact URLs, trailing slashes, query strings
- **Integration:** Test redirect processing with mock requests
- **Integration:** Test CRUD endpoints
- **Integration:** Test auto-redirect on slug change
- **Manual:** Create redirect → visit old URL → verify 301 → check hit count
