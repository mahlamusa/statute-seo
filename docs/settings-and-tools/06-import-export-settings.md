---
title: Back up and move your settings
slug: import-export-settings
category: settings-and-tools
category_title: Settings and tools
tags: [settings, migration]
order: 6
excerpt: Export your Statute SEO settings to a JSON file to keep a backup or copy them to another site, and import a file to restore them.
plan: free
screenshots: [settings-and-tools--import-export-settings--01-export.png, settings-and-tools--import-export-settings--02-import.png]
updated: 2026-11-17
---

Once your settings are how you want them, save a copy. You can restore it after a mistake, or import it on a new site to start from the same setup. Both happen in **Statute SEO > Status & Tools > Import / Export**.

## Export your settings

1. Go to **Statute SEO > Status & Tools** and click **Import / Export**.
2. Under **Export Settings**, every settings group is ticked. Untick the groups you don't want, or click **Deselect all** and tick only the ones you need.
3. Click **Download Export**.

Your browser downloads a file named like `statute-seo-settings-2026-11-14.json`. Keep it somewhere safe.

![Export Settings with every group ticked, including Images and AI templates](../_media/settings-and-tools--import-export-settings--01-export.png)

The groups match the sections of **Statute SEO > Settings**, plus:

- **Content AI**: your AI settings from the AI page (voice profiles are not part of the export),
- **Modules**: which modules are switched on.
- **Images**: the house style for AI images from the AI page.
- **AI templates**: your Content AI custom templates. This group shows only to users with the **Manage AI templates** permission. Importing updates templates that came from an earlier import instead of copying them. See [Create custom templates](../content-ai/04-content-ai-custom-templates.md).

## What is not in the export

The file holds settings only. It does not include:

- the SEO titles, descriptions, keywords and other fields saved on your posts, pages, terms and users;
- redirects, the 404 log and the IndexNow history;
- your robots.txt content and role permissions;
- your Statute Cloud connection and Google Search Console connection;
- secret values such as the IndexNow API key. A site that imports the file keeps its own key.

To move redirects, use the export on the Redirections screen. See [Import and export redirects](../redirects/05-import-export-redirects.md).

## Import settings

Importing replaces the current values of every group in the file. Export the current settings first if you might want them back.

1. Go to **Statute SEO > Status & Tools > Import / Export**.
2. Under **Import Settings**, drop the `.json` file onto the box, or click it and choose the file. Only `.json` files up to 1 MB that were exported from Statute SEO are accepted.
3. Check the line that says how many groups are ready to import.
4. Click **Import Settings**.
5. Confirm with **Overwrite Settings** in the "Overwrite current settings?" window. This can't be undone.

![Import Settings](../_media/settings-and-tools--import-export-settings--02-import.png)

You see "Settings imported." If some values didn't fit (for example, a setting from a newer version of Statute SEO that this site doesn't have), they are skipped and you see "Settings imported with warnings."

If you imported the **Modules** group, reload the page to see the menu items for the modules it switched on.

## Error messages

| Message | Meaning |
|---|---|
| Only .json files are accepted. | Choose the `.json` file you downloaded. |
| File is larger than 1 MB. | This isn't a Statute SEO settings export, which is much smaller. |
| This file was not exported from Statute SEO. | The file is valid JSON but from another plugin. To bring in settings from another SEO plugin, use [Migrations](../switching-plugins/01-switching-overview.md). |
| The uploaded file is not valid JSON. | The file is damaged or was edited. Download a fresh export. |

## Related

- [Uninstall Statute SEO and your data](08-remove-statute-seo.md)
- [Switch to Statute SEO from another SEO plugin](../switching-plugins/01-switching-overview.md)
- [Import and export redirects](../redirects/05-import-export-redirects.md)
