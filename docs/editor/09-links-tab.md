---
title: Check a post's links
slug: links-tab
category: editor
category_title: The SEO editor
tags: [broken-links, editor]
order: 9
excerpt: The Links tab lists broken links in a post, lets you recheck them after a fix, and is where AI internal link suggestions live.
plan: free
screenshots: [editor--links-tab--01-broken-links.png]
updated: 2026-11-26
---

Broken links frustrate visitors and waste search engines' time. The **Links** tab of the SEO drawer shows the broken links Statute SEO has found in one post or page.

## Check the links in a post

1. Open the SEO drawer for the post (see [Open the SEO drawer](01-open-the-seo-drawer.md)).
2. Click **Links**.
3. Read the **Broken link detection** card:
   - **All good** ("No broken links detected"): every link worked when it was last checked.
   - **Broken links found in this post**: the **Detected issues** list shows each link with its HTTP status (or "Error") and when it was last checked.
   - **Disabled in Settings** ("Detection is currently off"): see below.

![The Links tab with no broken links](../_media/editor--links-tab--01-broken-links.png)

## Fix and recheck

1. Fix or remove the broken link in the post and update the post. Saving the post checks its links again.
2. To check a single link without saving, click **Recheck** on its row.
3. To check every link in the post, click **Recheck all links**. The button shows "Queued — refresh soon" while the check runs in the background.
4. Click **Refresh** to load the latest results.

A post that has never been scanned shows "No broken links recorded for this post yet. Save the post to trigger a scan or click "Recheck all links" above."

## How links are checked

Broken link detection is on by default. Statute SEO checks the links in a post's content when you save it and in a daily background scan. A link counts as broken if it returns a 4xx or 5xx status, times out or cannot be reached. External links are checked only once you turn on **Check links and images on other sites**.

To change these settings, go to **Statute SEO > Settings > Broken Link Detection**. See [Find and fix broken links](../settings-and-tools/03-broken-link-detection.md).

Broken links also affect the SEO score: the **No broken links** check (weight 8) fails while any link in the post is broken.

## Internal link suggestions

The **Internal link suggestions** card below suggests links from this post to your other published posts and pages. It needs Statute Cloud (Solo plan or higher) and costs 2 credits a run. Nothing changes in your post until you insert a suggestion. See [Add internal links with AI](../ai-tools/13-internal-link-suggestions.md).

## Related

- [Find and fix broken links](../settings-and-tools/03-broken-link-detection.md)
- [Audit your whole site](../dashboard/04-site-auditor.md) (pages with broken links across the site)
- [Every SEO check explained](05-seo-checks-reference.md#links)
