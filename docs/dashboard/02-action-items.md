---
title: Work through action items
slug: action-items
category: dashboard
category_title: Dashboard and site audit
tags: [dashboard, keywords, meta-description]
order: 2
excerpt: The Up next card on the dashboard lists your biggest content gaps in priority order. Each Fix link opens a filtered list of exactly the posts that need that fix.
plan: free
screenshots: [dashboard--action-items--01-up-next.png, dashboard--action-items--02-filtered-post-list.png]
updated: 2026-11-23
---

The **Up next** card on **Statute SEO > Dashboard** turns your content's gaps into a to-do list. Each item says how many posts are affected, and its **Fix** button takes you straight to those posts.

![The Up next card with four action items, each with a Fix link per post type](../_media/dashboard--action-items--01-up-next.png)

## The four action items

Items count published posts, pages and other optimised post types (such as Knowledge Base articles), and appear in this order only when at least one is affected. When one post type is affected, the title names it, for example "Missing meta description on 3 Posts"; when several are, it says "items", for example "Missing meta description on 8 items".

| Item | Which posts | Why it matters |
|---|---|---|
| **Missing focus keyword on N items** | No focus keyword set | Most SEO checks measure a post against its focus keyword, so these posts can't be properly optimised. |
| **Missing meta description on N items** | No meta description | Without one, search engines pick a snippet from the page, which is often less persuasive. |
| **Low SEO score (<40) on N items** | SEO score under 40 | These posts need on-page work before they can rank well. |
| **N items have not been optimised** | No SEO title set | The quickest wins: a written SEO title is the single most visible change. |

When nothing is left, the card shows "All clear: No action items right now. Great work!"

**View all** opens the Site Auditor, which also covers site-wide issues such as HTTPS and duplicate titles. See [Audit your whole site](04-site-auditor.md).

## Fix the posts in an item

1. Click **Fix** next to an item. If the item affects more than one post type, it shows one link per type with that type's count instead, for example **Fix 3 Posts** and **Fix 5 Articles**; click the one you want to work on. The item's total is the sum of those counts.
2. The list opens on its **Published** view, filtered to the affected posts, so it shows exactly the number on the link you clicked. A notice at the top says which filter is on, for example "SEO filter active: Posts missing a meta description." Knowledge Base articles open in the Articles app with its SEO filter applied.
3. Work through the list:
   - Click the score chip in a row to open the SEO drawer and fix that post without leaving the list. See [Optimise your first post](../getting-started/06-optimise-your-first-post.md).
   - Or tick several posts and use a bulk action: **Run SEO Audit** re-scores them for free; with Statute Cloud, **Generate SEO titles and descriptions** and **Optimize SEO** fix them with AI.
4. Click **Clear filter** in the notice to go back to the published posts, or **All** above the list to see drafts too.

![The posts list filtered to posts missing a meta description](../_media/dashboard--action-items--02-filtered-post-list.png)

You can also open these lists directly, which is handy as a bookmark. Add one of these to the end of **Posts > All Posts** (or any optimised post type's list) URL:

| Add | Shows |
|---|---|
| `&seo_filter=missing_focus_keyword` | Posts missing a focus keyword |
| `&seo_filter=missing_meta` | Posts missing a meta description |
| `&seo_filter=low_score` | Posts with a low SEO score (under 40) |
| `&seo_filter=not_optimised` | Posts with no SEO title set |

For example: `yoursite.com/wp-admin/edit.php?seo_filter=missing_meta`.

## Where to start

1. **Focus keywords first.** They unlock the rest of the checks, and choosing one only takes a moment per post.
2. **Then meta descriptions**, starting with your most visited pages.
3. **Then low scores.** Open each post's SEO drawer and work down **What needs work**.

The counts update as you save. Come back to the dashboard to see the list shrink.

## Tips

- Not every page needs a focus keyword. Cart, checkout and account pages in a shop, for example, are not meant to rank. It is fine to leave them on the list.
- With Statute Cloud connected, the dashboard's **Fix it with AI** card can write all missing descriptions in one job, with a review step before anything is saved. See [Write titles and descriptions in bulk](../ai-tools/05-bulk-titles-and-descriptions.md).

## Related

- [The Statute SEO dashboard](01-dashboard-overview.md)
- [SEO columns in your post lists](../editor/11-seo-columns-in-lists.md)
- [Re-score many posts at once](../editor/12-bulk-seo-audit.md)
- [Set focus keywords](../editor/03-focus-keywords.md)
