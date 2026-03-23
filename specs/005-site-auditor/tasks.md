# 005 - Site Auditor: Tasks

**Depends on:** 003-frontend-meta-output
**Blocks:** 008-dashboard-redesign, 014-external-audit-services

---

## Tasks

- [ ] Create `src/PHP/Services/SiteAuditService.php` with `start_audit()` method that queries all published posts across configured post types and schedules batch processing via Action Scheduler (`wp-plugin-development`, `audit`) -- **L**
- [ ] Implement `process_batch($offset, $batch_size)` in SiteAuditService to run `AuditService::run_quick_audit()` on each post in the batch, update progress option, and schedule next batch (`wp-plugin-development`) -- **L**
- [ ] Implement `detect_site_issues()` for site-level checks: SSL detection, duplicate titles query, missing meta descriptions count, thin content detection, missing alt text scanning (`wp-plugin-development`, `audit`) -- **L**
- [ ] Implement `calculate_health_score()` with weighted scoring: critical issues x5, warnings x2, info x0.5, clamped to 0-100 (`wp-plugin-development`) -- **S**
- [ ] Implement `cancel_audit()` to mark audit as cancelled and unschedule pending Action Scheduler batches (`wp-plugin-development`) -- **S**
- [ ] Implement `get_status()` and `get_results()` methods reading from `seo_maestro_site_audit_status` and `seo_maestro_site_audit_results` options (`wp-plugin-development`) -- **S**
- [ ] Create `src/PHP/REST/SiteAuditController.php` with POST `/site-audit/run`, GET `/site-audit/results`, GET `/site-audit/status`, POST `/site-audit/cancel` endpoints (`wp-plugin-development`) -- **M**
- [ ] Create `src/PHP/Jobs/SiteAuditBatchJob.php` with `execute($offset, $batch_size)` static method registered on `seo_maestro_site_audit_batch` hook (`wp-plugin-development`) -- **M**
- [ ] Rewrite `assets/js/pages/SiteAuditor.vue` with idle/running/results states, progress bar, health score gauge, and categorized issue lists (`frontend-design`, `critique`) -- **L**
- [ ] Implement polling logic in SiteAuditor.vue: poll `/site-audit/status` every 3 seconds while running, stop on completion or cancellation (`frontend-design`) -- **M**
- [ ] Add expandable issue lists in SiteAuditor.vue showing affected posts with edit links using Ant Design Collapse component (`frontend-design`) -- **M**
- [ ] Register `SiteAuditController` in `Plugin.php::register_rest_routes()` and `seo_maestro_site_audit_batch` action hook in `register_hooks()` (`wp-plugin-development`) -- **S**
- [ ] Test full audit cycle: start audit, verify progress tracking, confirm results display, test cancellation (`wp-plugin-development`, `audit`) -- **M**
