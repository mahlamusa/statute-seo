# 044 — Email Summary Reports

> **Priority:** P2
> **Effort:** Medium | **Est.:** 3–4 days
> **Status:** Not started

---

## 1. Problem

Statute SEO has no way to deliver periodic SEO health summaries to site admins by email. Site owners who don't log into wp-admin regularly miss critical SEO issues. SureRank includes email reporting in its free tier. Rank Math and AIOSEO offer it in Pro but we want this as a free differentiator.

## 2. Goals

- Send weekly or monthly automated SEO summary emails to configured recipients.
- Include key metrics: site audit score, new issues found, top-performing pages, 404 count, index coverage.
- Use Action Scheduler for reliable cron-free delivery.
- Provide a clean, responsive HTML email template.

## 3. Non-Goals

- Real-time alerting (e.g. "your site just dropped" — that's Pro territory).
- PDF report generation (Pro feature).
- Google Analytics integration (separate spec 046).

## 4. User Stories

| # | As a... | I want to... | So that... |
|---|---------|--------------|------------|
| US1 | Site admin | Receive a weekly email with my SEO health overview | I stay informed without logging in |
| US2 | Agency dev | Add multiple email recipients | My client and I both get the report |
| US3 | Site admin | Choose between weekly or monthly frequency | I'm not overwhelmed by emails |
| US4 | Site admin | Preview the email before enabling | I know what will be sent |

## 5. Functional Requirements

- **FR-1:** A new `email_reports` setting group with: `enabled` (bool), `frequency` (weekly/monthly), `recipients` (array of emails), `day_of_week` (1-7), `include_audit_score` (bool), `include_404_count` (bool), `include_top_pages` (bool).
- **FR-2:** When enabled, an Action Scheduler recurring job `statute_seo_email_report` fires on the configured schedule.
- **FR-3:** The job collects metrics from existing data sources:
  - Audit score from last `SiteAudit` run (if module enabled).
  - 404 count from `404Monitor` table (if module enabled).
  - Index coverage from `IndexStatus` data (if available).
  - Top 5 pages by SEO score from `ContentAnalysis` data.
  - New issues since last report from `AuditLog`.
- **FR-4:** HTML email template is responsive, branded with Statute SEO logo, and includes an unsubscribe link per recipient.
- **FR-5:** A "Send Test Email" button in settings sends immediately to the admin email.
- **FR-6:** Failed email delivery is logged and retried once after 1 hour.
- **FR-7:** The email footer includes a link to the dashboard for full details.

## 6. Email Content Structure

```
┌─────────────────────────────────────────┐
│  🔍 Statute SEO — Weekly Report         │
│  Site: example.com | May 13, 2026       │
├─────────────────────────────────────────┤
│                                         │
│  📊 SEO Health Score: 87/100   (+3)     │
│                                         │
│  ─── Key Metrics ───                    │
│  • New issues this week: 4              │
│  • 404 errors detected: 12             │
│  • Pages indexed: 245                   │
│  • Avg. content score: 72              │
│                                         │
│  ─── Top Performing Pages ───           │
│  1. /best-seo-tips (Score: 95)          │
│  2. /wordpress-guide (Score: 91)        │
│  3. /plugin-review (Score: 88)          │
│                                         │
│  ─── Issues to Address ───              │
│  ⚠ 2 pages missing meta descriptions    │
│  ⚠ 1 page with duplicate title          │
│  ⚠ 1 broken internal link              │
│                                         │
│  [View Full Dashboard →]                │
│                                         │
│  ─────────────────────────────────────  │
│  You're receiving this because you're   │
│  subscribed to SEO reports for          │
│  example.com. [Unsubscribe]             │
└─────────────────────────────────────────┘
```

## 7. Security

- Only admins with `statute_seo_settings` can configure recipients and enable reports.
- Email addresses are validated before saving.
- Unsubscribe link uses a per-recipient HMAC token to prevent unauthorized unsubscription.
