---
title: The SEO score doesn't change
slug: score-not-updating
category: troubleshooting
category_title: Troubleshooting
tags: [seo-score, troubleshooting]
order: 4
excerpt: You fixed a check but the SEO score stays the same. Learn when Statute SEO re-scores a post, and why the technical checks can lag by up to a day.
plan: free
screenshots: []
updated: 2026-11-14
---

You fixed something the SEO score asked for, but the score in the SEO drawer, the posts list or the Dashboard has not moved. The score is free and runs on your own site; this article explains when it runs again.

## When a post is scored again

- **Saving in the SEO drawer** scores the post straight away. Click **Save changes** in the drawer and the new score shows in the drawer header.
- **Saving the post in the editor** (Update or Publish) queues a new score in the background. It normally runs within a minute.
- **Bulk action "Run SEO Audit"** on the Posts or Pages list re-scores the posts you tick.
- **Posts never scored before** are scored the first time they show in the Posts or Pages list. Their score appears a moment after the list loads.

The live checklist in the drawer ("What needs work") updates as you type, but the saved score only changes when you save.

## 1. Save, then reload

Click **Save changes** in the SEO drawer, or **Update** in the editor. Then reload the Posts list. If the score still has not changed after a minute, go on.

## 2. Technical checks use a copy of the live page

The checks in the **Technical** group that look at the page itself (a valid JSON-LD block, a self-referencing canonical, valid or absent hreflang) download the published page from your site. Statute SEO keeps that copy for 24 hours, so a fix to your theme, schema or canonical URL can take up to a day to count.

Other Technical checks, and the Basic SEO, Readability, Media and Links checks, use the post as saved and update immediately.

## 3. Check background jobs

Scores after an editor save run as a background job. If they never arrive:

1. Go to **Statute SEO > Status & Tools > Scheduled Actions**.
2. Look for pending or failed audit jobs. Click **Run now** on a pending one.
3. If many jobs stay pending, WordPress's scheduler (WP-Cron) may not be running. It runs when people visit your site; on a site with very few visitors, or with `DISABLE_WP_CRON` set, ask your host to set up a real cron job.

## 4. Is the post type scored?

Only post types chosen under **Statute SEO > Settings > Optimization > Post types** get a score. Categories, tags and users don't get a full audit: their score chip only shows whether an SEO title and description are set.

## 5. Is the check about the focus keyword?

Most Basic SEO checks need a focus keyword. If the post has none, those checks cannot pass. Add one in the drawer's **Focus keywords** field. The first keyword is the primary one that the checks use.

## Related

- [Your SEO score](../editor/04-seo-score.md)
- [Re-score many posts at once](../editor/12-bulk-seo-audit.md)
- [Logs and scheduled actions](../settings-and-tools/07-logs-and-scheduled-actions.md)
- [Notify search engines instantly with IndexNow](../sitemaps-and-indexing/06-instant-indexing.md)
- [An AI result is taking a long time](06-ai-results-slow.md)
