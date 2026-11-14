---
title: My robots.txt changes don't appear
slug: robots-txt-not-applied
category: troubleshooting
category_title: Troubleshooting
tags: [robots, troubleshooting]
order: 3
excerpt: You saved robots.txt in Statute SEO but your-site.com/robots.txt still shows the old content. Check for a physical file, your site's visibility setting and caches.
plan: free
screenshots: []
updated: 2026-11-14
---

You edited robots.txt under **Statute SEO > Status & Tools > Robots.txt Editor**, but `https://your-site.com/robots.txt` still shows something else. The editor shows a badge at the top that tells you which of these causes applies.

## "Physical file present"

WordPress builds robots.txt on the fly only when there is no real `robots.txt` file in your site's root folder. If a file exists, your web server sends it and ignores Statute SEO. The editor becomes read-only and says "A physical robots.txt file exists at the site root."

To fix it:

1. Download the existing `robots.txt` from your site's root folder (with your host's file manager or FTP) and keep a copy.
2. Delete the file from the server.
3. Reload the Robots.txt Editor. The badge changes to **Virtual** and the editor unlocks.
4. Paste in any rules you want to keep and click **Save changes**.

## "Site is private"

If **Settings > Reading > Search engine visibility** ("Discourage search engines from indexing this site") is ticked, WordPress serves a robots.txt that blocks all crawlers, and Statute SEO does not replace it. The editor says "Search engine visibility is set to Hidden."

Untick that box under **Settings > Reading** when the site is ready to go live. Your saved content is then served.

## Caches

Your host, a caching plugin or a CDN may serve a cached robots.txt. Clear them and open the file in a private window.

## The Sitemap or Llms-Txt line is missing

Your saved content replaces only the WordPress default rules. Statute SEO adds the `Sitemap:` line while the Sitemap module is on, and the `Llms-Txt:` line while llms.txt is on. If a line is missing, check that the module or setting is on in **Statute SEO > Modules** or **Statute SEO > Settings > llms.txt**, then clear your caches.

## Related

- [Edit robots.txt](../sitemaps-and-indexing/04-robots-txt-editor.md)
- [Submit your sitemap to Google and Bing](../sitemaps-and-indexing/03-submit-sitemap.md)
