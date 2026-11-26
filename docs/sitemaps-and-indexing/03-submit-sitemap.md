---
title: Submit your sitemap to Google and Bing
slug: submit-sitemap
category: sitemaps-and-indexing
category_title: Sitemaps and indexing
tags: [sitemap, search-console, robots]
order: 3
excerpt: Tell Google and Bing where your sitemap is, so they find new content sooner. Your robots.txt already points to it.
plan: free
screenshots: [sitemaps-and-indexing--submit-sitemap--01-robots-sitemap-line.png]
updated: 2026-11-14
---

Search engines can find your sitemap on their own, but submitting it in their webmaster tools gets your content seen sooner and shows you which pages were indexed.

Before you start, check that `https://your-site.com/sitemap_index.xml` opens. With **Plain** permalinks the address is `https://your-site.com/?statute_seo_sitemap=index`; use that address wherever this page says `sitemap_index.xml`. If it doesn't, see [My sitemap shows a 404](../troubleshooting/01-sitemap-not-working.md).

## Your robots.txt already points to it

While the Sitemap module is on, Statute SEO adds a line like this to your robots.txt:

```
Sitemap: https://your-site.com/sitemap_index.xml
```

Open `https://your-site.com/robots.txt` to see it. Every search engine that reads robots.txt can find your sitemap from there.

![robots.txt on the front end with the Sitemap and Llms-Txt lines](../_media/sitemaps-and-indexing--submit-sitemap--01-robots-sitemap-line.png)

The line is not added when your site is set to discourage search engines under **Settings > Reading**. If you replaced the robots.txt content in the [robots.txt editor](04-robots-txt-editor.md), make sure your content still has the `Sitemap:` line.

## Submit to Google

1. Sign in to [Google Search Console](https://search.google.com/search-console) and choose your site's property. If your site is not added yet, add and verify it first (Statute SEO can add the Google verification tag; see [Verify your site with Google and Bing](../titles-meta-and-schema/12-webmaster-verification.md)).
2. In the left menu, click **Sitemaps**.
3. Under **Add a new sitemap**, enter `sitemap_index.xml` and click **Submit**.
4. Google shows the status. "Success" means it read the index and its sub-sitemaps.

## Submit to Bing

1. Sign in to [Bing Webmaster Tools](https://www.bing.com/webmasters) and choose your site.
2. Click **Sitemaps**, then **Submit sitemap**.
3. Enter `https://your-site.com/sitemap_index.xml` and click **Submit**.

Bing Webmaster Tools can also import your sites from Google Search Console.

## Do you need to resubmit?

No. Submit once. The sitemap updates itself as you publish, and search engines check it again on their own schedule. To get a new or changed page crawled faster by Bing and other IndexNow engines, use [IndexNow](06-instant-indexing.md).

## Related

- [Set up XML sitemaps](01-xml-sitemaps.md)
- [Notify search engines instantly with IndexNow](06-instant-indexing.md)
- [Edit robots.txt](04-robots-txt-editor.md)
- [Check which pages Google has indexed](../search-console/03-index-coverage.md)
