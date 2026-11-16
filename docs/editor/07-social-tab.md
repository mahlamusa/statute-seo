---
title: Control how posts look when shared
slug: social-tab
category: editor
category_title: The SEO editor
tags: [social, editor]
order: 7
excerpt: Use the Social tab to set the title, description and image that Facebook, LinkedIn and X show when someone shares your page, and preview the card first.
plan: free
screenshots: [editor--social-tab--01-preview.png, editor--social-tab--02-open-graph-fields.png, editor--social-tab--03-x-card.png]
updated: 2026-11-16
---

When someone shares your page on Facebook, LinkedIn or X, those sites build a card from tags in your page head: **Open Graph** tags for Facebook and LinkedIn, and **Twitter card** tags for X. Statute SEO writes these tags for every page. The **Social** tab lets you change them for one post.

You do not have to fill anything in. Each field falls back to your SEO title, meta description and featured image.

## Preview the card

1. Open the SEO drawer (see [Open the SEO drawer](01-open-the-seo-drawer.md)) and click the **Social** tab.
2. The **Open graph preview** card shows the share card. Switch between **Facebook** and **X / Twitter** at the top right.

![The Open Graph preview on the Social tab](../_media/editor--social-tab--01-preview.png)

## Set Facebook and LinkedIn values

In the **Facebook & LinkedIn** card:

| Field | Leave empty to use |
|---|---|
| **OG title** | The SEO title, then the post title. |
| **OG description** | The meta description, then the post excerpt. |
| **OG image** | The featured image. Click to choose or upload an image, drop a file, or paste a URL. Use 1200 × 630 PNG or JPG. |

You can type **@** in the title and description fields to insert variables, as in the General tab.

![Open Graph fields with their fallbacks shown as placeholders](../_media/editor--social-tab--02-open-graph-fields.png)

If a post has no OG image and no featured image, Statute SEO uses the **Default OG image** from **Statute SEO > Settings > Social**. See [Default social images and profiles](../titles-meta-and-schema/07-social-defaults.md).

## Set X (Twitter) values

In the **Card on X** card:

| Field | What it does |
|---|---|
| **Card type** | **Summary** (small square image) or **Large image** (wide image above the text). Saved for this post only. The site-wide default is the **Twitter card type** in **Statute SEO > Settings > Titles & Meta**. |
| **Twitter title** | Leave empty to use the OG title (then the SEO title). |
| **Twitter description** | Leave empty to use the OG description (then the meta description). |
| **Twitter image** | Leave empty to use the OG image (then the featured image). |

![The Card on X settings](../_media/editor--social-tab--03-x-card.png)

Click **Save changes** when you are done.

## What you see on the front end

The demo post's source on our test site (address replaced by `example.com`, site name by "Example Site"). The Social tab was left empty, so every tag uses the SEO title, meta description and featured image:

```html
<!-- Statute SEO: Open Graph -->
<meta property="og:locale" content="en_US" />
<meta property="og:site_name" content="Example Site" />
<meta property="og:type" content="article" />
<meta property="og:title" content="Plan a Small Vegetable Garden: 7 Easy Steps - Example Site" />
<meta property="og:description" content="Plan a small vegetable garden in one weekend: pick a sunny spot, size your beds, choose easy crops and prepare the soil. A simple guide for beginners." />
<meta property="og:url" content="https://example.com/docs-demo-vegetable-garden/" />
<meta property="article:published_time" content="2026-11-14T13:53:57+00:00" />
<meta property="article:modified_time" content="2026-11-14T13:54:51+00:00" />
<meta property="article:author" content="admin" />
<meta property="og:image" content="https://example.com/wp-content/uploads/2026/11/docs-demo-vegetable-garden-beds.png" />
<meta property="og:image:width" content="1200" />
<meta property="og:image:height" content="630" />

<!-- Statute SEO: Twitter Card -->
<meta name="twitter:card" content="summary_large_image" />
<meta name="twitter:title" content="Plan a Small Vegetable Garden: 7 Easy Steps - Example Site" />
<meta name="twitter:description" content="Plan a small vegetable garden in one weekend: pick a sunny spot, size your beds, choose easy crops and prepare the soil. A simple guide for beginners." />
<meta name="twitter:image" content="https://example.com/wp-content/uploads/2026/11/docs-demo-vegetable-garden-beds.png" />
```

Posts get `og:type` "article" with publish and update times. Pages get "website".

## Generate a share image with AI

If your site is connected to Statute Cloud, the Social tab can create a 1200 × 630 share image for you, free on every plan. You see a preview first, and it is set as the OG and Twitter image only when you click **Use this image**. See [Generate a social sharing image](../ai-tools/12-social-image-generator.md).

## Tips

- Facebook and LinkedIn cache share cards. After a change, use each network's sharing debugger to fetch the page again.
- The Open Graph image and Twitter image checks in the SEO score pass when an image is set and loads and is under 2 MB.

## Related

- [Default social images and profiles](../titles-meta-and-schema/07-social-defaults.md)
- [Write the SEO title and meta description](02-seo-title-and-description.md)
