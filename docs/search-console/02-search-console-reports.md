---
title: Read your Search Console data
slug: search-console-reports
category: search-console
category_title: Search Console
tags: [search-console, dashboard]
order: 2
excerpt: See your clicks, impressions, click-through rate, average position, top search queries and top pages from Google Search Console on the Statute SEO Search Console page.
plan: statute-cloud
screenshots: []
updated: 2026-11-14
---

Once Google Search Console is connected, the **Statute SEO > Search Console** page shows how your site performs in Google Search: the headline numbers, the searches that bring visitors, and the pages they land on.

## Before you start

Connect your site to Statute Cloud and then connect Google Search Console: see [Connect Google Search Console](01-connect-search-console.md). Viewing the data costs no credits.

## Open the report

1. Go to **Statute SEO > Search Console**.
2. Under **Showing data for**, check the property name. **Last sync** shows when the data was last fetched.
3. Pick a date range: **Last 7 days**, **Last 28 days** (the default), **Last 3 months** or **Last 6 months**.

## The headline numbers

| Card | What it means |
|---|---|
| **Clicks** | How many times people clicked through to your site from Google Search. |
| **Impressions** | How many times your pages appeared in Google search results. |
| **Avg CTR** | Click-through rate: clicks divided by impressions, as a percentage. |
| **Avg position** | Your average position in the results. Lower is better: 1 is the top result. |

## Top queries and top pages

- **Top queries** lists the 10 searches that brought the most clicks, with **Clicks**, **Impressions**, **CTR** and **Position** for each.
- **Top pages** lists the 10 pages with the most clicks from search, with the same columns.

Below them, **Index coverage** shows how many of your most-viewed pages Google has indexed. See [Check which pages Google has indexed](03-index-coverage.md).

## How fresh is the data?

- Statute SEO keeps a copy of the data on your site and refreshes it once a day in the background, for every date range on the page.
- To load the data again now, click **Refresh data** at the top of the page. It clears the copy stored on your site and fetches the numbers again.
- Google itself publishes Search Console data with a delay of a few days, so the last couple of days are often missing or incomplete.

### Change how long data is kept

1. Go to **Statute SEO > Settings** and choose **Search Console** under **Tools** in the sidebar.
2. Set **Cache duration (hours)**. The default is 12.
3. Click **Save changes**.

A shorter time means fresher numbers when you open the page, at the cost of more requests to Statute Cloud.

## Search traffic on the Dashboard

The **Statute SEO > Dashboard** has a **Search traffic** box under **Trends** with an **Open Search Console** button that brings you to this page.

## Ways to use the report

- **Queries with many impressions but few clicks** show where you already rank but your title or description does not win the click. Rewrite the SEO title and meta description of the page that ranks.
- **Queries with an average position between 8 and 20** are close to the first page. Improve the matching page's content and add internal links to it.
- **Top pages** with falling clicks over the last 3 months are good candidates for an update.

## Troubleshooting

- **"No query data yet." or "No page data yet."** New properties and sites with little traffic may have no data for the chosen range. Try **Last 3 months**, or wait a few days.
- **All numbers are 0.** Check that the property under **Showing data for** is the right one for this site. To change it, see [Connect Google Search Console](01-connect-search-console.md#change-the-property).
- **"Something went wrong"**. Click **Retry**. If Statute Cloud is unreachable, try again in a few minutes.

## Related

- [Connect Google Search Console](01-connect-search-console.md)
- [Check which pages Google has indexed](03-index-coverage.md)
- [Dashboard overview](../dashboard/01-dashboard-overview.md)
- [Write better SEO titles and descriptions](../editor/02-seo-title-and-description.md)
- [Track keyword rankings](../rank-tracking/01-track-keyword-rankings.md)
