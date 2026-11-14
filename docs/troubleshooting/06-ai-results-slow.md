---
title: An AI result is taking a long time
slug: ai-results-slow
category: troubleshooting
category_title: Troubleshooting
tags: [ai, credits, troubleshooting]
order: 6
excerpt: AI results arrive in the background. Learn how long they can take, why one might never arrive, and what happens to your credits.
plan: statute-cloud
screenshots: []
updated: 2026-11-14
---

When you run an AI tool, Statute SEO sends the job to Statute Cloud and carries on. Statute Cloud does the work and sends the result back to your site when it is ready. Most results take seconds; a large job, such as a bulk run over many posts, takes longer.

## While you wait

- You can close the panel or leave the page. The result is saved to your site when it arrives, and you see it the next time you open the tool.
- Opening the tool again while a job is still running picks up that same job. It does not start (or charge for) a second one.
- Some tools say, for example, "Keyword research is taking longer than usual. Reload the page later to see the results." Do what it says: reload later.
- There are no email notifications for AI results.

## Why a result might never arrive

Statute Cloud delivers the result by calling your site's REST API (an address under `/wp-json/statute-seo/v1/`). If it cannot reach that address, the job finishes on Statute Cloud but your site never receives it. Check:

1. **Permalinks.** Go to **Settings > Permalinks** and make sure a structure other than **Plain** is selected. Plain permalinks and a renamed REST API prefix stop results from arriving. Statute SEO shows "This site's address or permalink settings changed since it was connected to Statute Cloud. Reconnect to keep using AI." in this case.
2. **The site is public.** A site on `localhost`, behind a password prompt (HTTP basic authentication), or on a private network cannot receive results.
3. **Security plugins and firewalls.** A security plugin, web application firewall or host rule that blocks the WordPress REST API for visitors who are not logged in also blocks results. Allow requests to `/wp-json/statute-seo/v1/cloud-callback/`.
4. **Background jobs.** Applying some results runs as a background job. Check **Statute SEO > Status & Tools > Scheduled Actions** for failed or stuck jobs.

## How long Statute SEO waits

- Statute Cloud fails a job that is still queued after three hours, and keeps trying to deliver a finished result for several hours.
- Your site waits 12 hours for each job. After that it forgets the job, and a late result is refused. The tool then shows the run as failed so you can start again.

## What happens to your credits

- Tools that fail on Statute Cloud tell you so, and say when no credits were charged (for example, "The content brief failed on Statute Cloud. No credits were charged for this brief.").
- For **Optimize**: if a post changed while the AI was working, Statute SEO does not overwrite your newer edits. It tells Statute Cloud which content changes were not applied, so they are refunded.
- Your current balance shows in the **Credits** card on **Statute SEO > AI**.

## Related

- [How AI jobs work](../statute-cloud-and-credits/09-how-ai-jobs-work.md)
- [AI error messages and what to do](05-ai-error-messages.md)
- [The SEO score doesn't change](04-score-not-updating.md)
