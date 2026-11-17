---
title: Run the setup wizard
slug: setup-wizard
category: getting-started
category_title: Getting started
tags: [setup, settings, migration]
order: 2
excerpt: The four-step setup wizard picks the content Statute SEO optimises, imports data from your old SEO plugin and offers to connect Statute Cloud. Here is what each step does.
plan: free
screenshots: [getting-started--setup-wizard--01-welcome.png, getting-started--setup-wizard--02-post-types.png, getting-started--setup-wizard--03-migration.png, getting-started--setup-wizard--04-complete.png, getting-started--setup-wizard--05-complete-not-connected.png]
updated: 2026-11-17
---

The setup wizard opens automatically the first time an administrator visits a Statute SEO page. It has four steps: **Welcome**, **Post Types**, **Migration** and **Complete**. It takes about two minutes, and every choice can be changed later.

## Step 1: Welcome

The first screen explains what the wizard does and lists three things Statute SEO helps with: AI optimisation, the site auditor and migrations from other SEO plugins.

![Step 1 of the setup wizard: Welcome to Statute SEO](../_media/getting-started--setup-wizard--01-welcome.png)

Click **Get Started**.

## Step 2: Choose the post types to optimise

"Which post types should we optimize?" lists every public content type on your site, such as Posts, Pages, Media and, on a WooCommerce shop, Products. Posts and Pages are switched on by default, and so is Landing Pages on a site with Elementor landing pages.

![Step 2: switch on the content types Statute SEO should score and audit](../_media/getting-started--setup-wizard--02-post-types.png)

1. Switch on each content type you want Statute SEO to work on.
2. Click **Continue**. Your choice is saved straight away. **Continue** stays disabled until at least one type is on.

The types you pick here are the ones Statute SEO:

- gives an SEO score and audits,
- shows SEO columns in their admin lists (for example **Posts > All Posts**),
- includes in your XML sitemap.

Most sites should leave Media off: attachment pages rarely deserve their own place in search results. Switch on Products if you run a WooCommerce shop.

You can change this later in **Statute SEO > Settings > Optimization**. See [Choose which post types to optimise](../settings-and-tools/02-choose-post-types.md).

## Step 3: Import from another SEO plugin

"Import from another SEO plugin?" scans your site for Yoast SEO, Rank Math, All in One SEO, SEOPress and SureRank.

- If it finds one, it lists the plugin with an **Import** button and a progress bar while the import runs.
- If it finds none, it shows "No competing SEO plugins detected. You can skip this step."

![Step 3: the wizard found Yoast SEO and Rank Math, each with an Import button](../_media/getting-started--setup-wizard--03-migration.png)

Keep your old SEO plugin active until the import has finished. The import copies the titles, descriptions, focus keywords and other SEO data from your posts and terms, and fills only fields that are still empty in Statute SEO, so nothing you already set is overwritten. Settings are treated the same way: only settings you have not changed from their defaults are filled in, and your module switches are left alone. Redirects from Rank Math and SureRank are added to Statute SEO's Redirections. Each plugin brings slightly different data; see [Switch to Statute SEO from another SEO plugin](../switching-plugins/01-switching-overview.md) before you click **Import**.

Not ready to import? Click **Skip for now**. You can run the same import later from **Statute SEO > Status & Tools > Migrations**.

## Step 4: Complete

"You're all set." The page confirms that the core modules, such as the sitemap, redirections and schema, are already on. The suggested next step is connecting Statute Cloud, which is optional.

- **Not connected yet:** a **Connect Statute Cloud** card says the connection unlocks AI optimisation, keyword research and bulk content generation, and that new Statute Cloud accounts get 100 free credits. Click **Connect Statute Cloud** to start, or ignore it: "You can also connect later from the AI page."
- **Already connected:** the card shows "Connected to Statute Cloud" with the account email, your plan and your credit balance, plus **Reconnect** and **Disconnect** links.

![Step 4 on a site that is not connected: the Connect Statute Cloud card with the free credit offer](../_media/getting-started--setup-wizard--05-complete-not-connected.png)

![Step 4: setup complete, with the Statute Cloud connection shown](../_media/getting-started--setup-wizard--04-complete.png)

Finish with one of three buttons:

| Button | Where it takes you |
|---|---|
| **Run first audit** | **Statute SEO > Site Auditor**, to check every page at once |
| **Configure modules** | **Statute SEO > Modules**, to switch features on or off |
| **Go to Dashboard →** | **Statute SEO > Dashboard** |

All three mark the wizard as finished, so it does not open again.

**Run first audit** needs the Site Auditor module, which is on by default on new installs. If you switched it off, use **Configure modules** instead and switch it on first.

## Skip the wizard

The **Post Types** and **Migration** steps each have a **Skip for now** button that moves to the next step without saving that step. Nothing is lost by skipping: every option in the wizard is also in the Settings, Modules and Status & Tools screens.

## Run the wizard again

Go to **Statute SEO > Settings** and click **Run setup wizard** at the top right. The wizard opens with your current choices. Running it again does not reset any settings.

## Troubleshooting

- **The wizard keeps opening.** It opens on every Statute SEO page until you reach the last step and click one of its buttons. Click **Go to Dashboard →** to finish.
- **Continue is greyed out on the Post Types step.** Switch on at least one content type.
- **No post types are listed.** Statute SEO shows public post types only. If a custom post type is missing, check with its developer that it is registered as public.

## Related

- [Install and activate Statute SEO](01-install-statute-seo.md)
- [Connect Statute Cloud and get free credits](07-connect-statute-cloud.md)
- [Turn on the modules you need](04-turn-on-core-modules.md)
- [Run your first site audit](08-run-your-first-site-audit.md)
