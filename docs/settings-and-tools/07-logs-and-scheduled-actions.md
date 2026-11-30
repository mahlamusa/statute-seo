---
title: Check logs and background jobs
slug: logs-and-scheduled-actions
category: settings-and-tools
category_title: Settings and tools
tags: [troubleshooting, settings, performance]
order: 7
excerpt: Use the Logs tab to see what Statute SEO did and when, and the Scheduled Actions tab to see, run or cancel its background jobs. Includes a list of every job and when it runs.
plan: free
screenshots: [settings-and-tools--logs-and-scheduled-actions--01-logs.png, settings-and-tools--logs-and-scheduled-actions--02-scheduled-actions.png]
updated: 2026-11-17
---

Much of Statute SEO's work happens in the background: auditing posts after you save them, checking links, sending reports, notifying search engines. Two tabs in **Statute SEO > Status & Tools** let you see that work: **Logs** for what has happened and **Scheduled Actions** for what is queued. You will mostly need them when something seems not to be happening.

## Logs

Go to **Statute SEO > Status & Tools** and click **Logs**.

![The Logs tab](../_media/settings-and-tools--logs-and-scheduled-actions--01-logs.png)

The **Activity** sub-tab opens first. Each row is one event, newest first:

- **Action**: what ran, such as **Audit**, **Audit Request**, **Broken Links**, **Site Audit** or **Batch Audit**.
- **Status**: how it went, such as `start`, `success`, `checked` or `save_post` (what triggered it).
- **Time**: how long ago.
- **Data**: details, such as "Post #261 · score: 82" or the number of links checked and found broken.

Narrow the list with the filters at the top: an action, a status and a date range. Switch on **Auto-refresh** to watch new entries arrive, for example while a site audit runs. The list shows 20 entries per page; use **Prev** and **Next**.

The **AI agent** sub-tab lists the changes AI agents made through Statute SEO abilities. See [Connect an AI agent](../ai-tools/17-connect-an-ai-agent.md#see-what-agents-changed).

### Clear old logs

Click **Clear old logs** and choose **Remove entries older than 7 days**, **30 days** or **90 days**, or **Clear all logs…**. Statute SEO also trims the log on its own every hour, keeping the most recent 300 entries once there are more than 500, so you never need to clear it to save space.

## Scheduled Actions

Click **Scheduled Actions**. This lists Statute SEO's background jobs, which run through Action Scheduler, the same job queue WooCommerce uses.

![The Scheduled Actions tab](../_media/settings-and-tools--logs-and-scheduled-actions--02-scheduled-actions.png)

For each job you see its **Name**, **Status** (for example pending, running, complete, failed or cancelled), **Next Run** and **Last Result**. **Next Run** shows when a pending job is due, in your browser's time zone. **Last Result** shows the last message Action Scheduler logged for a job that has finished, such as "action complete via Async Request" or the error a failed job reported. Finished jobs only have the **Delete** button.

The buttons on the right of each row:

- ▶ **Run now**: runs a pending job straight away.
- × **Cancel**: cancels a pending job ("Cancel this scheduled action?").
- 🗑 **Delete**: removes the row.

Tick several rows to **Run**, **Cancel** or **Delete** them together. **Auto-refresh** and the refresh button update the list.

Cancelling a recurring job (such as the daily score snapshot) stops it until Statute SEO schedules it again. Only cancel jobs that are stuck or failing.

## Statute SEO's background jobs

| Job name | What it does | When it runs |
|---|---|---|
| `statute_seo_run_audit_post` | Re-scores one post | After you save a post, and for bulk **Run SEO Audit** |
| `statute_seo_bulk_audit_fan_out` | Queues the re-scoring of each post in a bulk audit an AI agent started | Right after an AI agent asks to audit posts in bulk |
| `statute_seo_site_audit_batch` | Audits a batch of posts | While a site audit runs |
| `statute_seo_broken_links_check_post` | Checks the links in one post | After you save a post, or click **Recheck all links** |
| `statute_seo_broken_links_scan` | Checks links in older posts, a batch at a time | Daily |
| `statute_seo_record_score_snapshot` | Records the site's average score for the Dashboard trends | Daily |
| `statute_seo_redirect_hits_prune` | Removes redirect hit records older than the retention period | Daily |
| `statute_seo_hourly_maintenance` | Trims the log | Hourly |
| `statute_seo_email_report` | Sends the summary email | Weekly or monthly, if email reports are on |
| `statute_seo_email_report_retry` | Retries a failed summary email | Once, an hour after a failure |
| `statute_seo_indexnow_batch_submit` | Sends new and changed addresses to IndexNow | About 30 seconds after you publish or update, if Instant Indexing is on |
| `statute_seo_migrate_plugin` | Imports data from another SEO plugin | When you start an import |
| `statute_seo_hub_heartbeat` | Sends the daily summary to the Hub | Daily, if connected to Statute Cloud and the Hub sync is on |
| `statute_seo_gsc_sync` | Refreshes Google Search Console data | Daily, if Search Console is connected |
| `statute_seo_generate_meta_on_publish` | Writes a missing title and description with AI | When you publish, if that AI setting is on |
| `statute_seo_image_alt_fill_content` | Copies new AI alt text into the posts that show the image | After a bulk AI alt text run, if you chose to |
| `statute_seo_optimize_unapplied` | Refunds credits for AI Optimize edits that could not be applied | After an AI Optimize run |
| `statute_seo_og_image_render` | Makes a post's free social image again | About 10 seconds after you update a published post that uses a generated social image, when its title or design changed |
| `statute_seo_ai_history_prune` | Deletes Content AI history and chats older than the history setting | Daily |
| `statute_seo_ability_log_prune` | Deletes AI agent log entries older than 90 days and agent jobs older than 7 days | Daily |

Jobs that fail are retried after 1, 5 and 15 minutes. Jobs that pay for a Statute Cloud run are not retried automatically, so you are never charged twice.

## Background jobs need WordPress's scheduler

Action Scheduler runs jobs when your site gets visits, through WordPress's scheduler (WP-Cron). On a quiet site, or one where WP-Cron is switched off with `DISABLE_WP_CRON`, jobs can wait a long time. Signs of this are many old **pending** jobs and features that never seem to finish (audits stuck in progress, emails not sent).

The fix is a real server cron job that calls `yoursite.com/wp-cron.php` every few minutes. Most hosts can set this up for you.

## Related

- [Audit your whole site](../dashboard/04-site-auditor.md)
- [Find and fix broken links](03-broken-link-detection.md)
- [Get SEO summary emails](04-email-reports.md)
- [How AI results arrive](../statute-cloud-and-credits/09-how-ai-jobs-work.md)
