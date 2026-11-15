---
title: Choose which post types to optimise
slug: choose-post-types
category: settings-and-tools
category_title: Settings and tools
tags: [settings, seo-score, sitemap]
order: 2
excerpt: The Post types setting decides which kinds of content Statute SEO scores, audits, lists and puts in your sitemap. Posts and pages are included by default.
plan: free
screenshots: [settings-and-tools--choose-post-types--01-post-types.png]
updated: 2026-11-15
---

WordPress content comes in post types: posts, pages, and others added by plugins, such as WooCommerce products. **Statute SEO > Settings > Optimization** decides which of them Statute SEO works on. Posts and pages are on by default; you may have changed this in the setup wizard.

## Change the post types

1. Go to **Statute SEO > Settings** and click **Optimization** (under **Core**) in the sidebar.
2. In **Post types**, click the box to add a type from the list, or click the × on a type to remove it.
3. Click **Save changes**.

![The Post types setting with Posts and Pages selected](../_media/settings-and-tools--choose-post-types--01-post-types.png)

## What the setting controls

For each post type you select, Statute SEO:

- scores each item and shows its SEO score chip in the editor,
- adds the **SEO Details**, **SEO Title**, **SEO Desc** and **SEO Score** columns to its admin list,
- adds the **Run SEO Audit**, **Optimize SEO** and **Generate SEO titles and descriptions** bulk actions to its list,
- includes it in the Site Auditor, the Dashboard counts and the action items,
- includes it in your XML sitemap (when the Sitemap module is on),
- counts its links (when the Link Counter module is on).

Post types you leave out still get the basic front-end output, such as the canonical link and Open Graph tags. They are simply not scored, audited or put in the sitemap.

Elementor landing pages act like pages: while **Pages** is chosen, they are always in your sitemap, even if **Landing Pages** is not ticked. Tick **Landing Pages** as well to score and audit them and to show the SEO columns in their list.

## Which types to choose

| Post type | Include? |
|---|---|
| **Posts** and **Pages** | Yes, for almost every site. |
| **Products** (WooCommerce) | Yes, if you sell online. Product pages are often your most valuable search pages. |
| Other public types from plugins (events, recipes, courses, portfolio items) | Yes, if each item is a page you want people to find in search. |
| **Media** (attachment pages) | Usually no. An attachment page shows a single image and rarely deserves a place in search results. |

## Things to know

- Adding a type with many items means more work for the Site Auditor and lower Dashboard averages until you optimise them. That is expected.
- Removing a type does not delete any SEO titles, descriptions or keywords you saved for its items. Add it back and they are still there.
- The setup wizard's **Post Types** step changes the same setting. See [Run the setup wizard](../getting-started/02-setup-wizard.md).
- Only public post types are offered.

## Related

- [SEO columns in your post lists](../editor/11-seo-columns-in-lists.md)
- [Set up XML sitemaps](../sitemaps-and-indexing/01-xml-sitemaps.md)
- [Audit your whole site](../dashboard/04-site-auditor.md)
