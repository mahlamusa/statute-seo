---
title: Read your score and traffic trends
slug: score-and-traffic-trends
category: dashboard
category_title: Dashboard and site audit
tags: [dashboard, seo-score, search-console]
order: 3
excerpt: The Trends card shows how your average SEO score has moved over the last week, month or quarter, from a snapshot Statute SEO records once a day.
plan: free
screenshots: [dashboard--score-and-traffic-trends--01-trends-card.png]
updated: 2026-11-14
---

The **Trends** card on **Statute SEO > Dashboard** shows whether your SEO work is paying off. It charts your site's average SEO score over time.

![The Trends card showing the average score over the last week](../_media/dashboard--score-and-traffic-trends--01-trends-card.png)

## How the trend is recorded

Once a day, a background job records a snapshot of your site: the average SEO score, how many posts were audited, how many are missing a meta description and how many score under 40. Statute SEO keeps the last 90 days of snapshots.

Because it is one point a day, a new site shows "Not enough history yet — your daily snapshot will appear here once a few days of audits have run." The line appears once there are at least two snapshots.

## Read the card

1. Choose a period with the tabs at the top right:
   - **week**: the last 7 days,
   - **month**: the last 30 days,
   - **quarter**: the last 90 days.
2. The large number is your current average score.
3. The pill next to it shows the change across the period, for example "+52 this week", in green when the score rose and red when it fell.
4. The line shows each day's snapshot.

A rising line means your optimisation work is lifting the site as a whole. A sudden drop usually means a batch of new posts was published without SEO work, or something site-wide changed, such as a theme that removed structured data. Run the [Site Auditor](04-site-auditor.md) to find out what.

## Search traffic

Under the score chart, **Search traffic** links to **Statute SEO > Search Console** with **Open Search Console**. Clicks, impressions, top queries and pages from Google are shown on that page once you connect Google Search Console, which goes through Statute Cloud. See [Read your Search Console data](../search-console/02-search-console-reports.md).

## Tips

- Compare the trend with what you did: if you optimised twenty posts last Tuesday, the line should step up the next day.
- Score changes show up in the next daily snapshot. To see a post's new score at once, look at its score chip or the dashboard's **All pages** table.
- The average includes every published post and page you optimise. Archiving or improving very weak old posts moves it as much as perfecting new ones.

## Related

- [The Statute SEO dashboard](01-dashboard-overview.md)
- [How the SEO score works](../editor/04-seo-score.md)
- [Check logs and background jobs](../settings-and-tools/07-logs-and-scheduled-actions.md)
