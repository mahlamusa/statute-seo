---
title: Fix failing checks with AI Optimize
slug: optimize-a-post
category: ai-tools
category_title: AI tools
tags: [ai, seo-score, editor]
order: 2
excerpt: Let the AI fix the SEO checks a post fails, choose which parts it may change, see the cost first, and revert if you don't like the result.
plan: statute-cloud
screenshots: [ai-tools--optimize-a-post--01-ai-tab.png, ai-tools--optimize-a-post--02-scope-modal.png, ai-tools--optimize-a-post--03-result.png, ai-tools--optimize-a-post--04-new-title.png]
updated: 2026-11-14
---

**AI optimize** reads the SEO checks a post fails and rewrites the parts you allow, so the post scores better. You pay only for the checks it fixes.

## Before you start

- Save the post. The AI works on the saved version. If you have unsaved changes, the card says "Save your changes first; the AI works on the saved post." and offers **Save and continue**.
- Set a focus keyword. Many checks depend on it.
- You need the Content Optimizer permission (administrators, editors and authors have it by default).

## Optimize a post

1. Edit the post and open the SEO drawer (click the score chip in the editor header).
2. Open the **AI** tab. The first card is **AI optimize — Fix failing checks with AI**.

   ![The AI optimize card in the drawer's AI tab](../_media/ai-tools--optimize-a-post--01-ai-tab.png)

3. Click **Optimize with AI**. The **Optimize this post** dialog lists what the AI may change, with the number of failing checks in each area:
   - **SEO title**
   - **Meta description**
   - **Focus keywords**
   - **Body content**
   - **Internal links**
   - **Image alt text**
   - **Set a featured image if missing** (uses the first Media Library image in the post; revert removes it again)

   Areas with "Nothing to fix" can't be selected. **SEO meta only** ticks just the title and description; **Clear** unticks everything.

   ![The Optimize this post dialog with SEO meta only selected](../_media/ai-tools--optimize-a-post--02-scope-modal.png)

4. Check **Estimated cost: up to N credits** at the bottom. The cost is 1 credit plus 1 for each check the AI delivers a fix for, capped at 10. A delivered fix is charged even if the check is still a warning afterwards.
5. Click **Optimize**. The button shows **Optimizing…**.
6. When the result arrives, the editor reloads with the changes. A revision is saved first, so nothing is lost.

In our example, **SEO meta only** with two failing title checks cost 2 credits and changed the title to "5 Best Tips for Planning a Monument Valley Trip".

![The General tab after optimising, showing the new SEO title](../_media/ai-tools--optimize-a-post--04-new-title.png)

## Undo it

The card now shows **Revert last AI change**.

![The AI optimize card with Revert last AI change](../_media/ai-tools--optimize-a-post--03-result.png)

Click it and confirm. The post content, SEO fields and featured image go back to how they were before the last optimisation ("Optimization reverted."). Internal links inserted since then are removed too; to remove a single inserted link, use **Undo** in the Links tab instead. Reverting is free.

## If something goes wrong

| Message | Meaning |
|---|---|
| The optimization is still running. Check back in a few minutes. | Statute Cloud hasn't finished. Reopen the drawer later. |
| The optimization failed. Try again. | Nothing was changed or charged. |
| The changes could not be saved. Save the post, then try again. | Save the post and run it again. |

If you edit the post while the AI is working, your edits win. Content changes the AI could not apply are refunded.

## Related

- [Optimize many posts at once](03-bulk-optimize.md)
- [How the SEO score works](../editor/04-seo-score.md)
- [Every SEO check explained](../editor/05-seo-checks-reference.md)
- [How AI results arrive](../statute-cloud-and-credits/09-how-ai-jobs-work.md)
