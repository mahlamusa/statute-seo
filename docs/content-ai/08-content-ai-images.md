---
title: Create images with AI
slug: content-ai-images
category: content-ai
category_title: Content AI
tags: [content-ai, media, ai]
order: 8
excerpt: Generate a featured image or an image for your post from what the post is about or from your own description, as a scene or a title poster, pick the option you like, and add it to the Media Library with alt text.
plan: statute-cloud
screenshots: [content-ai--content-ai-images--01-drawer-image-tool.png, content-ai--content-ai-images--02-media-modal-tab.png, content-ai--content-ai-images--03-house-style.png]
updated: 2026-11-16
---

Content AI can make images for your posts. Leave the description empty and you get a picture of what the post is about, or describe what you want. You pick the option you like, and only that one is downloaded into your Media Library, with alt text and a title.

Images show a scene with no text by default. Choose **Title poster** when you want the post title designed into the picture.

## Where to create images

- **The media window**: the **Generate with AI** tab, next to **Upload files** and **Media Library**, when you add an image block, set a featured image, or click **Add Media** in the classic editor.
- **The SEO drawer's Write tab**: the **Image** section, **Generate an image with AI**.
- **The article wizard**: tick **AI images** in the brief. See [Write an article with the article wizard](05-content-ai-article-wizard.md).

You need permission to upload files, as well as the **Content Optimizer** permission.

## Generate an image

1. In **Describe the image**, describe what to show, or leave it empty. In a post, an empty description gives a picture of what the post is about: Statute Cloud reads the post's title, focus keyword and excerpt (or the start of the content) and writes a detailed description of a scene from them. Without a post, for example in **Media > Library**, a description of at least 3 characters is needed.
2. Tick **Use my words exactly** if you want the image made from your description word for word. See [Your description or the prompt used](#your-description-or-the-prompt-used).
3. Pick a **Style**: Photo, Illustration, Flat, 3D or Watercolour. It starts at the default style of your [house style](#set-a-house-style).
4. Pick a **Shape**: Wide (16:9), Standard (4:3), Square (1:1) or Tall (9:16).
5. Pick a **Look**: **Scene** (the default) or **Title poster**. See [Scene or title poster](#scene-or-title-poster).
6. Pick how many **Options** to make, 1 to 4. Each option is charged, so the note shows the most it can cost, for example "Up to 4 credits (2 per image generated)."
7. Click **Generate images**. Making them usually takes under a minute.

![The media window's Generate with AI tab, with an empty description, Use my words exactly, Style, Shape, Look and Options](../_media/content-ai--content-ai-images--02-media-modal-tab.png)

## Scene or title poster

- **Scene** shows the subject of the post, or of your description, with no text, letters, signs or watermarks.
- **Title poster** is a designed poster: the post title, shortened to about 8 words if needed, set in clear lettering over an illustration of the topic.

AI image models sometimes misspell text. For a title poster, Statute Cloud reads the text in the image back and compares it with the poster text. If it does not match, it makes the image once more, at no extra charge. If the text still does not match, you get the image anyway, marked **Text may be misspelt**, with the note "The text in this image may be misspelt. Try again or use Scene."

## Your description or the prompt used

Statute Cloud turns the post and your description into a detailed prompt for the image model: the subject, the setting, the composition, the light and the mood. It keeps everything you asked for. For example, "a dog" becomes a detailed scene that still shows a dog.

Under the options, **Prompt used** (closed at first) shows the prompt the images were made from.

- To change the result, open **Prompt used**, edit the text and click **Try again**. An edited prompt is used exactly as you wrote it. Try again makes new options and is charged like the first time.
- If you leave the prompt as it is, **Try again** asks again from your description and the post, with the style, shape, look and number of options now chosen.

With **Use my words exactly**, your description is sent as it is, with only the style and look added. Statute Cloud does not rewrite it, and the post and your house style notes are not used. It needs a description of at least 3 characters: "Use my words exactly needs a description of at least 3 characters."

## Add an image to the Media Library

1. Under **Pick one to add to the Media Library**, click the option you like.
2. Check the **Alt text**. It is written with the image; change it if you need to (up to 125 characters).
3. Click **Add to Media Library**.

![The drawer's image tool with one option picked, the Prompt used open with Try again, and the alt text ready to add](../_media/content-ai--content-ai-images--01-drawer-image-tool.png)

In the media window, the image is then selected on the **Media Library** tab, so the window's own button inserts it or sets it as the featured image. In the drawer, use **Insert into post** or **Set as featured image**.

The other options stay in the list, so you can add another. Options you never add are not downloaded to your site.

## Set a house style

The house style gives your images a consistent look. Go to **Statute SEO > AI**, on the **Overview** tab, and find the **Images** card:

| Setting | What it does |
|---|---|
| **Default style** | The style the image tools and the article wizard start from: Photo, Illustration, Flat, 3D or Watercolour. It can be changed for each image. |
| **Style notes** | Optional mood or colour notes for every image, up to 200 characters. For example: warm natural light, earthy colours. |
| **Use brand colours** | When on, images lean towards the primary and secondary colours set for [social images](../ai-tools/12-social-image-generator.md). Off by default. |

Click **Save settings**. Every image follows the style notes and brand colours unless its description says otherwise, and except with **Use my words exactly**. Users with the Statute SEO settings permission (administrators by default) can change the house style; everyone who makes images uses it.

![The Images card on the AI page](../_media/content-ai--content-ai-images--03-house-style.png)

## Images for WooCommerce products

On a product, the image tool says: "AI images show the setting your product is used in, not the product itself. Use your own photos for the product." AI images of a product show where and how it is used, for example a cosy breakfast table in morning light for a mug, never the product itself. Use your own photos to show the product.

## Language

The alt text, and the text of a title poster, are written in the post's language: the language set by WPML, Polylang or Bogo, or otherwise your site language. The prompt used is always in English.

## What is saved

The image is saved in your Media Library as a normal attachment, with the alt text and a title: your description, or the post title when the description was empty or used exactly. Statute SEO also marks it as AI-generated and keeps the prompt used with it. Your history keeps the description, style, shape, number of options, look, whether you used your words exactly, the prompt used, the alt text and the credits of each run, but not the images or the post text.

The options are kept on Statute Cloud only for a short time: their links expire after 15 minutes, and Statute Cloud deletes the images 24 to 25 hours after it makes them. If you see "This image has expired. Generate the images again.", generate new options.

## Cost

Each image made costs 2 credits (the price when this page was written; the note above **Generate images** shows yours). That includes writing the prompt and, for a title poster, checking its text and the one free remake. If only some of the options were made, you are charged only for those. A refused image is not charged.

## What AI images cannot do

- Show real, named or recognisable people, or brand logos and trademarks. Such requests are refused.
- Show a WooCommerce product itself. See [Images for WooCommerce products](#images-for-woocommerce-products).
- Edit an image you already have, or make a new image from one.
- Put text in a scene. Text appears only on a title poster, and even then it can be misspelt.

## If an image cannot be made

- "This prompt cannot be made into an image, for example because it names a real person or a brand. Change the prompt and try again. No credits were charged." Images of real, named people and brand logos are not made.
- "The images could not be made this time. Try again." or "Statute Cloud did not return any usable images. Try again."
- "The image service is busy. Try again in a few minutes."
- "The image took too long to make. Try again. No credits were charged." The image model did not finish in time.
- "Statute Cloud took too long to answer. Try again in a moment." Statute Cloud did not answer in time. Try again.
- "The site stopped the request before the image was ready. Try again." Your site ended the request while it waited for the image, usually because the host stops requests that run too long. Statute SEO asks for more time where the host allows it. If it keeps happening, ask your host to let requests run for at least two minutes.
- "Too many images were requested in a short time." Wait the time it says and try again.
- "AI images are not available on Statute Cloud yet." Your Statute Cloud does not offer images yet.

## Related

- [Content AI overview](01-content-ai-overview.md)
- [Write an article with the article wizard](05-content-ai-article-wizard.md)
- [Write image alt text with AI](../ai-tools/14-ai-image-alt-text.md)
- [Generate a social sharing image](../ai-tools/12-social-image-generator.md)
