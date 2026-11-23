---
title: The Statute SEO dashboard
slug: dashboard-overview
category: dashboard
category_title: Dashboard and site audit
tags: [dashboard, seo-score]
order: 1
excerpt: What each part of the Statute SEO dashboard tells you, from the site-wide score and content counts to action items, trends, AI shortcuts and your lowest-scoring pages.
plan: free
screenshots: [dashboard--dashboard-overview--01-full.png, dashboard--dashboard-overview--02-hero.png, dashboard--dashboard-overview--03-pages-table.png, dashboard--dashboard-overview--04-not-connected-ai-card.png]
updated: 2026-11-23
---

**Statute SEO > Dashboard** is your SEO overview. It answers three questions: how healthy is the site overall, what should I fix next, and is it getting better? Open it once a week.

![The Statute SEO dashboard](../_media/dashboard--dashboard-overview--01-full.png)

The dashboard counts the published content of the post types you optimise (posts, pages and Elementor landing pages unless you changed **Settings > Optimization**).

## The headline and authority score

![The dashboard headline and authority score](../_media/dashboard--dashboard-overview--02-hero.png)

The headline sums up the average SEO score of your content:

| Average score | Headline |
|---|---|
| 70 or more | Your site is in compliance. A few clauses need attention. |
| 40 to 69 | Your site needs attention. Several clauses require review. |
| Under 40 | Your site is in critical standing. Immediate review required. |

The sentence below it gives the number of pages counted, how the score moved this week and how many posts are missing a meta description.

- **Run new audit** starts a full site audit and opens the Site Auditor.
- **View audit** opens the latest audit results.

The ring on the right, **Authority Score**, is the average SEO score of all your scored content, out of 100. "Based on N tracked records" is how many posts and pages it counts. The three boxes under it show:

| Box | Counts |
|---|---|
| **Optimised** | Posts and pages with their own SEO title |
| **Need meta** | Posts and pages without a meta description |
| **No keyword** | Posts and pages without a focus keyword |

Each box has a bar showing its share of your content.

## Credits and Fix it with AI

These two cards are about Statute Cloud.

- **Not connected:** one card, **Connect Statute Cloud for free**, explains that AI runs on Statute Cloud and that new accounts get 100 free credits, with a **Connect Statute Cloud** button. See [Connect Statute Cloud and get free credits](../getting-started/07-connect-statute-cloud.md).

  ![The Connect Statute Cloud for free card on the Dashboard of a site that is not connected](../_media/dashboard--dashboard-overview--04-not-connected-ai-card.png)

- **Connected:** the **Credits** card shows your balance, monthly allowance and renewal date, with **Top up** and **Upgrade plan** (**Subscribe** on an account without a subscription). The **Fix it with AI** card shows your plan and two one-click jobs:
  - **Write missing descriptions**: writes a meta description for each post that has none, at 1 credit a post. See [Write titles and descriptions in bulk](../ai-tools/05-bulk-titles-and-descriptions.md).
  - **Optimize low-score posts**: sends published posts scoring under 40 to AI Optimize, up to the 50 newest per run, at 2 to 10 credits a post. The button is greyed out when no post scores under 40. See [Optimize many posts at once](../ai-tools/03-bulk-optimize.md).
  - **All AI tools** opens **Statute SEO > AI**.

  **Write missing descriptions** and **All AI tools** lead to the AI tools on the AI page. They show to users with the Settings permission and to users with the **Content Optimizer** permission, who find the tools on the **Tools** tab.

Each button shows its cost in credits and your balance before you click.

## Up next: action items

A short, prioritised list of content problems with a **Fix** button for each, or one **Fix** link per post type when an item affects several types. Each opens the matching list of posts so you can work through them. See [Work through action items](02-action-items.md).

## Trends: score and traffic

Your average score over the last week, month or quarter, drawn from a snapshot recorded once a day. See [Read your score and traffic trends](03-score-and-traffic-trends.md).

## All pages, by score

![The All pages table lists your lowest-scoring content first](../_media/dashboard--dashboard-overview--03-pages-table.png)

This table lists the published posts and pages with the lowest SEO score, lowest first, so the weakest content is at the top. For each one you see:

- **Title** and its post type,
- **Focus keyword** (a dash if none is set),
- **SEO status**: the score and band. Click it to open the SEO drawer for that post right here on the dashboard, without leaving the page.
- The arrow at the end of the row opens the post in the editor.

Fix the top rows, and the next-lowest posts move up into the table.

The table needs the **Content Optimizer** permission. Users whose role has the Dashboard permission but not Content Optimizer see the rest of the Dashboard without it. See [Control who can use Statute SEO](../settings-and-tools/05-role-manager.md).

## If the dashboard doesn't load

If you see "Failed to load dashboard data", click **Retry**. If it keeps failing, a security plugin may be blocking the WordPress REST API for logged-in users; Statute SEO's admin screens need it.

## Related

- [Work through action items](02-action-items.md)
- [Read your score and traffic trends](03-score-and-traffic-trends.md)
- [Audit your whole site](04-site-auditor.md)
- [How the SEO score works](../editor/04-seo-score.md)
