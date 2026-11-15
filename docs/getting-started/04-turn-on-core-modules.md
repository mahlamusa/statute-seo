---
title: Turn on the modules you need
slug: turn-on-core-modules
category: getting-started
category_title: Getting started
tags: [setup, modules]
order: 4
excerpt: Statute SEO is split into modules you can switch on and off. Check the core modules every site should run, and add the extras your site needs.
plan: free
screenshots: [getting-started--turn-on-core-modules--01-built-in-modules.png]
updated: 2026-11-15
---

Statute SEO is built from modules: sitemaps, redirects, the 404 monitor, the site auditor and so on. Each one can be switched on or off in **Statute SEO > Modules**. A module you switch off disappears from the menu, stops its background jobs and stops changing your site's output, so you only run what you use.

## What is on after installing

On a new install, Statute SEO switches on the core modules most sites need: Sitemap, Rich Snippet, Redirections, 404 Monitor, Site Auditor, Link Counter and Content AI writer. Instant Indexing, which sends your page addresses to IndexNow search engines, stays off until you switch it on. Integration modules, such as WooCommerce, switch on by themselves when their partner plugin is active, unless you switched them off before. If you upgraded from an earlier version, your existing module choices are kept.

Local SEO, Image SEO and Role Manager stay off until you switch them on: Local SEO needs your business details first, Image SEO changes the alt and title text in your published content, and Role Manager is only needed when several people work on the site.

## Check your modules

1. Go to **Statute SEO > Modules**.
2. Under **Built-in modules**, find each module in the table below and check its switch. Active modules show a green **Active** label; switched-off ones say **Off**.
3. Click a switch to change it. The change saves straight away; there is no Save button.
4. Reload the page (or click any other admin link) to see new menu items, such as **Redirections**, appear in the Statute SEO menu.

![The Built-in modules section as it looks on a new install, with seven of ten modules on](../_media/getting-started--turn-on-core-modules--01-built-in-modules.png)

## The modules to start with

| Module | Why you want it | Where to set it up |
|---|---|---|
| **Sitemap** | Publishes an XML sitemap at `/sitemap_index.xml` so search engines find all your content. | [Set up XML sitemaps](../sitemaps-and-indexing/01-xml-sitemaps.md) |
| **Site Auditor** | Adds the Site Auditor, which checks every page and lists what to fix. | [Run your first site audit](08-run-your-first-site-audit.md) |
| **Redirections** | Lets you send old URLs to new ones, and redirects a post automatically when you change its slug. | [Create a redirect](../redirects/01-create-a-redirect.md) |
| **404 Monitor** | Logs the addresses visitors and search engines request that don't exist, so you can redirect them. | [Track 404 errors](../redirects/06-404-monitor.md) |
| **Instant Indexing** | Tells Bing, Yandex and other IndexNow search engines as soon as you publish or update a post. | [Notify search engines instantly with IndexNow](../sitemaps-and-indexing/06-instant-indexing.md) |
| **Link Counter** | Counts the internal and external links in each post, for the links columns and checks. | [Count internal and external links](../modules/04-link-counter.md) |
| **Rich Snippet** | Lets you choose a schema type (Recipe, FAQ, HowTo, Event and more) for each post. Posts get Article structured data even without it. | [Choose a schema type for a post](../titles-meta-and-schema/09-schema-types-per-post.md) |

## Add what your site needs

| If your site… | Switch on | Read |
|---|---|---|
| Is a local business with an address | **Local SEO** | [Local business details and schema](../integrations/02-local-seo.md) |
| Has many images without alt text | **Image SEO** | [Add missing image alt and title text automatically](../modules/03-image-seo.md) |
| Has several people editing content | **Role Manager** | [Control who can use Statute SEO](../settings-and-tools/05-role-manager.md) |
| Runs WooCommerce | **WooCommerce** (under Integrations) | [WooCommerce SEO](../integrations/01-woocommerce-seo.md) |

Integration modules show **Missing: …** in red when the plugin they work with is not installed and active. Their switch is greyed out until that plugin is active; then the module switches on by itself.

## Tips

- **Enable all** and **Disable all** at the top of Built-in modules change every built-in module in one go. They leave the integration modules alone. Most sites are better off choosing modules one by one.
- Switching a module off does not delete its data. Your redirects, 404 log and settings are still there when you switch it back on.
- Each active module has a **Settings** link on its card that jumps to its section in **Statute SEO > Settings**.

## Related

- [Turn modules on and off](../modules/01-manage-modules.md)
- [Every module at a glance](../modules/02-module-reference.md)
- [Your first-week SEO checklist](09-first-week-checklist.md)
