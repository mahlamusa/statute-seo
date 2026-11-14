---
title: My SEO title doesn't show on the site
slug: title-not-changing
category: troubleshooting
category_title: Troubleshooting
tags: [titles, troubleshooting]
order: 2
excerpt: Your SEO title is saved but the browser tab and search results still show the old one. Check the Rewrite title setting, your theme, and your caches.
plan: free
screenshots: []
updated: 2026-11-14
---

You set an SEO title in the SEO drawer or a title template in the settings, but the title in the browser tab (the page's `<title>` tag) has not changed. Here is how Statute SEO picks the title, and what can stop it.

## Where the title comes from

For a single post or page, Statute SEO uses the first of these that is set:

1. The **SEO title** you entered for that post in the SEO drawer (General tab).
2. The title template for its type in **Statute SEO > Settings > Titles & Meta** (for example **Post title template**, default `%title% %sep% %sitename%`). For WooCommerce products, the **Product title format** under the WooCommerce settings.
3. The title WordPress would use anyway.

The homepage uses the **SEO title** of the page set as your homepage, then **Homepage title** under **Titles & Meta**.

## 1. Check "Rewrite title"

1. Go to **Statute SEO > Settings > Titles & Meta**.
2. In the **Site identity & title formatting** card, make sure **Rewrite title** is on (it is on by default).
3. Click save.

When **Rewrite title** is off, Statute SEO leaves the `<title>` tag to WordPress and your theme. Your SEO titles are still used in the search preview, social tags and the SEO score.

## 2. Check that you saved

In the SEO drawer, click **Save changes** and wait for the "SEO data saved" message. Closing the drawer with "Unsaved changes" showing throws the edit away.

## 3. Check your theme

Statute SEO changes the title through WordPress's standard title system. Almost every modern theme uses it. An old or custom theme that writes its own `<title>` tag in `header.php` ignores it.

To check: view the page source (right-click > **View page source**) and search for `<title>`. If it shows your theme's own format and never changes, ask your theme developer to add `add_theme_support( 'title-tag' )` and remove the hard-coded `<title>` tag.

## 4. Check for another SEO plugin

If Yoast SEO, Rank Math, All in One SEO, SEOPress or SureRank is still active, it may set the title after Statute SEO. Deactivate the other plugin once you have imported its data.

## 5. Clear caches

Page caching plugins, your host's cache and CDNs keep a copy of each page. Clear them, then reload the page in a private window.

## 6. Give search engines time

Google and Bing show the new title only after they crawl the page again, and sometimes rewrite titles themselves. Use [IndexNow](../sitemaps-and-indexing/06-instant-indexing.md) to ask Bing and other IndexNow engines to recrawl, and the URL Inspection tool in Google Search Console to ask Google.

## Related

- [Title and meta description templates](../titles-meta-and-schema/01-title-and-meta-templates.md)
- [Set the SEO title and meta description](../editor/02-seo-title-and-description.md)
- [Notify search engines instantly with IndexNow](../sitemaps-and-indexing/06-instant-indexing.md)
- [My robots.txt changes don't appear](03-robots-txt-not-applied.md)
