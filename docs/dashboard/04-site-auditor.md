---
title: Audit your whole site
slug: site-auditor
category: dashboard
category_title: Dashboard and site audit
tags: [site-audit, broken-links]
order: 4
excerpt: The Site Auditor checks every published post and page plus site-wide settings, gives a health score and sorts what it finds into critical issues, warnings and tips.
plan: free
screenshots: [dashboard--site-auditor--01-health-and-critical.png, dashboard--site-auditor--02-warnings-and-info.png, dashboard--site-auditor--03-expanded-finding.png, dashboard--site-auditor--04-broken-links.png]
updated: 2026-11-14
---

The Site Auditor looks at your whole site in one pass. It re-scores every published post and page, then adds checks no single post can show, such as HTTPS, a working sitemap and duplicate titles. The audit is free and runs on your own server.

For a first run, the short guide [Run your first site audit](../getting-started/08-run-your-first-site-audit.md) is enough. This article covers everything on the screen.

## Open the Site Auditor

The Site Auditor needs the **Site Auditor** module, which is on by default on new installs. If you don't see it, switch it on in **Statute SEO > Modules**.

Open it from **Statute SEO > Site Auditor**, or from **Statute SEO > Status & Tools**, where it is the first tab. The Dashboard's **Run new audit** and **View audit** buttons lead here too.

## Run, follow and cancel an audit

- **Run new audit** starts the audit. It runs in the background in batches, so you can leave the page. Before your first audit the page shows "No audit yet" and a **Run first audit** button instead of a score.
- While it runs, a progress card shows "Audit in progress — done/total" and "Currently auditing:" with the post being checked.
- **Cancel** stops it after you confirm **Yes, cancel** ("This will stop the current audit. Progress will be lost.").

The audit covers published content of the post types in **Settings > Optimization**. It uses the same checks as the SEO score in the editor, so each post's score is refreshed along the way.

## The summary

![Site health, items audited, last run and the critical issues](../_media/dashboard--site-auditor--01-health-and-critical.png)

- The sentence under the heading says when the last audit completed, how many posts it scanned and how many issues it surfaced.
- **Site health**: a score out of 100 with a label: Excellent (90+), Good (70 to 89), Average (50 to 69), Poor (30 to 49), Critical (under 30). Issues lower it; critical ones most.
- **Items audited**: posts and pages checked, with a trend line once a few audits have run.
- **Last run**: when the audit last started, and its state: Complete, Running, Cancelled, Failed or Idle.

## The issues

Issues are grouped by severity. A group with nothing in it shows a green pill such as "0 critical issues".

![Warnings and info from a site audit](../_media/dashboard--site-auditor--02-warnings-and-info.png)

| Severity | Issue | How to fix it |
|---|---|---|
| Critical | Site is not using HTTPS | Install an SSL certificate (ask your host) and switch both addresses in **Settings > General** to `https://`. |
| Critical | N posts share duplicate SEO titles | Give each post a distinct SEO title in its SEO drawer. |
| Critical | N posts missing meta description | Write a description in each post's SEO drawer, or in bulk with AI. |
| Warning | XML Sitemap not found | Switch on the Sitemap module. See [Set up XML sitemaps](../sitemaps-and-indexing/01-xml-sitemaps.md). |
| Warning | N posts missing focus keywords | Add a focus keyword in each post's SEO drawer. |
| Warning | N posts with thin content (under 300 words) | Expand the content, merge it into a related post, or set it to noindex if it isn't meant to rank. |
| Warning | N posts with images missing alt text | Describe each image in its alt text, or use [AI alt text](../ai-tools/14-ai-image-alt-text.md) and copy it into your posts. [Image SEO](../modules/03-image-seo.md) fills in alt text on the page but does not clear this warning, because the audit reads the saved content. Mark purely decorative images as decorative (see [Every SEO check explained](../editor/05-seo-checks-reference.md)). |
| Warning | Author archive(s) missing SEO title / meta description | Open **Users**, click the author's SEO chip and fill in both fields. |
| Warning | Taxonomy term(s) missing SEO title / meta description | Open **Posts > Categories** (or Tags), click the term's SEO chip and fill in both fields. |
| Info | N posts with no internal links pointing to them | Link to these posts from related content. |

See [SEO for categories, tags and author pages](../editor/10-seo-for-terms-and-authors.md) for the term and author fixes.

### See the affected posts

An issue that affects posts shows "Affects N items" and an arrow. Click the issue to open the list; the first ten are shown, and **Show all (N)** reveals the rest. Click a post title to edit it.

![An issue opened to show the affected posts, each with Optimize with AI](../_media/dashboard--site-auditor--03-expanded-finding.png)

With Statute Cloud connected, each post in the list has **Optimize with AI**. It sends that post to AI Optimize, which fixes its failing checks and saves the changes to the post when Statute Cloud finishes. It costs credits like any AI Optimize run. See [Fix failing checks with AI Optimize](../ai-tools/02-optimize-a-post.md).

## Pages with broken links

The **Pages with broken links** card lists posts that contain links that no longer work, with the number of broken links in each and an **Edit** link. **Refresh** reloads the list.

![The Pages with broken links card](../_media/dashboard--site-auditor--04-broken-links.png)

The list comes from broken link detection, which checks links when you save a post and in a daily batch, not from the audit itself. If it says "Broken link detection is disabled", switch it on in **Settings > Broken Link Detection**. If it says "No broken links recorded yet", wait for the daily scan or save a post. See [Find and fix broken links](../settings-and-tools/03-broken-link-detection.md).

## Statute Cloud: authority and backlinks

On a site connected to Statute Cloud, the **Authority and backlinks** panel runs a cloud audit of your domain's authority, backlinks, referring domains and estimated search traffic. It costs 5 credits and needs the Solo plan or higher. See [Check authority and backlinks with a cloud audit](../ai-tools/15-cloud-audit.md).

## How often to audit

- After setting up Statute SEO, and after each round of fixes, to see the health score move.
- After a big change: a new theme, a migration, a batch of imported posts.
- Otherwise monthly. The weekly summary email can include the audit score so you notice drops. See [Get SEO summary emails](../settings-and-tools/04-email-reports.md).

## Related

- [The Statute SEO dashboard](01-dashboard-overview.md)
- [Every SEO check explained](../editor/05-seo-checks-reference.md)
- [Check logs and background jobs](../settings-and-tools/07-logs-and-scheduled-actions.md)
