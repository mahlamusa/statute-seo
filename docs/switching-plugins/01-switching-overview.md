---
title: Switch to Statute SEO from another SEO plugin
slug: switching-overview
category: switching-plugins
category_title: Switching plugins
tags: [migration, setup]
order: 1
excerpt: Bring your titles, descriptions, focus keywords and settings across from Yoast SEO, Rank Math, All in One SEO, SEOPress or SureRank in one background import.
plan: free
screenshots: [switching-plugins--switching-overview--01-migrations-tab.png]
updated: 2026-11-14
---

You do not have to start from scratch when you move to Statute SEO. The built-in importer copies the SEO work you did in your old plugin, such as custom titles, meta descriptions, focus keywords and social settings, into Statute SEO, then you can switch the old plugin off.

## Supported plugins

| Plugin | Post and term data | Settings | Redirects | Details |
|---|---|---|---|---|
| Yoast SEO | Yes | Yes | No | [Import from Yoast SEO](02-import-from-yoast.md) |
| Rank Math | Yes, plus author data | Yes | Yes | [Import from Rank Math](03-import-from-rank-math.md) |
| All in One SEO | Yes | Yes | No | [Import from All in One SEO](04-import-from-aioseo.md) |
| SEOPress | Yes | Yes | No | [Import from SEOPress](05-import-from-seopress.md) |
| SureRank | Yes, plus author data | Yes | Yes | [Import from SureRank](06-import-from-surerank.md) |

## Before you start

- **Back up your site**, including the database. The import writes to many posts at once.
- **Keep the old plugin installed and active until the import has finished.** Statute SEO only offers an import for SEO plugins that are active, and some importers read data the old plugin provides while the job runs. The Migrations tab reminds you of this at the top.
- Run the import on a staging copy first if your site is large or busy.

The importer never deletes anything from the old plugin. Its data stays in your database until you remove that plugin.

## Where to start the import

You can start an import from three places. They all run the same import.

- **The setup wizard.** The **Migration** step ("Import from another SEO plugin?") lists the SEO plugins it finds.
- **Statute SEO > Status & Tools > Migrations.** This is the main place, and it keeps a history of every import.
- **Statute SEO > Modules.** Each detected SEO plugin has an **Import from …** card under **Integrations**. Its **Import** button opens the Migrations tab.

The **Migrations** tab is always available in **Status & Tools**, whichever modules you have switched on.

## Run the import

1. Go to **Statute SEO > Status & Tools** and open the **Migrations** tab.
2. Under **Detected SEO Plugins**, find your old plugin. If it is missing, check that it is active and click **Rescan**.
3. Click **Migrate** on its row.
4. In the **Confirm Migration** dialog, choose what to bring across:
   - **Migrate post and term data**: the SEO data stored on each post, term and author (title, description, focus keywords, social titles and images, robots settings, canonical URL and so on). For Rank Math it also brings the redirects and the 404 log, and for SureRank the redirects; the dialog says which apply to your plugin.
   - **Migrate plugin settings**: the site-wide settings that have a Statute SEO equivalent, such as the title separator, title and description templates, social defaults and webmaster verification codes. Your enabled modules are not changed.
5. Click **Start Migration**. The import runs in the background and its row shows progress (**Migrating data… n%**). You can leave the page.
6. When it finishes, the import appears under **Migration History** with a summary, for example "120 posts, 38 terms, 14 settings migrated."

![The Migrations tab: Yoast SEO and Rank Math under Detected SEO Plugins, each with what it imports and a Migrate button, and Migration History](../_media/switching-plugins--switching-overview--01-migrations-tab.png)

Each plugin's row lists what its importer brings across, after **Imports:** (for example "SEO titles, Meta descriptions, Focus keywords, …, Redirects, 404 logs, Plugin settings"), and the **Confirm Migration** dialog repeats the list.

The import never overwrites your work in Statute SEO:

- **Posts, terms and authors.** Only fields that are still empty in Statute SEO receive imported data. An on/off flag you switched off yourself, such as noindex or "exclude from sitemap", is not switched back on by an import.
- **Settings.** Every setting that is still at its default value is filled from the old plugin, even if you have already been through the setup wizard. A setting you changed yourself, including one you switched off or emptied on purpose, is kept.
- **Modules.** Your module choices are never changed by an import. Switch on the modules you need in **Statute SEO > Modules**.

## What changes in the text

Template variables are converted to Statute SEO's format, so a Yoast title such as `%%title%% %%sep%% %%sitename%%` arrives as `%title% %sep% %sitename%`.

## After the import

1. Open a few posts in the SEO drawer and compare their title and description with the old plugin.
2. Work through [After you switch: checklist](07-after-switching.md).
3. When you are happy, deactivate the old SEO plugin. Running two SEO plugins at once prints duplicate titles, meta tags and structured data.

## Troubleshooting

- **"No other SEO plugins were found on this site."** The old plugin is not active. Activate it and click **Rescan**.
- **"Detection failed — could not scan for installed SEO plugins."** Click **Retry**. If it keeps failing, check **Status & Tools > Logs** for errors.
- **The import seems stuck.** Imports run as background jobs. Check **Status & Tools > Scheduled Actions** for pending migration jobs; WordPress runs them when the site gets traffic or when WP-Cron runs.

## Related

- [Run the setup wizard](../getting-started/02-setup-wizard.md)
- [After you switch: checklist](07-after-switching.md)
- [Logs and scheduled actions](../settings-and-tools/07-logs-and-scheduled-actions.md)
- [Export and import Statute SEO settings](../settings-and-tools/06-import-export-settings.md)
