---
title: Turn modules on and off
slug: manage-modules
category: modules
category_title: Modules
tags: [modules, settings]
order: 1
excerpt: How the Modules page works, what happens when you switch a module on or off, and what "Missing" means on an integration module.
plan: free
screenshots: [modules--manage-modules--01-module-cards.png, modules--manage-modules--02-integrations-missing.png]
updated: 2026-11-14
---

Statute SEO is split into modules, so you only run the features your site needs. You manage them all on one page: **Statute SEO > Modules** ("Pick your modules.").

## Switch a module on or off

1. Go to **Statute SEO > Modules**.
2. Find the module's card and click the switch at its top right.

The change is saved straight away; there is no Save button. The card's label changes between **Active** (green) and **Off**, and the heading shows how many built-in modules are active, for example "7 of 10 active".

![Module cards on the Modules page, some active and some off](../_media/modules--manage-modules--01-module-cards.png)

Menu items and settings sections that belong to a module appear or disappear the next time a page loads. Reload the page to see them.

## What switching a module does

**On:** the module starts working. Depending on the module, that means new output on your site (a sitemap, schema, image alt text), a new menu item (**Redirections**, **Site Auditor**), a new tab in **Status & Tools** (**404 Monitor**, **Instant Indexing**), a new section in **Settings**, or new background jobs.

**Off:** "Disabled modules are removed from the menu and stop their background jobs." The module stops changing your site's output too. Its data is kept: switch it back on and your redirects, 404 log and settings are as you left them.

## Built-in modules and integrations

The page has two groups:

- **Built-in modules** work on any WordPress site. **Enable all** and **Disable all** at the top of this group switch every built-in module in one go. They do not change the integrations.
- **Integrations** work with another plugin: ACF, AMP, bbPress, BuddyPress, WooCommerce and Web Stories.

An integration module whose plugin is not installed and active shows a red **Missing: plugin name** badge, for example "Missing: bbPress". Its switch is greyed out until that plugin is active.

![Integration modules showing Missing badges for plugins that are not installed](../_media/modules--manage-modules--02-integrations-missing.png)

Integration modules switch on by themselves when you activate their partner plugin, for example the WooCommerce module when WooCommerce is active. If you switch one off, Statute SEO remembers your choice and leaves it off.

## Open a module's settings

Each active module that has settings shows a **Settings** link at the bottom of its card. It jumps to the module's section in **Statute SEO > Settings** (or, for Instant Indexing, its tab in **Status & Tools**).

## Import from another SEO plugin

If Statute SEO detects Yoast SEO, Rank Math, All in One SEO, SEOPress or SureRank on your site, the Integrations group also shows an **Import from** card for each, with an **Import** button that opens **Status & Tools > Migrations**. See [Switch to Statute SEO from another SEO plugin](../switching-plugins/01-switching-overview.md).

## Who can change modules

Only administrators can open the Modules page.

## Troubleshooting

- **I switched a module on but its menu item isn't there.** Reload the page. If the module is an integration, check the partner plugin is active (no **Missing** badge).
- **The switch flips back.** The change could not be saved, usually because a security plugin or a lost login blocked the request. Reload the page, log in again if asked, and try again.

## Related

- [Every module at a glance](02-module-reference.md)
- [Turn on the modules you need](../getting-started/04-turn-on-core-modules.md)
- [A quick tour of the Statute SEO menu](../getting-started/03-tour-of-statute-seo.md)
