# 045 — Broken Link Detection — Architecture Plan

## 1. Technical Decisions

| Decision | Choice | Rationale |
|----------|--------|-----------|
| HTTP client | `wp_safe_remote_head()` + GET fallback | WP core, handles SSL, proxies, timeouts |
| Storage | Custom DB table | Need indexing on `post_id`, `url`, `is_resolved`; post meta is unsuitable for queries |
| Background scan | Action Scheduler batch job | Consistent with existing job pattern |
| Caching | URL-level result cache (7 day TTL) | Avoid rechecking same URL across multiple posts |
| Rate limiting | In-memory semaphore + per-domain delay | Prevent hammering external servers |
| Editor integration | REST endpoint called by editor panel | Same pattern as content analysis |

## 2. File Changes

### 2.1 New Files

#### `src/PHP/Services/BrokenLinkService.php`

Core service orchestrating link extraction, checking, and storage.

```php
class BrokenLinkService {
    public function extract_links( int $post_id ): array { ... }
    public function check_links( array $urls ): array { ... }
    public function check_post( int $post_id ): array { ... }
    public function get_broken_links( int $post_id ): array { ... }
    public function get_pages_with_broken_links( int $limit = 10 ): array { ... }
    public function mark_resolved( int $link_id ): void { ... }
    public function recheck_link( int $link_id ): array { ... }
}
```

**Link extraction:**
```php
public function extract_links( int $post_id ): array {
    $content = get_post_field( 'post_content', $post_id );
    $dom = new DOMDocument();
    @$dom->loadHTML( mb_convert_encoding( $content, 'HTML-ENTITIES', 'UTF-8' ) );
    $anchors = $dom->getElementsByTagName( 'a' );
    $urls = [];
    foreach ( $anchors as $anchor ) {
        $href = $anchor->getAttribute( 'href' );
        if ( $this->is_checkable_url( $href ) ) {
            $urls[] = $this->resolve_url( $href );
        }
    }
    return array_unique( $urls );
}
```

**Link checking with rate limiting:**
```php
public function check_links( array $urls ): array {
    $results = [];
    $domain_last_request = [];
    foreach ( $urls as $url ) {
        // Check cache first
        $cached = $this->get_cached_result( $url );
        if ( $cached && !$cached->is_expired() ) {
            $results[] = $cached;
            continue;
        }
        // Rate limit per domain
        $domain = wp_parse_url( $url, PHP_URL_HOST );
        if ( isset( $domain_last_request[ $domain ] ) ) {
            $elapsed = microtime(true) - $domain_last_request[ $domain ];
            if ( $elapsed < 0.2 ) usleep( (int)((0.2 - $elapsed) * 1e6) );
        }
        $result = $this->perform_check( $url );
        $domain_last_request[ $domain ] = microtime(true);
        $this->cache_result( $url, $result );
        $results[] = $result;
    }
    return $results;
}
```

#### `src/PHP/Jobs/BrokenLinkScanJob.php`

Implements `JobInterface`. Scheduled daily via Action Scheduler.

```php
class BrokenLinkScanJob implements JobInterface {
    public function handle(): void {
        $service = new BrokenLinkService();
        $batch_size = Settings::get('broken_links', 'posts_per_batch', 50);
        $posts = $this->get_posts_to_scan( $batch_size );
        foreach ( $posts as $post ) {
            $service->check_post( $post->ID );
        }
    }
    private function get_posts_to_scan( int $limit ): array {
        // Published posts, ordered by last_checked ASC (null first)
    }
}
```

#### `src/PHP/REST/BrokenLinksController.php`

| Method | Route | Purpose |
|--------|-------|---------|
| `GET` | `/broken-links/{post_id}` | Get broken links for a post |
| `POST` | `/broken-links/{post_id}/check` | Trigger link check for a post |
| `POST` | `/broken-links/{link_id}/recheck` | Recheck single link |
| `GET` | `/broken-links/dashboard` | Get pages with most broken links |

#### `src/PHP/Database/BrokenLinksTable.php`

Migration class for the custom table:

```sql
CREATE TABLE {prefix}statute_seo_broken_links (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    post_id BIGINT UNSIGNED NOT NULL,
    url VARCHAR(2048) NOT NULL,
    status_code SMALLINT DEFAULT NULL,
    error_message VARCHAR(500) DEFAULT NULL,
    first_detected DATETIME NOT NULL,
    last_checked DATETIME NOT NULL,
    is_resolved TINYINT(1) DEFAULT 0,
    INDEX idx_post_id (post_id),
    INDEX idx_is_resolved (is_resolved),
    INDEX idx_last_checked (last_checked)
) {charset_collate};
```

### 2.2 Modified Files

#### `src/PHP/Settings.php`

Add `broken_links` group:
```php
'broken_links' => [
    'label' => 'Broken Link Detection',
    'fields' => [
        'enabled'          => ['type' => 'boolean', 'default' => false],
        'posts_per_batch'  => ['type' => 'integer', 'default' => 50, 'min' => 10, 'max' => 200],
        'check_external'   => ['type' => 'boolean', 'default' => true],
        'cache_days'       => ['type' => 'integer', 'default' => 7, 'min' => 1, 'max' => 30],
    ],
]
```

#### `src/PHP/Plugin.php`

Register `BrokenLinksController`, `BrokenLinkScanJob`, `BrokenLinksTable` migration.

#### Editor Panel (Vue)

Add "Links" section to the SEO panel showing broken link count + list when broken links exist for the current post.

## 3. Data Flow

```
Post Save → BrokenLinkScanJob (async) → extract_links() → check_links() → store results
                                                                              ↓
Editor Panel → GET /broken-links/{post_id} ← read from DB ← show warnings
                                                                              ↓
Dashboard Widget → GET /broken-links/dashboard ← aggregate query ← show top 10 pages
```

## 4. Performance Considerations

- Link checking is always async (background job) — never blocks post save.
- URL-level caching prevents redundant HTTP requests for shared links across posts.
- Per-domain rate limiting prevents abuse complaints from external servers.
- Batch size is configurable to match server capabilities.
- Only published posts are scanned; drafts are checked on-demand from the editor.

## 5. Testing Strategy

- **Unit:** Test `extract_links()` with various HTML (relative URLs, mailto, anchors, empty hrefs)
- **Unit:** Test `is_checkable_url()` filtering
- **Integration:** Mock HTTP responses to test check logic (200, 404, 500, timeout)
- **Integration:** Test DB table creation and CRUD operations
- **Manual:** Create post with known broken link, verify it appears in editor panel
