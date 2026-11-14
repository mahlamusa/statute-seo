---
title: bbPress forum SEO
slug: bbpress-seo
category: integrations
category_title: Integrations
tags: [modules, schema, robots, titles]
order: 4
excerpt: Give bbPress forums and topics clear titles, add QAPage structured data to topics, and keep member profiles, tag pages and chosen forums out of search results.
plan: free
screenshots: [integrations--bbpress-seo--01-module-card.png]
updated: 2026-11-14
---

The bbPress module makes your forum easier for search engines to read. Topics get QAPage structured data built from their replies, forum pages get clear titles, and pages that add little to search results, such as member profiles, get `noindex`. It is part of the free plugin.

## 1. Check the bbPress module is on

Statute SEO switches the bbPress module on by itself when bbPress is active. If you switched it off earlier, switch it back on:

1. Go to **Statute SEO > Modules**.
2. Scroll to **Integrations** and switch on **bbPress**.

If the card shows **Missing: bbPress**, bbPress is not installed and active. Install it from **Plugins > Add New** first; the module only works while bbPress is active.

![The bbPress module card when bbPress is not installed](../_media/integrations--bbpress-seo--01-module-card.png)

## 2. Choose your settings

Go to **Statute SEO > Settings** and choose **bbPress SEO** under **Integrations** in the sidebar. The section appears only while the module is on.

| Setting | Default | What it does |
|---|---|---|
| **Forum title format** | `%forum_title% %sep% %sitename%` | The browser title of each forum page. |
| **Topic title format** | `%topic_title% %sep% %forum_title% %sep% %sitename%` | The browser title of each topic page. |
| **Noindex forums** | none | Forums you pick here get `noindex`, so search engines leave them out. |
| **Enable QAPage schema** | on | Adds QAPage structured data to topic pages. |

Click **Save changes**.

Variables you can use in the title formats: `%forum_title%`, `%topic_title%`, `%sitename%` and `%sep%`.

## 3. Add forums and topics to the sitemap

1. Go to **Statute SEO > Settings > Optimization**.
2. Tick **Forums** and **Topics** in **Post types**, and save.

They then appear in the XML sitemap (with the Sitemap module on) and are checked by the audit. You do not need to tick **Replies**: replies are shown on their topic's page.

## What you see on the front end

**Titles.** The forums archive is titled **Forums**, a member profile page shows the member's display name, and a topic tag page shows **Topic Tag:** and the tag name. Forum and topic pages follow your title formats, unless you wrote an SEO title for that forum or topic in the SEO drawer.

**Structured data on topics.** With **Enable QAPage schema** on, each topic page carries a `QAPage` item. The topic is the question, with its title, text, author and date. Up to 50 replies are listed as suggested answers, each with its author, date and link.

**Noindex.** These pages get `noindex`:

- bbPress member profile pages;
- topic tag pages;
- forums you chose under **Noindex forums**.

## Tips

- QAPage structured data suits forums where each topic asks one question and replies answer it. If your forum is mostly discussion threads, consider switching **Enable QAPage schema** off.
- You can still set a custom SEO title and description for a single forum or topic in its SEO drawer.

## Related

- [Manage modules](../modules/01-manage-modules.md)
- [Choose which post types to optimise](../settings-and-tools/02-choose-post-types.md)
- [Robots meta and noindex](../titles-meta-and-schema/04-robots-meta-and-noindex.md)
- [BuddyPress SEO](05-buddypress-seo.md)
