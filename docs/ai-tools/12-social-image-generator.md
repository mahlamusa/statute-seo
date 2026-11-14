---
title: Generate a social sharing image
slug: social-image-generator
category: ai-tools
category_title: AI tools
tags: [ai, social, media]
order: 12
excerpt: Create a branded 1200 × 630 image for Facebook and X from a post's title and excerpt, using your site-wide template, colours and logo.
plan: statute-cloud
screenshots: [ai-tools--social-image-generator--01-site-defaults.png, ai-tools--social-image-generator--02-generated.png]
updated: 2026-11-14
---

The social image generator makes the picture shown when a post is shared on Facebook, LinkedIn or X. It uses the post's saved title and excerpt and your site-wide design settings. It costs **1 credit** per image and needs the **Solo** plan or higher.

## Set the design once

1. Go to **Statute SEO > AI** and click **Open** on the **Social image** card.
2. Choose:
   - **Template**: **Gradient**, **Overlay (featured image)** (the post's featured image behind the title) or **Minimal**.
   - **Primary colour** and **Secondary colour**. Leave them empty (**Use default**) for the Statute Cloud defaults.
   - **Logo**: **Theme logo**, **Custom logo URL** or **No logo**. For a custom logo, enter a public PNG or JPG address in **Logo URL**. Statute Cloud fetches the logo, so it must be reachable from the internet.
3. Click **Save**. You see "Social image settings saved."

![Site-wide social image settings](../_media/ai-tools--social-image-generator--01-site-defaults.png)

Only administrators can change these settings.

## Generate an image for a post

1. Save the post.
2. Open the SEO drawer and the **Social** tab.
3. In **Generate a social image**, click **Generate image**.
4. When it is ready ("The social image is ready."), the image appears in the card. It is also added to your Media Library.
5. Click **Set as Facebook image** and/or **Set as Twitter image**. If the post already has one, you are asked before it is replaced.
6. Click **Save changes** in the drawer.

![A generated social image with Set as Facebook image and Set as Twitter image](../_media/ai-tools--social-image-generator--02-generated.png)

**Generate again** makes a new image (1 credit).

## What visitors and platforms see

The image is used in the page's `og:image` tag (and `twitter:image` if you set it, otherwise X uses the Facebook image). Platforms cache shared links, so an old image can show for a while; use the platform's sharing debugger to refresh it.

## Related

- [Control how posts look when shared](../editor/07-social-tab.md)
- [Default social images and profiles](../titles-meta-and-schema/07-social-defaults.md)
