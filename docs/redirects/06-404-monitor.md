---
title: Track 404 errors
slug: 404-monitor
category: redirects
category_title: Redirects and 404s
tags: [404, redirects, modules]
order: 6
excerpt: The 404 Monitor logs every address on your site that returns "page not found", so you can find broken links and fix them with redirects.
plan: free
screenshots: [redirects--404-monitor--01-logs.png, redirects--404-monitor--02-settings.png]
updated: 2026-11-14
---

A 404 error is what visitors (and search engines) get when they open an address on your site that does not exist. Common causes are a renamed page, a mistyped link on another site, or an old URL from before a redesign. The **404 Monitor** records each of these addresses and how often it is hit.

## Check the 404 Monitor is on

The **404 Monitor** module is on by default on new installs. If the **404 Monitor** tab is missing under **Statute SEO > Status & Tools**, go to **Statute SEO > Modules** and switch on **404 Monitor**.

## See the log

Go to **Statute SEO > Status & Tools** and click the **404 Monitor** tab. The **404 Logs** sub-tab shows:

- **Total 404s**, **Active** (not dealt with yet) and **Redirected** counts.
- **Top 404 URIs**: the most-hit missing addresses.
- A table with **URI**, **Hits**, **Status**, **Redirect**, **Created** and **Actions**.

![The 404 Monitor log with stats, top URIs and the log table](../_media/redirects--404-monitor--01-logs.png)

Each address is logged once; further visits add to its **Hits**. Addresses that a redirect handles are not logged as 404s: the 404 Monitor only records requests that no redirect picked up. Use the search box (**Search by URI…**), the status filter (**Active**, **Redirected**, **Ignored**) and the sort options (**Sort by Hits**, **Sort by Date**, **Sort by URI**) to find the ones that matter. **Refresh** reloads the list.

Start with the addresses that have the most hits: they are the ones people and search engines actually try to reach.

## Deal with each address

The **Actions** column has an icon button for each action (hover over an icon to see its name):

- **Set redirect** or **Promote to Redirect**: send the address to a working page. See [Turn 404s into redirects](07-fix-404s.md).
- **Ignore**: mark it as dealt with when no action is needed (for example, a bot probing for files that never existed). An ignored entry stays ignored; further visits only add to its **Hits**.
- **Delete**: remove the entry. If the address is hit again, it is logged again.

To act on many entries, tick them and use the bulk buttons. **Clear All Logs** empties the whole log after you confirm "Clear ALL 404 logs? This cannot be undone."

## What is not logged

Statute SEO always skips:

- addresses under `/wp-admin/`, `/wp-includes/` and `/wp-content/`, plus `/favicon.ico` and `/robots.txt`,
- static files ending in `.php`, `.css`, `.js`, `.png`, `.jpg`, `.jpeg`, `.gif`, `.svg`, `.ico`, `.woff`, `.woff2`, `.ttf` or `.eot`,
- your homepage address.

## Settings

Click the **Settings** sub-tab of the 404 Monitor.

![The 404 Monitor Settings sub-tab](../_media/redirects--404-monitor--02-settings.png)

| Setting | Default | What it does |
|---|---|---|
| **Log Mode** | Simple (URI only) | **Simple** records the address and hit count. **Advanced (full details)** also records the referring page and the user agent of the first visit. |
| **Ignore Query Parameters** | On | Treats `/page?foo=bar` and `/page?baz=qux` as the same address, so the log is not flooded with tracking parameters. |
| **Exclude Patterns** | `/wp-admin/`, `/wp-includes/`, `/favicon.ico` | Addresses containing any of these texts are not logged. One per line. Matching ignores upper and lower case. |
| **Maximum Log Entries** | 1000 | When the log grows past this, the oldest active entries are deleted. Redirected and ignored entries are kept. |

Click **Save Settings**.

Tip: add patterns for addresses bots probe all the time, such as `/xmlrpc` or `.env`, to keep the log useful.

## Related

- [Turn 404s into redirects](07-fix-404s.md)
- [Create a redirect](01-create-a-redirect.md)
- [Broken link detection](../settings-and-tools/03-broken-link-detection.md)
