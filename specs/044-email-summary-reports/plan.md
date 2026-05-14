# 044 — Email Summary Reports — Architecture Plan

## 1. Technical Decisions

| Decision | Choice | Rationale |
|----------|--------|-----------|
| Scheduling | Action Scheduler recurring action | Already used for audit jobs; cron-free reliability |
| Email rendering | PHP template with inline CSS | wp_mail + HTML content type; no external deps |
| Data aggregation | Pull from existing module data | No new data collection; aggregate what exists |
| Unsubscribe | HMAC-signed per-recipient link | No login required; tamper-proof |

## 2. File Changes

### 2.1 New Files

#### `src/PHP/Jobs/EmailReportJob.php`

Implements `JobInterface`. Registered as `statute_seo_email_report` Action Scheduler action.

```php
class EmailReportJob implements JobInterface {
    public function handle(): void {
        $settings = Settings::get_group('email_reports');
        if (!$settings['enabled']) return;

        $report = $this->collect_metrics();
        $html = $this->render_template($report);

        foreach ($settings['recipients'] as $email) {
            $this->send_email($email, $html, $report);
        }

        $this->log_delivery();
    }

    private function collect_metrics(): array {
        return [
            'audit_score'     => $this->get_audit_score(),
            'audit_score_diff'=> $this->get_score_diff(),
            'issues_count'    => $this->get_new_issues_count(),
            'error_404_count' => $this->get_404_count(),
            'indexed_pages'   => $this->get_index_count(),
            'top_pages'       => $this->get_top_pages(5),
            'issues'          => $this->get_top_issues(5),
        ];
    }
}
```

**Data source methods:**
- `get_audit_score()` — queries last `SiteAudit` result from options
- `get_score_diff()` — compares current vs previous report's score
- `get_new_issues_count()` — count audit findings since last report timestamp
- `get_404_count()` — `SELECT COUNT(*) FROM {prefix}statute_seo_404s WHERE created_at > {last_report}`
- `get_index_count()` — from `IndexStatus` cached data if available
- `get_top_pages(n)` — top N posts by `_statute_seo_seo_score` meta value
- `get_top_issues(n)` — latest N unresolved audit findings

#### `src/PHP/Email/ReportTemplate.php`

Renders the HTML email:
```php
class ReportTemplate {
    public static function render( array $report, string $site_url, string $unsubscribe_url ): string {
        ob_start();
        include __DIR__ . '/templates/weekly-report.php';
        return ob_get_clean();
    }
}
```

#### `src/PHP/Email/templates/weekly-report.php`

Responsive HTML email template with inline CSS (table-based layout for email client compatibility).

#### `src/PHP/Email/UnsubscribeHandler.php`

Handles `/statute-seo-unsubscribe?token=...&email=...` via `template_redirect`:
```php
class UnsubscribeHandler {
    public static function generate_token(string $email): string {
        return hash_hmac('sha256', $email, wp_salt('auth'));
    }

    public static function verify_token(string $email, string $token): bool {
        return hash_equals(self::generate_token($email), $token);
    }

    public function handle_unsubscribe(): void {
        // Verify token, remove email from recipients, redirect to confirmation page
    }
}
```

### 2.2 Modified Files

#### `src/PHP/Settings.php`

Add `email_reports` group:
```php
'email_reports' => [
    'label' => 'Email Reports',
    'fields' => [
        'enabled'             => ['type' => 'boolean', 'default' => false],
        'frequency'           => ['type' => 'select', 'options' => ['weekly', 'monthly'], 'default' => 'weekly'],
        'recipients'          => ['type' => 'array', 'default' => []],
        'day_of_week'         => ['type' => 'select', 'options' => [1..7], 'default' => 1],
        'include_audit_score' => ['type' => 'boolean', 'default' => true],
        'include_404_count'   => ['type' => 'boolean', 'default' => true],
        'include_top_pages'   => ['type' => 'boolean', 'default' => true],
    ],
]
```

#### `src/PHP/Plugin.php`

Register `EmailReportJob` in `register_jobs()` array and `UnsubscribeHandler` in `register_hooks()`.

#### `src/PHP/REST/SettingsController.php`

Add `POST /settings/test-email` endpoint for "Send Test Email" functionality.

## 3. Schedule Management

When `email_reports.enabled` changes:
- **ON:** Schedule recurring action via `as_schedule_recurring_action()` with appropriate interval (weekly = 604800s, monthly = 2592000s)
- **OFF:** Unschedule via `as_unschedule_all_actions('statute_seo_email_report')`
- **Frequency change:** Unschedule + reschedule

This logic lives in a `SettingsObserver` that hooks into `update_option_statute_seo_settings`.

## 4. Testing Strategy

- **Unit:** Test `collect_metrics()` returns correct structure with mock data
- **Unit:** Test HMAC token generation and verification
- **Integration:** Test email delivery via `wp_mail` (intercepted in test)
- **Manual:** Trigger "Send Test Email" and verify received email renders correctly across Gmail, Outlook, Apple Mail
