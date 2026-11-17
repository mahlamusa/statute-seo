---
title: "After you switch: checklist"
slug: after-switching
category: switching-plugins
category_title: Switching plugins
tags: [migration, setup, redirects, sitemap]
order: 7
excerpt: Seven checks to run after importing from another SEO plugin, so your titles, redirects and sitemap carry on working and your rankings are safe.
plan: free
screenshots: []
updated: 2026-11-17
---

An import moves your data, but a few things are worth checking by hand before you remove the old plugin. Work through this list in order.

## 1. Compare titles and descriptions

1. Pick five to ten important pages: the homepage, your top posts and a category page.
2. Open each one on the front end and view its source. Note the `<title>` and `<meta name="description">`.
3. Compare them with what the old plugin printed (deactivate Statute SEO briefly on a staging copy, or use the notes you made before switching).
4. Fix any differences in the page's SEO drawer, or in **Statute SEO > Settings > Titles & Meta** for templates.

Also check the homepage title and description in **Settings > Titles & Meta > Homepage**, and the title separator in **Site identity & title formatting**.

## 2. Switch on the modules you need

Imports do not change your modules. On a new install, **Sitemap**, **Rich Snippet**, **Redirections**, **404 Monitor**, **Site Auditor**, **Link Counter** and **Content AI writer** are already on, and **WooCommerce** and the other integration modules are on while their plugin is active. Go to **Statute SEO > Modules** and check that the features you used in the old plugin are on, and switch on the optional ones you need, such as **Instant Indexing**, **Local SEO**, **Image SEO** or **Role Manager**.

## 3. Check your redirects

- **From Rank Math or SureRank:** open **Statute SEO > Redirections** and check the imported redirects. Test two or three by visiting the old address.
- **From Yoast SEO, All in One SEO or SEOPress:** their redirects are not imported. Recreate the ones you still need in **Statute SEO > Redirections** before you deactivate the old plugin, or they stop working.

Keep the **404 Monitor** module on (it is on by default) and check its log for the first few weeks to catch any address you missed.

## 4. Check your sitemap

1. Make sure the **Sitemap** module is on.
2. Open `https://your-site.com/sitemap_index.xml` and check that it lists your posts, pages and categories.
3. In Google Search Console and Bing Webmaster Tools, submit the new sitemap address if it differs from the old one (Yoast and Rank Math also use `/sitemap_index.xml`).

## 5. Deactivate the old SEO plugin

Two SEO plugins print two sets of titles, meta tags and structured data. Once the checks above look right:

1. Go to **Plugins** and deactivate the old SEO plugin.
2. View the source of a page and check that only Statute SEO's tags are left (look for the `Statute SEO` comments in the head).
3. Keep the old plugin installed, but inactive, for a few weeks in case you need to look something up. Then delete it.

## 6. Run a site audit

Go to **Statute SEO > Site Auditor** and click **Run new audit**. It scores every page with Statute SEO's checks, which differ from the old plugin's, so do not worry if the numbers change. Work through the pages with the lowest scores first.

## 7. Watch Search Console for a few weeks

Connect Google Search Console in **Statute SEO > Search Console** (needs Statute Cloud) and watch clicks, impressions and index coverage for the next few weeks. A sudden drop on a page usually points to a missing redirect, a changed title or a page that became `noindex`.

## Related

- [Switch to Statute SEO from another SEO plugin](01-switching-overview.md)
- [Turn on the modules you need](../getting-started/04-turn-on-core-modules.md)
- [Create a redirect](../redirects/01-create-a-redirect.md)
- [Set up XML sitemaps](../sitemaps-and-indexing/01-xml-sitemaps.md)
- [Use the Site Auditor](../dashboard/04-site-auditor.md)
- [Connect Google Search Console](../search-console/01-connect-search-console.md)
