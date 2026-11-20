---
title: Write titles and descriptions in bulk
slug: bulk-titles-and-descriptions
category: ai-tools
category_title: AI tools
tags: [ai, bulk, titles, meta-description]
order: 5
excerpt: Ask Statute Cloud for SEO titles and meta descriptions for many posts at once, then accept or reject each suggestion.
plan: statute-cloud
screenshots: [ai-tools--bulk-titles-and-descriptions--02-bulk-action.png, ai-tools--bulk-titles-and-descriptions--03-dialog.png, ai-tools--bulk-titles-and-descriptions--04-progress-banner.png, ai-tools--bulk-titles-and-descriptions--05-review.png, ai-tools--bulk-titles-and-descriptions--01-ai-page-tool.png]
updated: 2026-11-20
---

Bulk titles and descriptions fills in missing SEO titles and meta descriptions, or rewrites ones that fail the SEO audit, for up to 50 posts per run. It costs **1 credit per post**. An empty field is filled as soon as its result arrives. A field that already has a value is never overwritten: its suggestion waits for your review.

## From the Posts list (selected posts)

1. Go to **Posts** (or **Pages**) and tick the posts you want.
2. In **Bulk actions**, choose **Generate SEO titles and descriptions** and click **Apply**.

   ![The Generate SEO titles and descriptions bulk action](../_media/ai-tools--bulk-titles-and-descriptions--02-bulk-action.png)

3. In the **Generate for N posts** dialog choose:
   - **Fields**: **SEO title**, **Meta description** or both.
   - **Which posts**: **Only fill empty fields**, or **Also rewrite fields that fail the SEO audit**.
4. Check the summary ("1 post will be sent: 1 titles and 1 descriptions to write.") and the **Estimated cost**.
5. Click **Generate**.

   ![The bulk titles and descriptions dialog for one post](../_media/ai-tools--bulk-titles-and-descriptions--03-dialog.png)

A banner shows **Generating SEO titles and descriptions…** and the progress. When the run ends it shows **Titles and descriptions saved** with **Reload to see updated scores**, or, when some posts had a value already, **Titles and descriptions ready for review** with how many posts are waiting and **Review suggestions**.

![The progress banner when a post waits for review](../_media/ai-tools--bulk-titles-and-descriptions--04-progress-banner.png)

## Review the suggestions

Only fields that already had a value wait for review, so this applies when you chose **Also rewrite fields that fail the SEO audit**.

1. Click **Review suggestions** in the banner.
2. For each post you see the current value (**Now**) and a **New** suggestion. Open the drop-down to pick another option, or choose **Keep the current value**.
3. Click **Accept** to save, or **Reject** to discard the suggestions for that post.

![Reviewing suggestions: Now and New for each field](../_media/ai-tools--bulk-titles-and-descriptions--05-review.png)

Suggestions wait until you review them, so you can also come back later from **Statute SEO > AI > Bulk titles and descriptions** (the **Waiting for review** list).

## From the AI page (newest posts first)

**Statute SEO > AI > Bulk titles and descriptions > Open** works on posts that need the chosen fields, without selecting them:

1. Pick the **Post type**, **Fields** and **Which posts**.
2. The tool takes up to 50 posts per batch, newest first ("Batch 1, newest posts first."). Use **Previous batch** and **Next batch** to move through them.
3. Check the estimated cost and click **Generate**.
4. Review suggestions in **Waiting for review** below the form; **Refresh** reloads the list.

![The Bulk titles and descriptions tool on the AI page](../_media/ai-tools--bulk-titles-and-descriptions--01-ai-page-tool.png)

On a site with many posts, a batch can be 50 posts, so 50 credits. Check the estimate before you click.

The **Write descriptions** button on the Dashboard's **Fix it with AI** card (under **Write missing descriptions**) opens this tool.

## Cancelling

**Cancel** on the banner stops the run on your site only: "Cancelled on this site only: Statute Cloud cannot cancel queued posts yet, so they may still run and use credits. Their results are not applied."

## Related

- [Generate a title and description with AI](04-ai-titles-and-descriptions.md)
- [Choose your AI settings](01-ai-settings.md)
- [Work through action items](../dashboard/02-action-items.md)
