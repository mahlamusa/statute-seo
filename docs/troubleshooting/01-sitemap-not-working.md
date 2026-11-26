---
title: My sitemap shows a 404
slug: sitemap-not-working
category: troubleshooting
category_title: Troubleshooting
tags: [sitemap, troubleshooting]
order: 1
excerpt: Fix a sitemap that shows "page not found", your homepage, or an old version. Check the Sitemap module, your permalinks, caching and stray files.
plan: free
screenshots: []
updated: 2026-11-14
---

Your sitemap lives at `https://your-site.com/sitemap_index.xml`, or at `https://your-site.com/?statute_seo_sitemap=index` when your site uses **Plain** permalinks. If that address shows a "page not found" error, your homepage, or content that is out of date, work through the checks below in order.

## 1. Check that the Sitemap module is on

Statute SEO only serves sitemaps while the **Sitemap** module is on.

The Sitemap module is on by default on new installs, but it can be switched off.

1. Go to **Statute SEO > Modules**.
2. Find **Sitemap** under the built-in modules and make sure its switch is on.
3. Open `https://your-site.com/sitemap_index.xml` again.

## 2. Refresh your permalinks

With any permalink structure other than **Plain**, the sitemap addresses are WordPress rewrite rules. If another plugin or a migration reset those rules, the sitemap addresses stop working.

1. Go to **Settings > Permalinks** in WordPress.
2. Click **Save Changes** without changing anything. This rebuilds the rewrite rules.

## 3. Check the address

- The index is `sitemap_index.xml`, with an underscore.
- Sub-sitemaps use hyphens, for example `sitemap-post-1.xml` or `sitemap-category-1.xml`. The number is the page of the sitemap.
- A post type only has a sitemap when it is chosen under **Statute SEO > Settings > Optimization > Post types**. A sitemap for any other post type returns a 404.
- The authors sitemap (`sitemap-author-1.xml`) only exists when **Authors sitemap** is on under **Statute SEO > Settings > Sitemap**.
- The old WordPress address `/wp-sitemap.xml` redirects to `sitemap_index.xml` while the Sitemap module is on. That is expected.

## 4. Clear caches

Statute SEO keeps each sitemap for up to 12 hours, and clears that copy whenever you publish, update or delete content, terms or users, or activate or deactivate a plugin. If the sitemap still looks old:

- Clear your caching plugin, your host's page cache and any CDN (such as Cloudflare). They may keep an old copy, or a cached 404, of the XML file.
- Save any post to clear Statute SEO's own copy.

## 5. Look for a real file on the server

If a file called `sitemap_index.xml` (or `sitemap.xml` from an old plugin) sits in your site's root folder, your web server sends that file instead of the one Statute SEO builds. Remove or rename the old file using your host's file manager or FTP.

## 6. Turn off other sitemap plugins

Running another SEO or sitemap plugin at the same time can claim the same addresses. Turn off the sitemap feature in the other plugin, or deactivate it once you have moved to Statute SEO.

## Still not working?

Open `https://your-site.com/robots.txt`. When the sitemap works, it contains a `Sitemap:` line pointing at your index (unless you replaced the robots.txt content yourself). If your site is set to discourage search engines under **Settings > Reading**, WordPress does not add that line.

## Related

- [Set up XML sitemaps](../sitemaps-and-indexing/01-xml-sitemaps.md)
- [Submit your sitemap to Google and Bing](../sitemaps-and-indexing/03-submit-sitemap.md)
- [Edit robots.txt](../sitemaps-and-indexing/04-robots-txt-editor.md)
