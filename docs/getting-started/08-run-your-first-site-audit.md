---
title: Run your first site audit
slug: run-your-first-site-audit
category: getting-started
category_title: Getting started
tags: [site-audit, setup]
order: 8
excerpt: Audit every page on your site in one pass, then read the site health score and the list of critical issues, warnings and tips. Free and runs on your own site.
plan: free
screenshots: [getting-started--run-your-first-site-audit--01-audit-in-progress.png, getting-started--run-your-first-site-audit--02-results.png]
updated: 2026-11-15
---

The SEO score in the editor tells you about one post. The **Site Auditor** checks all of them at once and adds site-wide checks, such as HTTPS and your sitemap. Run it on your first day to get a to-do list, then again whenever you have made a round of changes. It is free and runs on your own site; nothing is sent to Statute Cloud.

## 1. Make sure the Site Auditor is on

Look for **Site Auditor** in the Statute SEO menu.

The Site Auditor module is on by default on new installs. If the menu item is missing, go to **Statute SEO > Modules**, switch on **Site Auditor**, and reload the page.

## 2. Start the audit

1. Go to **Statute SEO > Site Auditor**.
2. Click **Run first audit** (or **Run new audit** if an audit has run before).

The audit runs in the background, in batches. A progress bar shows "Audit in progress", how many items are done out of the total, and the post it is "Currently auditing". A site with a few hundred posts usually finishes in a few minutes.

![An audit in progress, 15 of 140 items done](../_media/getting-started--run-your-first-site-audit--01-audit-in-progress.png)

You can leave the page while it runs; the audit carries on. To stop it, click **Cancel** and confirm **Yes, cancel**. A cancelled audit's progress is lost, so you start again next time.

The audit covers the published content of the post types you chose to optimise (posts, pages and Elementor landing pages unless you changed it in **Settings > Optimization**).

## 3. Read the results

When the audit finishes, the summary line says how many posts were scanned and how many issues it surfaced.

![Audit results: site health 58, Average, with two critical issues](../_media/getting-started--run-your-first-site-audit--02-results.png)

- **Site health**: a score out of 100, labelled Excellent (90 and up), Good (70 to 89), Average (50 to 69), Poor (30 to 49) or Critical (under 30). Each issue lowers it, and critical issues lower it most.
- **Items audited**: how many posts and pages were checked, with a trend line after a few audits.
- **Last run**: when the audit last started, and its state (Complete, Running, Cancelled, Failed or Idle).

Below are the issues, in three groups:

| Group | Examples |
|---|---|
| **Critical** | Site is not using HTTPS; posts missing a meta description; posts sharing the same SEO title |
| **Warnings** | No XML sitemap; posts missing focus keywords; thin content (under 300 words); images missing alt text; author archives or categories and tags without an SEO title or description |
| **Info** | Posts with no internal links pointing to them |

An issue that affects posts says "Affects N items". Click it to see the posts; each title opens the post in the editor.

## 4. Fix the biggest problems first

Work from the top:

1. **Site is not using HTTPS.** Ask your host to install an SSL certificate, then change both addresses in **Settings > General** to `https://`. This is the one fix outside Statute SEO.
2. **Missing meta descriptions and focus keywords.** Open each post from the list and follow [Optimise your first post](06-optimise-your-first-post.md). Start with your most visited pages. With Statute Cloud connected, **Optimize with AI** next to each post fixes its failing checks, or the Dashboard's **Write missing descriptions** writes them in bulk.
3. **No XML sitemap.** Switch on the Sitemap module. See [Set up XML sitemaps](../sitemaps-and-indexing/01-xml-sitemaps.md).
4. **Thin content and orphaned posts.** These take writing time. Expand your important short posts, and link to orphaned posts from related ones.

Then click **Run new audit** to see the health score rise.

At the bottom of the page, **Pages with broken links** lists posts with links that no longer work. See [Find and fix broken links](../settings-and-tools/03-broken-link-detection.md).

## Related

- [Audit your whole site](../dashboard/04-site-auditor.md) (the full Site Auditor reference)
- [The Statute SEO dashboard](../dashboard/01-dashboard-overview.md)
- [Check authority and backlinks with a cloud audit](../ai-tools/15-cloud-audit.md)
- [Your first-week SEO checklist](09-first-week-checklist.md)
