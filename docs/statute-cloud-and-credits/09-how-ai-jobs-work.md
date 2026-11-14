---
title: How AI results arrive
slug: how-ai-jobs-work
category: statute-cloud-and-credits
category_title: Statute Cloud and credits
tags: [ai, credits]
order: 9
excerpt: AI tools run in the background on Statute Cloud and post their results back to your site. Here is what that means for waiting, reopening panels and refunds.
plan: statute-cloud
screenshots: []
updated: 2026-11-14
---

When you click an AI button, Statute SEO sends a job to Statute Cloud and Statute Cloud sends the result back to your site when it is ready. Most results arrive within a minute. You can keep working while you wait.

## What you see

- The button changes to a busy label, such as **Generating…**, **Analyzing…** or **Finding links…**, and the panel says the job is running on Statute Cloud.
- When the result arrives, it appears in the same panel, and your credit balance updates to show what the run cost.
- If a job takes unusually long, the panel says so, for example "Keyword research is taking longer than usual. Reload the page later to see the results." The job keeps running; reload the page later.

## You don't pay twice

- If you close a panel or reload the page while a job runs, reopening it picks up the same job. It does not start (or charge for) a new one.
- Some results are cached against the post. Title and description suggestions are kept for the current content, so **Show AI suggestions** shows the earlier results again for free. Change the content, or click **Regenerate**, for new ones.
- Failed jobs are not charged.

## Refunds for edits that could not be applied

**Optimize** edits your post. If you (or someone else) edit the same post while the AI works, Statute SEO does not overwrite your changes. The content edits it could not apply are reported back to Statute Cloud and refunded. On the Posts list progress banner this shows as "N not rewritten because they changed while the AI worked".

## Jobs that never come back

A pending job that has had no result after **12 hours** is dropped. Run the tool again if you still need it.

## Results need your site to be reachable

Results are posted to your site's REST API (`/wp-json/statute-seo/v1/cloud-callback/…`) and signed by Statute Cloud. If a firewall, security plugin or maintenance mode blocks that address, results never arrive. See [An AI result is taking a long time](../troubleshooting/06-ai-results-slow.md).

## No email notifications

Statute SEO does not email you when results are ready. Check the panel, the Posts list banner or the Media Library notice.

## Related

- [What each AI action costs](04-what-each-action-costs.md)
- [AI error messages and what to do](../troubleshooting/05-ai-error-messages.md)
