---
title: Optimize many posts at once
slug: bulk-optimize
category: ai-tools
category_title: AI tools
tags: [ai, bulk, seo-score]
order: 3
excerpt: Run AI Optimize on up to 50 posts from the Posts list or the Dashboard, follow progress in a banner, and cancel if you need to.
plan: statute-cloud
screenshots: [ai-tools--bulk-optimize--01-scope-modal.png, ai-tools--bulk-optimize--02-dashboard-ai-card.png]
updated: 2026-11-14
---

Bulk optimisation runs [AI Optimize](02-optimize-a-post.md) on many posts in one go. Each post is charged the same way as a single run: 1 credit plus 1 for each check the AI delivers a fix for, up to 10 per post.

## From the Posts list

1. Go to **Posts** (or **Pages**).
2. Tick the posts you want to optimise (up to 50 per run).
3. In **Bulk actions**, choose **Optimize SEO** and click **Apply**.
4. The **Optimize N posts** dialog shows the areas the AI may change and how many failing checks the selected posts have in each.

   ![The Optimize 2 posts dialog with failing checks and estimated cost](../_media/ai-tools--bulk-optimize--01-scope-modal.png)

5. Untick areas you want left alone, or click **SEO meta only**.
6. Read the summary: how many posts will be optimised, how many are skipped and the **Estimated cost**.
7. Click **Optimize**.

A banner at the top of the list shows **Optimizing SEO…** and "N of M posts optimized". When it finishes it says **Optimization complete**; click **Reload to see updated scores**. **Cancel** stops the run on your site only; posts Statute Cloud already queued may still run and use credits, but their results are not applied.

### Posts that are skipped

The dialog and the notice after it tell you about posts that are left out:

- posts with nothing to fix in the chosen areas,
- posts you are not allowed to edit,
- posts too long to optimise with AI,
- posts that already have an AI optimisation running,
- posts without an SEO audit yet. An audit starts in the background; optimise them again in a few minutes.

Only the first 50 selected posts are sent.

## From the Dashboard

**Statute SEO > Dashboard** has a **Fix it with AI** card. **Optimize low-score posts** finds published posts that score under 40 and opens the same dialog for up to 50 of the newest ones. After you confirm, you see "N posts queued for AI optimize. Follow their progress on the Posts list." If no post scores under 40, the button is disabled ("0 posts score under 40").

![The Fix it with AI card on the Dashboard](../_media/ai-tools--bulk-optimize--02-dashboard-ai-card.png)

## From the AI page

On **Statute SEO > AI**, the **Optimize posts** card's **Open** button takes you to the Posts list. Select posts and use **Optimize SEO** as above.

## Tips

- Run a small batch first and check the results before optimising many posts.
- Every optimised post gets a revision, and the drawer's **Revert last AI change** works per post.
- To re-score posts without AI (free), use the **Run SEO Audit** bulk action instead. See [Re-score many posts at once](../editor/12-bulk-seo-audit.md).

## Related

- [Fix failing checks with AI Optimize](02-optimize-a-post.md)
- [Work through action items](../dashboard/02-action-items.md)
- [What each AI action costs](../statute-cloud-and-credits/04-what-each-action-costs.md)
