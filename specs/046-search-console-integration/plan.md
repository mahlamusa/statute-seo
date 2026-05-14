# 046 — Google Search Console Integration — Architecture Plan

## 1. Technical Decisions

| Decision | Choice | Rationale |
|----------|--------|-----------|
| OAuth flow | Statute Connect proxy | User never handles API credentials; proxy manages client ID/secret |
| Token storage | Encrypted option in `wp_options` | `openssl_encrypt()` with `wp_salt('auth')` as key |
| API client | `wp_remote_get()` + custom `GscApiClient` class | No external SDK dependency; lightweight |
| Data caching | Custom DB table | Need structured storage for queries, pages, dates |
| UI | New dedicated admin page under Statute SEO menu | Too much content for a dashboard widget alone |
| Charts | Lightweight inline SVG sparklines | No Chart.js dependency for basic trends |

## 2. OAuth Flow

```
1. User clicks "Connect Google Search Console"
2. Plugin calls Statute Connect: POST /gsc/auth-url
3. Connect returns Google OAuth consent URL
4. User authorizes → Google redirects to Connect callback
5. Connect exchanges auth code for tokens, stores them securely
6. Connect redirects back to WP with a temporary session token
7. Plugin calls Connect: POST /gsc/exchange-session { session_token }
8. Connect returns encrypted refresh_token for this site
9. Plugin stores refresh_token in wp_options (double-encrypted)
10. For each API call: Plugin sends refresh_token to Connect
11. Connect refreshes access_token and proxies the GSC API call
12. Connect returns GSC data to the plugin
```

This means the plugin **never** directly calls the Google APIs — all calls are proxied through Statute Connect. This simplifies things enormously and avoids CORS/credential issues.

## 3. File Changes

### 3.1 New Files

#### `src/PHP/Services/GscService.php`

Main service layer for GSC integration.

```php
class GscService {
    private CloudApiClient $api;

    public function connect( string $session_token ): bool { ... }
    public function disconnect(): bool { ... }
    public function is_connected(): bool { ... }
    public function get_connection_info(): ?array { ... }

    public function list_properties(): array { ... }
    public function select_property( string $site_url ): bool { ... }

    public function get_search_performance( string $start_date, string $end_date, string $dimension = 'query' ): array { ... }
    public function get_index_coverage(): array { ... }

    public function refresh_cache(): void { ... }
}
```

All methods that call Google go through:
```php
private function api_call( string $endpoint, array $params = [] ): array {
    return $this->api->post( '/gsc/proxy', [
        'endpoint' => $endpoint,
        'params'   => $params,
        'token'    => $this->get_refresh_token(),
    ]);
}
```

#### `src/PHP/REST/GscController.php`

| Method | Route | Purpose |
|--------|-------|---------|
| `GET` | `/gsc/auth-url` | Get OAuth consent URL from Connect |
| `POST` | `/gsc/callback` | Exchange session token for refresh token |
| `DELETE` | `/gsc/disconnect` | Revoke and clear tokens |
| `GET` | `/gsc/status` | Connection status + property info |
| `GET` | `/gsc/properties` | List available GSC properties |
| `POST` | `/gsc/property` | Select a property |
| `GET` | `/gsc/performance` | Search performance data |
| `GET` | `/gsc/coverage` | Index coverage data |
| `POST` | `/gsc/refresh` | Force cache refresh |

#### `src/PHP/Jobs/GscSyncJob.php`

Daily background sync:
```php
class GscSyncJob implements JobInterface {
    public function handle(): void {
        $service = new GscService();
        if ( !$service->is_connected() ) return;
        $service->refresh_cache();
    }
}
```

#### `src/PHP/Database/GscCacheTable.php`

```sql
CREATE TABLE {prefix}statute_seo_gsc_cache (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    cache_key VARCHAR(100) NOT NULL UNIQUE,
    data LONGTEXT NOT NULL,
    expires_at DATETIME NOT NULL,
    INDEX idx_expires (expires_at)
) {charset_collate};
```

### 3.2 Frontend (Vue)

#### New page: "Search Console" under Statute SEO menu

**States:**
1. **Not connected** — Shows "Connect" button + explanation of what data will be shown.
2. **Connected, no property selected** — Shows property list for selection.
3. **Connected + property selected** — Shows dashboard:
   - Summary cards: Clicks, Impressions, CTR, Position (with trend arrows)
   - Date range selector
   - Sparkline charts
   - Top Queries table (sortable columns)
   - Top Pages table (sortable columns)
   - Index Coverage summary card

### 3.3 Modified Files

#### `src/PHP/Plugin.php`

- Register `GscController` in REST routes
- Register `GscSyncJob` in jobs
- Register `GscCacheTable` migration
- Add "Search Console" admin menu page

#### `src/PHP/Settings.php`

Add `search_console` group (minimal — most config is in the connection itself):
```php
'search_console' => [
    'label' => 'Search Console',
    'fields' => [
        'cache_duration_hours' => ['type' => 'integer', 'default' => 12],
    ],
]
```

## 4. Token Security

```php
class TokenEncryption {
    public static function encrypt( string $token ): string {
        $key = hash( 'sha256', wp_salt( 'auth' ) );
        $iv  = openssl_random_pseudo_bytes( 16 );
        $encrypted = openssl_encrypt( $token, 'aes-256-cbc', $key, 0, $iv );
        return base64_encode( $iv . $encrypted );
    }

    public static function decrypt( string $encrypted ): string {
        $key  = hash( 'sha256', wp_salt( 'auth' ) );
        $data = base64_decode( $encrypted );
        $iv   = substr( $data, 0, 16 );
        return openssl_decrypt( substr( $data, 16 ), 'aes-256-cbc', $key, 0, $iv );
    }
}
```

## 5. Testing Strategy

- **Unit:** Test token encryption/decryption roundtrip
- **Unit:** Test cache hit/miss/expiry logic
- **Integration:** Mock Connect proxy responses for each GSC endpoint
- **Manual:** Full OAuth flow → property selection → dashboard rendering → disconnect
