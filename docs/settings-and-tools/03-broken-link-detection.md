---
title: Find and fix broken links
slug: broken-link-detection
category: settings-and-tools
category_title: Settings and tools
tags: [broken-links, settings, site-audit]
order: 3
excerpt: Statute SEO checks the links in your posts when you save them and in a daily background scan. See broken links per post in the SEO drawer and across the site in the Site Auditor.
plan: free
screenshots: [settings-and-tools--broken-link-detection--01-settings.png, settings-and-tools--broken-link-detection--02-drawer-links-tab.png, dashboard--site-auditor--04-broken-links.png]
updated: 2026-11-26
---

Links that lead nowhere frustrate readers and waste the attention search engines give your site. Statute SEO checks the links inside your posts and pages and tells you which ones are broken. Broken link detection is on by default for links within your own site and needs no module. Links and images on other sites are checked only once you turn on **Check links and images on other sites**.

## How links are checked

- **When you save a post**, its links are queued for a check in the background.
- **Every day**, a background scan works through older posts, a batch at a time, so every post is checked over time.

A link counts as broken when the page it points to returns an error (a 4xx or 5xx status such as 404 Not Found or 500), takes longer than 10 seconds to answer, or can't be reached at all (for example, the domain no longer exists). Statute SEO asks for the page headers first and, if a server refuses that, loads the page.

Each address's result is remembered for a few days, so a link that appears in many posts is only checked once in that time.

The posts checked are those of the post types you optimise (**Settings > Optimization**).

## Settings

Go to **Statute SEO > Settings > Broken Link Detection** (under **Tools**).

![Broken link detection settings](../_media/settings-and-tools--broken-link-detection--01-settings.png)

| Setting | Default | What it does |
|---|---|---|
| **Enable broken link detection** | On | Checks links on save and in the daily scan. Turn it off to stop all checks. |
| **Check links and images on other sites** | Off | Also checks links to other sites, and lets the SEO audit check images hosted on other sites (content images and the social sharing image), which sends a request to each of those sites. Leave it off to check only links and images on your own site; the audit then reports images on other sites as not checked. |
| **Posts scanned per daily batch** | 50 | The most posts the daily scan checks in one run. Lower it on slow or shared hosting. |
| **URL result cache (days)** | 7 | How long a checked address's result is reused before it is checked again. |

Click **Save changes** after changing anything.

## See broken links in a post

1. Open the post in the editor and click the SEO score chip to open the SEO drawer.
2. Click the **Links** tab.

The **Broken link detection** card says "No broken links detected" or "Broken links found in this post", with a count. Under **Detected issues**, each broken link shows its address, the status code (or the error) and when it was last checked.

![The Links tab showing one broken link that returned 404](../_media/settings-and-tools--broken-link-detection--02-drawer-links-tab.png)

- **Recheck** next to a link checks that one address again straight away.
- **Recheck all links** queues a fresh check of every link in the post. Click **Refresh** after a short wait to see the result.

## See broken links across the site

**Statute SEO > Site Auditor** has a **Pages with broken links** card listing every post with broken links, how many each has, and an **Edit** link.

![The Pages with broken links card in the Site Auditor](../_media/dashboard--site-auditor--04-broken-links.png)

The count also appears in the daily summary sent to the Hub when your site is connected to Statute Cloud.

## Fix a broken link

1. Open the post and find the link (search the editor for the address).
2. Do one of these:
   - point it at the right address, if the page moved;
   - link to a different page that covers the same thing;
   - remove the link and keep the text.
3. Update the post. Saving queues a new check, and a fixed link drops off the list.

If the broken link points to a page on your own site that you deleted or moved, consider adding a redirect, so visitors and search engines who still use the old address land somewhere useful. See [Create a redirect](../redirects/01-create-a-redirect.md).

## Things to know

- Some sites block automated checks and answer with an error even though the page works in a browser. If a link opens fine for you, it is safe to leave it.
- A site that is down for a few minutes when the check runs shows as broken until the next check. Use **Recheck** to confirm.
- Links in menus, widgets and theme templates are not checked; only links in post content.
- The editor's SEO checklist also checks for broken links in its **Links** group: it says "All links are functional." or how many links return a 4xx/5xx error.

## Related

- [Check a post's links](../editor/09-links-tab.md)
- [Audit your whole site](../dashboard/04-site-auditor.md)
- [Track 404 errors](../redirects/06-404-monitor.md)
- [Check logs and background jobs](07-logs-and-scheduled-actions.md)
