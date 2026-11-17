---
title: Install and activate Statute SEO
slug: install-statute-seo
category: getting-started
category_title: Getting started
tags: [setup, modules]
order: 1
excerpt: Check the requirements, install Statute SEO from your WordPress dashboard and open it for the first time to start the setup wizard.
plan: free
screenshots: [getting-started--install-statute-seo--01-plugins-row.png]
updated: 2026-11-17
---

Statute SEO is a free WordPress plugin. Installing it takes a minute, and the first time you open it a short setup wizard helps you choose what to optimise.

## Before you start

Your site needs:

- WordPress 6.9 or later
- PHP 8.1 or later
- An administrator account (only administrators can install plugins and run the setup wizard)

You do not need a Statute Cloud account to use Statute SEO. Statute Cloud is only needed for the AI tools, rank tracking and Search Console data, and you can connect it later.

## Install the plugin

1. In your WordPress dashboard, go to **Plugins > Add New Plugin**.
2. If you downloaded Statute SEO as a `.zip` file, click **Upload Plugin**, choose the file and click **Install Now**. Otherwise, search for "Statute SEO" and click **Install Now** on its card.
3. When the installation finishes, click **Activate**.

Statute SEO now appears in **Plugins > Installed Plugins**, and a new **Statute SEO** item appears in the admin menu.

![The Statute SEO row in the Installed Plugins list after activation](../_media/getting-started--install-statute-seo--01-plugins-row.png)

## Open Statute SEO for the first time

Click **Statute SEO** in the admin menu. The first time an administrator opens any Statute SEO page, the plugin takes them to the setup wizard instead. Work through the four steps, or skip it; the wizard does not appear again once it is finished or skipped.

Follow [Run the setup wizard](02-setup-wizard.md) for a step-by-step guide.

## What activation does

Activation prepares the plugin's settings and database tables. It does not change your existing content, titles or descriptions, and it does not contact Statute Cloud.

On a new install, the core modules (for example sitemaps, redirects and the Site Auditor) are switched on for you, and integration modules such as WooCommerce switch on automatically when their partner plugin is active. You can change any of them later in **Statute SEO > Modules**. See [Turn on the modules you need](04-turn-on-core-modules.md).

## Troubleshooting

- **"Statute SEO requires the Action Scheduler library, which is missing from vendor/. Reinstall Composer dependencies."** The plugin files are incomplete. Delete the plugin and install it again from a fresh download.
- **The Statute SEO menu is missing.** Check that the plugin is active in **Plugins > Installed Plugins**, and that you are logged in as an administrator. Some Statute SEO screens need administrator rights.
- **You switched from another SEO plugin.** Keep the old plugin active until you have imported its data in the wizard's Migration step or in **Statute SEO > Status & Tools > Migrations**. See [Switch to Statute SEO from another SEO plugin](../switching-plugins/01-switching-overview.md).

## Related

- [Run the setup wizard](02-setup-wizard.md)
- [A quick tour of the Statute SEO menu](03-tour-of-statute-seo.md)
- [Your first-week SEO checklist](09-first-week-checklist.md)
- [Uninstall Statute SEO and your data](../settings-and-tools/08-remove-statute-seo.md)
