# 044 — Email Summary Reports — Task Breakdown

## Phase 1: Settings & Job Skeleton (Day 1)

- [ ] **T1.1** Add `email_reports` group to `Settings::get_schema()`
  - [ ] `enabled` (boolean, default false)
  - [ ] `frequency` (select: weekly/monthly, default weekly)
  - [ ] `recipients` (array of emails, default `[get_option('admin_email')]`)
  - [ ] `day_of_week` (select: 1–7, default 1)
  - [ ] `include_audit_score` (boolean, default true)
  - [ ] `include_404_count` (boolean, default true)
  - [ ] `include_top_pages` (boolean, default true)

- [ ] **T1.2** Create `src/PHP/Jobs/EmailReportJob.php`
  - [ ] Implements `JobInterface`
  - [ ] `handle()` skeleton: load settings, collect metrics, render, send

- [ ] **T1.3** Register job in `Plugin::register_jobs()`

- [ ] **T1.4** Schedule/unschedule logic in settings observer
  - [ ] Hook into `update_option_statute_seo_settings`
  - [ ] Compare old vs new `email_reports.enabled`
  - [ ] Schedule `as_schedule_recurring_action()` when turned ON
  - [ ] Unschedule when turned OFF or frequency changes

### ✅ Acceptance Checklist — Phase 1
- [ ] Settings page shows Email Reports group with all 7 fields
- [ ] Enabling email reports schedules an Action Scheduler recurring action
- [ ] Disabling email reports unschedules the action
- [ ] Changing frequency reschedules with correct interval

---

## Phase 2: Metrics Collection (Day 2)

- [ ] **T2.1** Implement `get_audit_score()`
  - [ ] Read latest audit score from `statute_seo_audit_results` option
  - [ ] Return null if no audit has been run

- [ ] **T2.2** Implement `get_score_diff()`
  - [ ] Compare current score vs `_last_email_report_score` option
  - [ ] Return delta (positive or negative)

- [ ] **T2.3** Implement `get_new_issues_count()`
  - [ ] Count audit findings created since `_last_email_report_sent` timestamp
  - [ ] Gracefully return 0 if audit module is disabled

- [ ] **T2.4** Implement `get_404_count()`
  - [ ] Query `{prefix}statute_seo_404s` WHERE `created_at > last_report`
  - [ ] Return 0 if 404 Monitor module is disabled

- [ ] **T2.5** Implement `get_top_pages(n)`
  - [ ] Query posts ordered by `_statute_seo_seo_score` DESC, LIMIT n
  - [ ] Return array of `[title, url, score]`

- [ ] **T2.6** Implement `get_top_issues(n)`
  - [ ] Latest N unresolved audit findings
  - [ ] Return array of `[type, description, count]`

### ✅ Acceptance Checklist — Phase 2
- [ ] `collect_metrics()` returns complete data structure
- [ ] Each metric gracefully handles disabled modules (returns null/0)
- [ ] Top pages returns correct post data ordered by score

---

## Phase 3: Email Template & Delivery (Day 2–3)

- [ ] **T3.1** Create `src/PHP/Email/ReportTemplate.php`
  - [ ] `render()` method accepts metrics array, returns HTML string

- [ ] **T3.2** Create HTML email template
  - [ ] Table-based responsive layout (email client compatible)
  - [ ] Inline CSS styles
  - [ ] Sections: header, health score, key metrics, top pages, issues, footer
  - [ ] Conditional sections based on settings (e.g. hide 404 count if not enabled)
  - [ ] Statute SEO branding in header

- [ ] **T3.3** Implement email delivery in `handle()`
  - [ ] Loop through recipients
  - [ ] `wp_mail()` with `Content-Type: text/html` header
  - [ ] Log success/failure per recipient
  - [ ] Update `_last_email_report_sent` timestamp

- [ ] **T3.4** Implement retry logic
  - [ ] On `wp_mail()` failure, schedule one-shot retry after 1 hour
  - [ ] Log retry attempt

### ✅ Acceptance Checklist — Phase 3
- [ ] Email renders correctly in Gmail (web + mobile)
- [ ] Email renders correctly in Outlook
- [ ] Conditional sections hide when configured off
- [ ] Failed delivery triggers retry after 1 hour
- [ ] `_last_email_report_sent` timestamp updates after successful delivery

---

## Phase 4: Unsubscribe & Test Email (Day 3)

- [ ] **T4.1** Create `src/PHP/Email/UnsubscribeHandler.php`
  - [ ] HMAC token generation per email address
  - [ ] Token verification
  - [ ] `template_redirect` handler for `/statute-seo-unsubscribe`
  - [ ] Remove email from recipients on valid unsubscribe

- [ ] **T4.2** Add unsubscribe link to email footer
  - [ ] Include per-recipient token in URL

- [ ] **T4.3** Implement "Send Test Email" REST endpoint
  - [ ] `POST /settings/test-email`
  - [ ] Sends immediately to admin email with current metrics
  - [ ] Returns success/failure response

- [ ] **T4.4** Add "Send Test Email" button to settings UI

### ✅ Acceptance Checklist — Phase 4
- [ ] Clicking unsubscribe link removes email from recipients list
- [ ] Invalid unsubscribe tokens are rejected
- [ ] "Send Test Email" delivers email to admin within 30 seconds
- [ ] Test email contains current metrics data

---

## Phase 5: Testing (Day 3–4)

- [ ] **T5.1** Unit tests for `collect_metrics()` with mock data
- [ ] **T5.2** Unit tests for HMAC token generation/verification
- [ ] **T5.3** Integration test for schedule/unschedule on settings change
- [ ] **T5.4** Integration test for email delivery (with `wp_mail` filter intercept)
- [ ] **T5.5** Manual test: full weekly cycle — enable → wait → receive email

### ✅ Acceptance Checklist — Phase 5
- [ ] All unit tests pass
- [ ] All integration tests pass
- [ ] Email renders correctly across major clients
- [ ] Schedule correctly fires at configured day/time
