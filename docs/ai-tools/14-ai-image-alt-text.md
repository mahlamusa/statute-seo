---
title: Write image alt text with AI
slug: ai-image-alt-text
category: ai-tools
category_title: AI tools
tags: [ai, media, bulk]
order: 14
excerpt: Find images without alt text in the Media Library and have Statute Cloud write it, optionally copying it into the posts that show those images.
plan: statute-cloud
screenshots: [ai-tools--ai-image-alt-text--01-media-list.png, ai-tools--ai-image-alt-text--02-modal.png, ai-tools--ai-image-alt-text--03-queued-notice.png, ai-tools--ai-image-alt-text--04-saved-alt.png]
updated: 2026-11-14
---

Alt text describes an image for screen readers and search engines. Statute Cloud can look at your images and write it for you. It costs **1 credit per image**; images that already have alt text are skipped and cost nothing.

## Find images without alt text

1. Go to **Media > Library** and switch to the **list view**.
2. In **Filter by alt text**, choose **Missing alt text** and click **Filter**.

You can also go to **Statute SEO > AI** and click **Open** on **Bulk image alt text**; it opens this filtered list.

## Generate alt text

1. Tick the images you want.
2. In **Bulk actions**, choose **Generate alt text with AI** and click **Apply**.

   ![Generate alt text with AI in the Media Library bulk actions](../_media/ai-tools--ai-image-alt-text--01-media-list.png)

3. The **Generate alt text for N images** dialog shows the most it can cost ("Up to 1 credit") and your balance.
4. Leave **Also add the alt text to posts that show these images without alt text** ticked to copy the new alt text into the image blocks in your posts. Untick it to update only the Media Library.
5. Click **Generate alt text**.

   ![The AI alt text dialog](../_media/ai-tools--ai-image-alt-text--02-modal.png)

You see "N images queued for AI alt text. Their alt text is saved as each one is ready."

![The queued notice](../_media/ai-tools--ai-image-alt-text--03-queued-notice.png)

One run handles up to 50 images; the rest of the selection is not sent. Run it again for the rest.

## The result

The alt text is saved to the image in the Media Library. Open the image to see it in **Alternative Text**.

![The generated alt text on the image's edit screen](../_media/ai-tools--ai-image-alt-text--04-saved-alt.png)

If you left the copy option on, image blocks that showed the image without alt text get it too. In our example the post's image went from no alt text to `alt="Illustrated landscape of red sandstone buttes and desert cacti in Monument Valley."`.

The AI uses the focus keyword of the post the image is attached to, so attach images to the right post and set its focus keyword first.

## AI alt text or the Image SEO module?

| | AI alt text | Image SEO module |
|---|---|---|
| How | Describes what is in the image | Fills a pattern such as `%title%` |
| Where it is saved | In the Media Library and, optionally, your posts | Added to the page output only |
| Cost | 1 credit per image | Free |

See [Add missing image alt and title text automatically](../modules/03-image-seo.md).

## Related

- [Add missing image alt and title text automatically](../modules/03-image-seo.md)
- [Every SEO check explained](../editor/05-seo-checks-reference.md)
