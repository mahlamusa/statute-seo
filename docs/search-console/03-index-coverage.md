---
title: Check which pages Google has indexed
slug: index-coverage
category: search-console
category_title: Search Console
tags: [search-console, sitemap, troubleshooting]
order: 3
excerpt: The Index coverage card checks your most-viewed pages with Google's URL Inspection and shows how many are indexed, have warnings or errors, or are excluded.
plan: statute-cloud
screenshots: []
updated: 2026-11-14
---

A page can only bring visitors from Google once Google has indexed it. The **Index coverage** card on the **Statute SEO > Search Console** page tells you whether your most important pages are in Google's index, and lists the ones with problems.

## Before you start

Connect your site to Statute Cloud and then connect Google Search Console: see [Connect Google Search Console](01-connect-search-console.md). The coverage check costs no credits.

## How the check works

Once a day, Statute Cloud takes up to 50 of your pages with the most Google impressions over the last 28 days and asks Google's URL Inspection tool about each one. The card is marked **Sample-based, refreshed daily.** because it covers this sample, not every page on your site.

## Read the card

1. Go to **Statute SEO > Search Console**.
2. Scroll to **Index coverage**.

| Number | Meaning |
|---|---|
| **Indexed** | Google has indexed the page and can show it in results. |
| **Warnings** | The page is indexed, but Google reported a problem with it. |
| **Errors** | The page is not indexed because of a problem. |
| **Excluded** | Google gave no clear answer for the page, for example because it has not crawled it yet or the check could not finish. |

When there are errors, a table below the numbers lists each affected **URL** with the **Issue** Google reported for it (Google's coverage state for the page). **Reason** and **Last crawl** columns appear only when Statute Cloud sends those details; columns with no data are hidden.

## Fix pages with errors

For each URL in the table:

1. Open the page in your browser and check that it loads and is the page you expect.
2. Open it in WordPress, open the SEO drawer and check the **Advanced** tab: **noindex** must be off, and the **Canonical URL** must be empty or point at the page itself.
3. Check that the page is in your XML sitemap and not excluded from it.
4. Check that robots.txt does not block it (**Statute SEO > Status & Tools > Robots.txt Editor**).
5. In Google Search Console, inspect the URL to see Google's exact reason, and click **Request indexing** once it is fixed.

If the Instant Indexing module is on, updating the page also notifies Bing and other IndexNow search engines straight away.

## Tips

- Pages Google has never shown in search results are not in the sample. To check a new page, inspect it in Google Search Console.
- Expect a few **Excluded** pages after a big change to your site; Google needs time to crawl them again.
- Coverage numbers change slowly. Check the card weekly rather than daily.

## Related

- [Connect Google Search Console](01-connect-search-console.md)
- [Read your Search Console data](02-search-console-reports.md)
- [Robots meta and noindex](../titles-meta-and-schema/04-robots-meta-and-noindex.md)
- [Exclude a page from the sitemap](../sitemaps-and-indexing/02-exclude-from-sitemap.md)
- [Notify search engines instantly with IndexNow](../sitemaps-and-indexing/06-instant-indexing.md)
