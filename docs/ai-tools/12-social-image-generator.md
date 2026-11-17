---
title: Generate a social sharing image
slug: social-image-generator
category: ai-tools
category_title: AI tools
tags: [ai, social, media]
order: 12
excerpt: Create a free branded 1200 × 630 image for Facebook and X from a post's title, preview it, and use it. It updates itself when the title or featured image changes.
plan: statute-cloud
screenshots: [ai-tools--social-image-generator--01-site-defaults.png, ai-tools--social-image-generator--02-generated.png]
updated: 2026-11-17
---

The social image generator makes the picture shown when a post is shared on Facebook, LinkedIn or X: the post's saved title set over a background, with your colours and logo. Social images are **free** on every plan. Only an AI background costs credits, and only when you click to make one.

Social images are made only when you click **Create social image**. Publishing a post never makes one by itself.

## Set the design once

1. Go to **Statute SEO > AI** and click **Open** on the **Social image** card.
2. Choose:
   - **Template**: **Gradient** or **Minimal**. Posts start with this template on the plain branded background. Over the featured image or an AI background they start with **Overlay**. Each post can pick another template.
   - **Primary colour** and **Secondary colour**. Leave them empty (**Use default**) for the Statute Cloud defaults.
   - **Logo**: **Theme logo**, **Custom logo URL** or **No logo**. For a custom logo, enter a public image address in **Logo URL**. Statute Cloud fetches the logo, so it must be reachable from the internet. Use a PNG, JPEG, WebP or GIF of at most 640 pixels and 1 MB; a larger logo is left out.
3. Click **Save**. You see "Social image settings saved."

![Site-wide social image settings](../_media/ai-tools--social-image-generator--01-site-defaults.png)

Only users with the Statute SEO **Settings** permission (administrators by default) can change these settings.

## Create an image for a post

1. Save the post.
2. Open the SEO drawer and the **Social** tab.
3. In **Social image**, choose the **Background**:
   - **Featured image**: the post's featured image, darkened under the title.
   - **AI background**: click **Make a background image** to have Statute Cloud make a picture of what the post is about, without text. This costs the AI image price (2 credits when this page was written); nothing is charged until you click. The background is kept and reused for free. **Make a new background image** makes another one; it replaces the one in use only when you use a preview drawn over it.
   - **Plain branded background**: your brand colours only.
4. Choose the **Template**: **Gradient**, **Minimal** or **Overlay**. **Overlay** sets the title over the background image, so it needs the featured image or an AI background.
5. Click **Create social image**. When it is ready, a **Preview** appears. Nothing is saved yet: the image is not in your Media Library and your Facebook and Twitter images are unchanged.
6. To try another look, change the background or template. The preview is made again, for free.
7. Click **Use this image**. The image is added to your Media Library and set as the post's Facebook and Twitter image. If you set either image yourself, you are asked before it is replaced. Or click **Discard** to drop the preview.

![A social image preview on the plain branded background with the Gradient template, with Use this image and Discard](../_media/ai-tools--social-image-generator--02-generated.png)

## Kept up to date for free

Once a post uses a generated social image, it is made again for free when you change the title, the featured image, the template or the brand settings and update the published post. This happens about 10 to 30 seconds after the update, and it never makes a new AI background.

An image you upload or pick yourself for Facebook or Twitter is never replaced.

## Titles a social image cannot show

Social images set the title in Latin, Greek and Cyrillic letters. They cannot show right-to-left scripts such as Arabic and Hebrew, or Chinese, Japanese, Korean, Indic and Thai text yet, or a title made only of emoji or symbols. For those posts, use the featured image or an image of your own as the Facebook and Twitter image. See [AI error messages and what to do](../troubleshooting/05-ai-error-messages.md#social-image-messages) for every social image message.

## What visitors and platforms see

The image is used in the page's `og:image` and `twitter:image` tags. Platforms cache shared links, so an old image can show for a while; use the platform's sharing debugger to refresh it.

## Related

- [Control how posts look when shared](../editor/07-social-tab.md)
- [Default social images and profiles](../titles-meta-and-schema/07-social-defaults.md)
