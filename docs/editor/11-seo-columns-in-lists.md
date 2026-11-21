---
title: SEO columns in your post lists
slug: seo-columns-in-lists
category: editor
category_title: The SEO editor
tags: [editor, seo-score, bulk]
order: 11
excerpt: The Posts and Pages lists show each item's SEO score, focus keyword, schema type, SEO title and description. Sort by score to find the pages that need work.
plan: free
screenshots: [editor--seo-columns-in-lists--01-posts-list.png]
updated: 2026-11-21
---

Statute SEO adds four columns (five with Link Counter) to the list screens of the post types you optimise (Posts, Pages and Elementor Landing Pages by default), so you can review SEO without opening each post.

![SEO columns in the Posts list](../_media/editor--seo-columns-in-lists--01-posts-list.png)

## The columns

| Column | Shows |
|---|---|
| **SEO Details** | The score, the primary focus keyword ("Keyword: Not Set" if there is none) and the schema type the post outputs (for example "Schema: Article"), the same type the SEO drawer's Schema tab names. With the Rich Snippet module off, posts read "Schema: Article", knowledge base articles their knowledge base article type, and other pages "Schema: None". |
| **SEO Title** | The SEO title, with variables such as `%sep%` and `%sitename%` filled in, as it appears in search results. If the post has no custom title, the title built from your template. |
| **SEO Desc** | The meta description, shortened, with variables filled in. If the post has none, the description built from your template. |
| **Links** | How many internal and external links the post contains, for example "2 internal, 1 external". Shown only while the **Link Counter** module is on. See [Count internal and external links](../modules/04-link-counter.md). |
| **SEO Score** | The score chip with its band (Excellent, Good, Needs work, Poor, Critical). Click the chip to open the SEO drawer. |

Categories, tags and users get a single **SEO** column instead. See [SEO for categories, tags and author pages](10-seo-for-terms-and-authors.md).

## Sort by score

Click the **SEO Score** column heading to sort by score. Click again to reverse the order. Sorting lowest first is a quick way to find the posts that need the most work.

## Posts that have not been scored yet

Posts that existed before you installed Statute SEO have no score at first. When you open the list, Statute SEO scores the visible unscored posts in the background, in batches, and fills in their chips. You do not need to do anything. To re-score many posts on purpose, use [Re-score many posts at once](12-bulk-seo-audit.md).

## Filtered lists from the Dashboard

The Dashboard's action items link to filtered lists, such as posts missing a meta description or posts with a low score. A "SEO filter active" notice appears above the list, with a **Clear filter** link to show all posts again. See [Work through action items](../dashboard/02-action-items.md).

## Progress banner for bulk AI actions

When you run an AI bulk action (such as **Optimize SEO** or **Generate SEO titles and descriptions**), a progress banner appears above the list ("3 of 10 posts done"), with a **Cancel** button and, at the end, **Reload to see updated scores** or **Review suggestions**. See [Optimize many posts at once](../ai-tools/03-bulk-optimize.md).

## Choose which lists get the columns

The columns appear for the post types selected in **Statute SEO > Settings > Optimization > Post types**. See [Choose which post types to optimise](../settings-and-tools/02-choose-post-types.md). To hide a column, use **Screen Options** at the top of the list.

## Related

- [How the SEO score works](04-seo-score.md)
- [Re-score many posts at once](12-bulk-seo-audit.md)
