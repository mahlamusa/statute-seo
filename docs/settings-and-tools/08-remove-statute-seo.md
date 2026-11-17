---
title: Uninstall Statute SEO and your data
slug: remove-statute-seo
category: settings-and-tools
category_title: Settings and tools
tags: [settings, troubleshooting]
order: 8
excerpt: The difference between deactivating and deleting Statute SEO, what "Delete all data on uninstall" removes, and how to remove the plugin cleanly.
plan: free
screenshots: [settings-and-tools--remove-statute-seo--01-danger-zone.png]
updated: 2026-11-17
---

Whether you are troubleshooting, switching plugins or leaving for good, you can turn Statute SEO off without losing anything, or remove it together with its data. This article explains what each option keeps.

## Deactivate: a pause

**Plugins > Installed Plugins > Statute SEO > Deactivate** switches the plugin off but keeps everything.

- Your site stops getting Statute SEO's titles, descriptions, structured data, sitemaps, redirects and other output straight away. WordPress's own title tag and sitemap come back.
- Background jobs are unscheduled.
- All settings, SEO fields on your content, redirects and your Statute Cloud connection are kept. Reactivate and everything is as it was.

Deactivate first if you are testing whether Statute SEO is behind a problem on your site.

## Delete: what is removed by default

**Delete** (shown after you deactivate) removes the plugin's files. By default it also:

- removes Statute SEO's permissions from all user roles,
- clears its queued background jobs.

It **keeps** your settings, the SEO titles, descriptions and keywords on your content, and your Statute Cloud connection details, so reinstalling later picks up where you left off.

## Delete all data on uninstall

To remove Statute SEO's data as well, switch this on **before** you delete the plugin.

1. Go to **Statute SEO > Settings > General** and scroll to the **Danger zone** card at the bottom.
2. Switch on **Delete all data on uninstall**.
3. Click **Save changes**.
4. Deactivate and delete the plugin in **Plugins > Installed Plugins**.

![The Danger zone card with Delete all data on uninstall](../_media/settings-and-tools--remove-statute-seo--01-danger-zone.png)

With this on, deleting the plugin also:

- stops tracking your keywords in rank tracking and disconnects the site from Statute Cloud, so no more daily rank checks are charged,
- deletes all Statute SEO settings, including the encrypted Statute Cloud credentials,
- deletes the SEO fields saved on every post, page, term and user (SEO titles, descriptions, focus keywords, scores, social and schema fields),
- deletes Statute SEO's temporary cached data,
- deletes your Content AI custom templates,
- deletes all eight Statute SEO database tables: the 404 Monitor log, your redirect rules and their hit records, the broken link records, the cached Search Console data, and your Content AI history and chats.

If you want to keep your redirects, export them first (see [Import and export redirects](../redirects/05-import-export-redirects.md)).

On a multisite network, deleting the plugin from the network applies each site's own setting to that site.

**This can't be undone.** If you might come back, or want to copy your SEO titles and descriptions into another plugin, leave the option off: once deleted, that data is gone.

## Before you remove Statute SEO

- **Export your settings** in case you return: [Back up and move your settings](06-import-export-settings.md).
- **Export your redirects** from **Statute SEO > Redirections**, and set them up again in your new plugin. Without them, old addresses you redirected will show "not found" pages. See [Import and export redirects](../redirects/05-import-export-redirects.md).
- **Disconnect Statute Cloud** if you are not using "Delete all data". Otherwise rank tracking keeps using credits for keywords on a site that no longer reports to it. See [Disconnect or reconnect Statute Cloud](../statute-cloud-and-credits/06-disconnect-or-reconnect.md).
- **Install the replacement first**, so your site is never without titles, descriptions and a sitemap.
- **Resubmit your sitemap** in Google Search Console and Bing Webmaster Tools if its address changes.

## Related

- [General settings: links, RSS and category base](01-general-settings.md)
- [Back up and move your settings](06-import-export-settings.md)
- [Install and activate Statute SEO](../getting-started/01-install-statute-seo.md)
