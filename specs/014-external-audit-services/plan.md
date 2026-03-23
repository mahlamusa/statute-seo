# 014 - External Audit Services: Plan

## Approach

### Architecture

Use a factory pattern to instantiate the correct audit client based on the `audit.audit_service` setting. All external clients implement a shared interface so the rest of the codebase interacts with audits uniformly.

### API Client Design

Each client wraps the respective third-party API using `wp_remote_get`/`wp_remote_post`. Responses are normalized into the same audit result format used by the built-in `AuditService`.

Rate limiting uses WordPress transients to track request counts per time window per service.

### Fallback Strategy

If an external API call fails (HTTP error, auth failure, rate limit hit), the factory transparently falls back to the built-in `AuditService` and logs the event.

## Files to Create/Modify

### New Files
```
src/PHP/Services/Audit/AuditClientInterface.php     - Interface: run_audit($post_id), get_status($audit_id)
src/PHP/Services/Audit/AhrefsClient.php              - Ahrefs API integration
src/PHP/Services/Audit/SemrushClient.php             - SEMrush API integration
src/PHP/Services/Audit/MozClient.php                 - Moz API integration
src/PHP/Services/Audit/AuditServiceFactory.php       - Factory: returns client based on settings
src/PHP/Services/Audit/RateLimiter.php               - Transient-based per-service rate limiting
src/PHP/Services/Audit/ResultNormalizer.php           - Normalize external responses to internal format
```

### Modified Files
```
src/PHP/Settings.php                    - Add ahrefs_api_key, semrush_api_key, moz_api_key to api group
src/PHP/Services/AuditService.php       - Implement AuditClientInterface for built-in compatibility
src/PHP/REST/ContentController.php      - Use AuditServiceFactory instead of direct AuditService instantiation
src/PHP/Jobs/RunAuditJob.php            - Use AuditServiceFactory for job-based audits
```

## Architecture

```
AuditServiceFactory
  ├── reads Settings::get('audit', 'audit_service')
  ├── reads Settings::get('api', '{service}_api_key')
  └── returns:
      ├── AuditService (builtin)        ← implements AuditClientInterface
      ├── AhrefsClient                  ← implements AuditClientInterface
      ├── SemrushClient                 ← implements AuditClientInterface
      └── MozClient                     ← implements AuditClientInterface

All clients:
  ├── Use RateLimiter before API calls
  ├── Use ResultNormalizer to convert responses
  └── Fall back to AuditService on failure
```

### Rate Limiting

```php
// Transient key: seo_maestro_rate_{service}_{window}
// Value: request count in current window
// Expiry: window duration (e.g., 60 seconds)

$limiter = new RateLimiter('ahrefs', max_requests: 10, window_seconds: 60);
if (!$limiter->allow()) {
    // Queue or fallback
}
$limiter->record();
```

### Webhook Flow

1. Client sends audit request to external service
2. External service processes asynchronously
3. Service sends results to `/wp-json/seo-maestro/v1/audit/webhook/{service}`
4. Webhook endpoint validates signature, normalizes results, stores audit data
5. Dashboard/editor polls for completed audit status

### Result Normalization

External API responses are mapped to the internal format:
```php
[
    'score'    => int (0-100),
    'criteria' => ['basic_seo' => [...], 'additional' => [...], ...],
    'date'     => string,
    'findings' => [...],
    'source'   => 'ahrefs' | 'semrush' | 'moz',
]
```
