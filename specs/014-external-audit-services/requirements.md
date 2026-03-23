# 014 - External Audit Services

## Overview

Integration with third-party SEO audit APIs (Ahrefs, SEMrush, Moz) as alternatives to the built-in auditor, selectable from the existing `audit.audit_service` setting.

## Requirements

### API Clients

- [ ] Ahrefs API client - site audit endpoint integration (backlinks, domain rating, referring domains)
- [ ] SEMrush API client - site audit endpoint integration (site health score, issues, crawl data)
- [ ] Moz API client - site audit endpoint integration (domain authority, page authority, spam score)
- [ ] Each client implements a common `AuditClientInterface` with `run_audit()` and `get_status()` methods

### Service Selection

- [ ] Use existing `audit.audit_service` setting field (already has `builtin`, `ahrefs`, `semrush`, `moz` options)
- [ ] Factory pattern: `AuditServiceFactory` returns the appropriate client based on settings
- [ ] Only one external service active at a time

### API Key Storage

- [ ] Add `ahrefs_api_key` field to `api` settings group (type: password)
- [ ] Add `semrush_api_key` field to `api` settings group (type: password)
- [ ] Add `moz_api_key` field to `api` settings group (type: password)
- [ ] Keys masked in REST responses (same pattern as `openai_api_key`)

### Webhook Receiver

- [ ] Extend the existing `/posts/{id}/ai-audit` webhook pattern for async audit results
- [ ] Each service can push results back via webhook when audit completes
- [ ] Webhook endpoint validates source (signature verification where supported)

### Rate Limiting

- [ ] Per-service rate limiting using WordPress transients
- [ ] Configurable limits per service (respect each API's documented rate limits)
- [ ] Queue requests that exceed rate limits and retry after cooldown

### Fallback

- [ ] If external service API call fails (timeout, auth error, rate limit exceeded), fall back to built-in auditor
- [ ] Log fallback events via Logger with the failure reason
- [ ] Surface fallback notification in the Site Auditor UI

## Dependencies

- **Depends on**: 005-site-auditor (external audits plug into the site auditor framework)
- **Blocks**: none

## Acceptance Criteria

1. Selecting an external audit service in settings and providing a valid API key routes audits through that service
2. Audit results from external services are normalized to the same format as built-in audits
3. API keys are stored securely and masked in API responses
4. Rate limiting prevents exceeding each service's API limits
5. Failed external audits fall back to built-in auditor with appropriate logging
6. Webhook endpoint correctly receives and processes async audit results
