---
title: How the SEO score works
slug: seo-score
category: editor
category_title: The SEO editor
tags: [seo-score, editor]
order: 4
excerpt: The SEO score is a number from 0 to 100 based on 42 weighted checks. Learn how it is worked out, what the bands mean and how to raise it.
plan: free
screenshots: [editor--seo-score--01-score-header.png, editor--seo-score--02-what-needs-work.png]
updated: 2026-11-17
---

Every post and page in an optimised post type gets an **SEO score** from 0 to 100. The score is free and is worked out on your own site. It does not use Statute Cloud.

![The SEO score ring and band in the drawer header](../_media/editor--seo-score--01-score-header.png)

## How the score is worked out

Statute SEO runs up to 42 checks on the page, in seven groups: Basic SEO, Additional, Title readability, Content readability, Technical, Media and Links. Each check has a **weight** (from 2 to 10) that reflects how much it matters. For example, "focus keyword in the SEO title" has a weight of 10 and "title contains a number" has a weight of 2.

Each check gets a result:

| Result | Counts as |
|---|---|
| Pass (green tick) | full weight |
| Warning (amber circle) | half the weight |
| Needs work (red cross) | nothing |
| Info (blue) or N/A | left out of the score |

The score is the weight you earned divided by the total weight of the checks that apply, as a percentage. Checks that show **Info** do not lower your score. For example, the orphan check is skipped for posts less than 30 days old, and the image checks are skipped when there are no images.

## Score bands

| Score | Band |
|---|---|
| 90–100 | Excellent |
| 70–89 | Good |
| 50–69 | Needs work |
| 30–49 | Poor |
| 0–29 | Critical |
| not scored yet | No data |

## Use the live checklist

1. Open the SEO drawer (see [Open the SEO drawer](01-open-the-seo-drawer.md)).
2. On the **General** tab, scroll to **What needs work**. The pills at the top count passes, warnings and fails.
3. Work through the red and amber items. Each message says what to change.
4. Edit the SEO fields above. The checklist and score update as you type ("Items update live").
5. Click **Save changes**. The full audit runs again on the saved page.

![The What needs work checklist, grouped by section](../_media/editor--seo-score--02-what-needs-work.png)

Three **Technical** checks (JSON-LD, canonical and hreflang) load the published page from your site, so they reflect the page as visitors see it, and the Open Graph and Twitter image checks load the image itself. Publish or update the post before you expect them to change.

## Where scores appear

- The score chip in the block editor top bar and the drawer header.
- The **SEO Score** column in the Posts and Pages lists. You can sort by it. See [SEO columns in your post lists](11-seo-columns-in-lists.md).
- The Dashboard's pages table and action items. See [Work through action items](../dashboard/02-action-items.md).
- The Site Auditor. See [Audit your whole site](../dashboard/04-site-auditor.md).

Categories, tags and authors do not have an audit. Their chip shows how complete their SEO fields are instead. See [SEO for categories, tags and author pages](10-seo-for-terms-and-authors.md).

## Tips

- Do not chase 100. A score in the Good or Excellent band means the basics are covered. Some checks, such as power words, are suggestions.
- Fix the high-weight checks first: focus keyword in the title (10), noindex (9), keyword in the description, keyword in the content, and no broken internal links (8 each).
- To re-score many posts at once, use [Re-score many posts at once](12-bulk-seo-audit.md).

## Related

- [Every SEO check explained](05-seo-checks-reference.md)
- [Readability checks and supported languages](06-readability-and-languages.md)
- [The SEO score doesn't change](../troubleshooting/04-score-not-updating.md)
