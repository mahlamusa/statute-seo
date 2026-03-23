# 014 - External Audit Services: Tasks

**Depends on**: 005-site-auditor

## Interface & Factory

- [ ] Create `src/PHP/Services/Audit/AuditClientInterface.php` with `run_audit($post_id)` and `get_status($audit_id)` methods (`wp-plugin-development`) - **S**
- [ ] Update `AuditService` to implement `AuditClientInterface` for built-in compatibility (`wp-plugin-development`) - **S**
- [ ] Create `src/PHP/Services/Audit/AuditServiceFactory.php` - factory that reads `audit.audit_service` setting and returns appropriate client (`wp-plugin-development`) - **M**

## API Clients

- [ ] Create `src/PHP/Services/Audit/AhrefsClient.php` implementing `AuditClientInterface` - Ahrefs API integration for backlinks, domain rating, referring domains (`wp-plugin-development`, `wp-rest-api`) - **L**
- [ ] Create `src/PHP/Services/Audit/SemrushClient.php` implementing `AuditClientInterface` - SEMrush API integration for site health, issues, crawl data (`wp-plugin-development`, `wp-rest-api`) - **L**
- [ ] Create `src/PHP/Services/Audit/MozClient.php` implementing `AuditClientInterface` - Moz API integration for domain authority, page authority, spam score (`wp-plugin-development`, `wp-rest-api`) - **L**

## Result Normalization

- [ ] Create `src/PHP/Services/Audit/ResultNormalizer.php` to convert each service's response format to internal audit result format (`wp-plugin-development`) - **M**
- [ ] Map Ahrefs response fields to internal criteria sections (`wp-plugin-development`) - **M**
- [ ] Map SEMrush response fields to internal criteria sections (`wp-plugin-development`) - **M**
- [ ] Map Moz response fields to internal criteria sections (`wp-plugin-development`) - **M**

## Rate Limiting

- [ ] Create `src/PHP/Services/Audit/RateLimiter.php` using WordPress transients for per-service request tracking (`wp-plugin-development`, `harden`) - **M**
- [ ] Configure rate limits per service based on documented API limits (`wp-plugin-development`) - **S**

## API Key Management

- [ ] Add `ahrefs_api_key`, `semrush_api_key`, `moz_api_key` password fields to `api` settings group in `Settings.php` (`wp-plugin-development`) - **S**
- [ ] Verify keys are masked in REST responses (existing password masking logic) (`wp-plugin-development`, `harden`) - **S**

## Webhook

- [ ] Register webhook endpoint `/seo-maestro/v1/audit/webhook/{service}` for async audit results (`wp-plugin-development`, `wp-rest-api`) - **M**
- [ ] Implement signature verification for webhook requests where supported by service (`wp-plugin-development`, `harden`) - **M**
- [ ] Process and store incoming webhook audit results using `ResultNormalizer` (`wp-plugin-development`) - **M**

## Fallback

- [ ] Implement fallback to built-in `AuditService` when external API calls fail (`wp-plugin-development`) - **M**
- [ ] Log fallback events with failure reason via Logger (`wp-plugin-development`) - **S**

## Integration

- [ ] Update `ContentController.php` to use `AuditServiceFactory` instead of direct `AuditService` (`wp-plugin-development`) - **S**
- [ ] Update `RunAuditJob.php` to use `AuditServiceFactory` for job-based audits (`wp-plugin-development`) - **S**
- [ ] Test end-to-end flow: select external service in settings, provide key, run audit, verify results (`wp-plugin-development`) - **M**
- [ ] Test fallback: simulate external API failure, verify built-in audit runs and fallback is logged (`wp-plugin-development`) - **S**
