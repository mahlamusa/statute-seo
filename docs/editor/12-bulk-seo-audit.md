---
title: Re-score many posts at once
slug: bulk-seo-audit
category: editor
category_title: The SEO editor
tags: [bulk, seo-score]
order: 12
excerpt: Use the free "Run SEO Audit" bulk action to recalculate the SEO score of many posts or pages in one go.
plan: free
screenshots: [editor--bulk-seo-audit--01-bulk-action.png, editor--bulk-seo-audit--02-queued-notice.png]
updated: 2026-11-14
---

Statute SEO re-scores a post every time you save it in the SEO drawer. If you changed many posts outside the drawer (for example after an import, a theme change or a bulk edit), you can re-score them all with one bulk action. This is free and runs on your own site. It does not use Statute Cloud credits.

## Run the audit

1. Go to **Posts > All Posts** (or **Pages**, or another optimised post type).
2. Tick the posts you want to re-score. Use the checkbox in the header to select the whole page.
3. In **Bulk actions**, choose **Run SEO Audit**.
4. Click **Apply**.

![Run SEO Audit selected in the Bulk actions menu](../_media/editor--bulk-seo-audit--01-bulk-action.png)

A notice confirms how many posts were queued, for example "1 post queued for SEO audit." Posts you are not allowed to edit are skipped, and the notice says how many.

![The notice after queuing the audit](../_media/editor--bulk-seo-audit--02-queued-notice.png)

## What happens next

Each post is audited in the background, one job per post. Reload the list after a short while to see the new scores in the **SEO Score** column. On a large selection this can take a few minutes. You can follow the jobs in **Statute SEO > Status & Tools > Scheduled Actions**.

## Other bulk actions in the same menu

Users who are allowed to run AI tools also see **Optimize SEO** and **Generate SEO titles and descriptions** in the same menu. These need Statute Cloud and spend credits. See [Optimize many posts at once](../ai-tools/03-bulk-optimize.md) and [Write titles and descriptions in bulk](../ai-tools/05-bulk-titles-and-descriptions.md).

## Tips

- To re-score your whole site and see site-wide issues, use the Site Auditor instead. See [Audit your whole site](../dashboard/04-site-auditor.md).
- If a score still does not change, see [The SEO score doesn't change](../troubleshooting/04-score-not-updating.md).

## Related

- [How the SEO score works](04-seo-score.md)
- [SEO columns in your post lists](11-seo-columns-in-lists.md)
- [Check logs and background jobs](../settings-and-tools/07-logs-and-scheduled-actions.md)
