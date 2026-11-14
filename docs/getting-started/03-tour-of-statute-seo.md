---
title: A quick tour of the Statute SEO menu
slug: tour-of-statute-seo
category: getting-started
category_title: Getting started
tags: [setup, dashboard, modules]
order: 3
excerpt: What lives under each item of the Statute SEO admin menu, what the Sync and Submit URLs buttons do, and why some menu items only appear when a module is on.
plan: free
screenshots: [getting-started--tour-of-statute-seo--01-menu-and-top-bar.png]
updated: 2026-11-14
---

Everything Statute SEO does is reached from the **Statute SEO** item in the WordPress admin menu, plus an SEO drawer inside the post editor. This article is a map of where things are.

![The Statute SEO menu expanded, with the top bar above the Dashboard](../_media/getting-started--tour-of-statute-seo--01-menu-and-top-bar.png)

## The menu

| Menu item | What you do there | Shown when |
|---|---|---|
| **Dashboard** | See your site's overall SEO health, the posts that need work first, score trends and your pages sorted by score. | Always |
| **AI** | Connect Statute Cloud, see your credits, open the AI tools and set your voice and AI settings. | Always |
| **Site Auditor** | Audit every page at once and see the issues by severity. | The Site Auditor module is on |
| **Modules** | Switch features on and off. | Always |
| **Search Console** | Clicks, impressions, top queries and index coverage from Google. Needs Statute Cloud. | Always |
| **Redirections** | Create and manage redirects. | The Redirections module is on |
| **Status & Tools** | Site Auditor, Instant Indexing, 404 Monitor, robots.txt editor, Migrations, Logs, settings Import / Export and Scheduled Actions, as tabs. | Always |
| **Settings** | All plugin settings, grouped in a sidebar: Core, Output, Tools and Integrations. | Always |

Turning a module off removes its menu item and stops its background jobs. The same goes for the module's tab in **Status & Tools** (for example **404 Monitor** and **Instant Indexing**) and its section in **Settings**. If something in these docs is missing from your menu, switch on its module in **Statute SEO > Modules** first. See [Turn modules on and off](../modules/01-manage-modules.md).

## The top bar

Every Statute SEO screen has the same bar at the top, with a breadcrumb under it showing where you are.

- **Sync** sends your latest site figures (overall SEO score, posts missing meta, low-score posts, posts audited and broken links) to Statute Cloud straight away, so your Hub dashboard is up to date. This also happens once a day on its own. Until the site is connected, the button does nothing and its tooltip says "Connect to Statute Cloud to enable sync". When a sync works you see "Synced to Statute Cloud." See [Sync your site with the Hub](../statute-cloud-and-credits/08-sync-with-the-hub.md).
- **Submit URLs** opens **Status & Tools > Instant Indexing**, where you can tell search engines about new or changed pages through IndexNow. It is greyed out until the Instant Indexing module is on. See [Notify search engines instantly with IndexNow](../sitemaps-and-indexing/06-instant-indexing.md).

## In the post editor

Statute SEO adds an SEO score chip to the top bar of the block editor, and an **Edit SEO** button below the title in the classic editor. Either one opens the SEO drawer, where you set the SEO title, description, focus keywords, social previews, schema and more for that post. The same drawer opens from the score chip on each row of your post, category, tag and user lists.

See [Optimise your first post](06-optimise-your-first-post.md) for a walkthrough, and [Open the SEO drawer](../editor/01-open-the-seo-drawer.md) for every way to open it.

## In your content lists

For each post type you optimise, **Posts > All Posts** (and the matching list for pages and other types) gains SEO columns: score, SEO title and description. The bulk actions menu gains **Run SEO Audit** (free) and, for users who may use the content optimiser, **Optimize SEO** and **Generate SEO titles and descriptions** (both use Statute Cloud credits). See [SEO columns in your post lists](../editor/11-seo-columns-in-lists.md).

## Hidden screen: the setup wizard

The setup wizard has no menu item. Reopen it from **Statute SEO > Settings > Run setup wizard**. See [Run the setup wizard](02-setup-wizard.md).

## Who sees what

Administrators see every screen. Other roles see only the parts the Role Manager module gives them; for example, editors can use the SEO drawer and the content optimiser by default. See [Control who can use Statute SEO](../settings-and-tools/05-role-manager.md).

## Related

- [The Statute SEO dashboard](../dashboard/01-dashboard-overview.md)
- [Every module at a glance](../modules/02-module-reference.md)
- [The AI page](../statute-cloud-and-credits/10-ai-tools-page.md)
- [Your first-week SEO checklist](09-first-week-checklist.md)
