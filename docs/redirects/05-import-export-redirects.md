---
title: Import and export redirects
slug: import-export-redirects
category: redirects
category_title: Redirects and 404s
tags: [redirects, migration]
order: 5
excerpt: Back up your redirects to a JSON file, move them to another site, or restore them. Redirects that already exist are skipped.
plan: free
screenshots: [redirects--import-export-redirects--01-panel.png]
updated: 2026-11-14
---

You can download all your redirects as a JSON file and import them on the same or another site running Statute SEO. Use it to back up before a big change, or to copy redirects from staging to live.

## Export your redirects

1. Go to **Statute SEO > Redirections**.
2. Click **Import / Export**.
3. Click **Download Export · N redirects**. Your browser saves a file named like `statute-seo-redirections-2026-11-14.json`.

![The Import / Export Redirects panel](../_media/redirects--import-export-redirects--01-panel.png)

The file contains each redirect's source, target, code, status and position. It does not include hit counts or the hit log.

## Import redirects

1. Go to **Statute SEO > Redirections** and click **Import / Export**.
2. Drop the JSON file onto the box, or click it to choose the file. Only `.json` files up to 1 MB are accepted.
3. Check the preview. It shows how many redirects are ready to import and the first few of them.
4. Click **Import Redirects**, then confirm.

When the import finishes you see "Redirects imported successfully." with counts:

- **Created**: new redirects added.
- **Skipped**: redirects whose source URL already exists on this site. Existing redirects are never overwritten.
- **Errors**: rows that could not be saved, with the row number and reason.

Each imported redirect keeps the status (active or inactive) it had in the file, or is added as active when the file gives none.

## File format

The file is a JSON list of redirects (or an object with a `redirects` list). Each redirect needs `source_url` (starting with `/`) and `header_code` (301, 302, 307, 410 or 451). `target_url` is needed for 301, 302 and 307. `status` and `position` are optional.

```json
[
  {
    "source_url": "/old-page/",
    "target_url": "/new-page/",
    "header_code": 301,
    "status": "active",
    "position": 0
  }
]
```

If the file is not valid, you see a message such as "The uploaded file is not valid JSON." or "One or more entries are missing required fields (source_url, header_code)." and nothing is imported.

## Moving from another SEO plugin

To bring over settings and post data from another SEO plugin, use **Statute SEO > Status & Tools > Migrations** instead. See [Switch from another SEO plugin](../switching-plugins/01-switching-overview.md).

## Related

- [Create a redirect](01-create-a-redirect.md)
- [Import and export settings](../settings-and-tools/06-import-export-settings.md)
