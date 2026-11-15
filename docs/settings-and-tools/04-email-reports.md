---
title: Get SEO summary emails
slug: email-reports
category: settings-and-tools
category_title: Settings and tools
tags: [email-reports, settings]
order: 4
excerpt: Have Statute SEO email a weekly or monthly summary of your site's SEO health, 404 errors, top pages and top issues to you and your team.
plan: free
screenshots: [settings-and-tools--email-reports--01-settings.png, settings-and-tools--email-reports--02-test-email.png]
updated: 2026-11-15
---

Statute SEO can send you a regular summary email, so you notice problems without logging in. It is free, needs no module and no Statute Cloud account, and is off until you switch it on.

## What the email contains

The subject reads "*Your site name* — Statute SEO Weekly Report" (or Monthly Report). Inside:

- **Authority Score**: your site's average SEO score and how it changed since the previous report.
- **New issues** found by the Site Auditor.
- **404 errors**: how many unresolved 404s were logged since the previous report (needs the 404 Monitor module).
- **Top performing pages**: your five highest-scoring published posts, pages and other content of the post types you optimise (**Settings > Optimization**), such as products or Elementor landing pages.
- **Issues to address**: the top five issues from your latest site audit, by severity.
- A **View Full Dashboard** button that opens Statute SEO in your admin.
- An **Unsubscribe** link.

The figures come from your latest site audit, so the email is most useful when audits run regularly. See [Audit your whole site](../dashboard/04-site-auditor.md).

## Turn on the reports

1. Go to **Statute SEO > Settings > Email Reports** (under **Tools**).
2. Switch on **Enable email reports**.
3. Fill in the schedule and recipients (below).
4. Click **Save changes**.

![Email Reports settings](../_media/settings-and-tools--email-reports--01-settings.png)

| Setting | Default | What it does |
|---|---|---|
| **Frequency** | Weekly | **Weekly** sends every 7 days; **Monthly** every 30 days. |
| **Recipients** | Empty | The addresses that get the report, one per line. Invalid addresses are dropped when you save. |
| **Send day** | Monday | The weekday the report goes out. For monthly reports, the first report goes out on this day. |
| **Send hour (24h, site timezone)** | 9 | The hour it is sent, in your site's time zone (**Settings > General > Timezone**). 0 is midnight, 23 is 11pm. |
| **Include audit score** | On | Show the Authority Score and its change. |
| **Include 404 count** | On | Show the number of 404 errors. |
| **Include top pages** | On | List the five highest-scoring items of the post types you optimise. |

No email is sent while **Recipients** is empty, even with reports switched on. Add at least one address.

When you change **Frequency**, **Send day** or **Send hour** and save, the next report is rescheduled to match. A monthly report goes out every 30 days from that first send, so its weekday can change from month to month.

## Send a test email

Above the settings, **Send a test email** sends a sample report to your own account email, so you can check the layout and that mail from your site arrives. It works even when reports are switched off.

![The Send a test email panel](../_media/settings-and-tools--email-reports--02-test-email.png)

Click **Send test email**. You see "Test email sent." or an error.

## Unsubscribe

Each report has an **Unsubscribe** link at the bottom. Clicking it removes that address from **Recipients** and shows a confirmation page ("*address* has been removed from Statute SEO email reports."). Other recipients keep getting the report. An administrator can add the address back in the settings.

## Troubleshooting

- **"We could not send the test email. Your mail server reported: …"** Your WordPress site can't send email. Many hosts block or limit PHP mail. Install an SMTP plugin and connect it to a mail service, then try again.
- **The test arrives but scheduled reports don't.** Check that **Enable email reports** is on and **Recipients** has an address. Reports are sent by WordPress's scheduled tasks, which run when someone visits the site; on a very quiet site they can arrive late. Check **Status & Tools > Scheduled Actions** for the email report job. See [Check logs and background jobs](07-logs-and-scheduled-actions.md).
- **The report went to spam.** Set up SPF and DKIM for your domain through your SMTP service, and ask recipients to add the sender to their contacts.
- If sending fails, Statute SEO tries again once, an hour later.

## Related

- [Audit your whole site](../dashboard/04-site-auditor.md)
- [Track 404 errors](../redirects/06-404-monitor.md)
- [The Statute SEO dashboard](../dashboard/01-dashboard-overview.md)
