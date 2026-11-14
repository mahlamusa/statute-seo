---
title: See how often a redirect is used
slug: redirect-hits
category: redirects
category_title: Redirects and 404s
tags: [redirects, settings]
order: 4
excerpt: Every redirect counts its hits. Open the hit log to see when it was used, by which browser or bot, and from which page.
plan: free
screenshots: [redirects--redirect-hits--01-hits-modal.png]
updated: 2026-11-14
---

Each redirect in **Statute SEO > Redirections** counts how often it is used. That tells you which old links still get traffic and which redirects you could tidy up.

## The hit count

On the Redirections page:

- **Hits** shows how many times each redirect was used.
- **Last Accessed** shows when it was last used.
- **Total Hits** at the top adds up all redirects.

## The hit log

1. On the redirect's row, click the **View Hits** icon (the list icon).
2. The **Hits for /your-source/** window lists each visit with:
   - **Date**
   - **IP Hash**: a one-way hash of the visitor's IP address. The address itself is not stored.
   - **User Agent**: the browser or bot that followed the redirect.
   - **Referer**: the page that linked to the old address, when the browser sends it.

![The hit log window for a redirect](../_media/redirects--redirect-hits--01-hits-modal.png)

Use the **Referer** column to find sites that still link to the old address, and ask them to update the link.

## Hit log settings

Go to **Statute SEO > Settings > Redirections**:

| Setting | Default | What it does |
|---|---|---|
| **Log redirect hits** | On | Keeps the detailed hit log. Turn it off to keep only the hit count. |
| **Hit-log retention (days)** | 30 | Log entries older than this are deleted by a daily background job. The hit count is kept. |
| **Cache active redirect list** | On | Keeps the list of active redirects in memory for up to an hour, so a page load does not need a database query. Statute SEO clears it whenever you add, change or delete a redirect. |

## Privacy

The hit log stores a hashed IP address, the user agent and the referring page. If your privacy policy lists what your site collects, include this, or turn off **Log redirect hits**.

## Related

- [Create a redirect](01-create-a-redirect.md)
- [Import and export redirects](05-import-export-redirects.md)
