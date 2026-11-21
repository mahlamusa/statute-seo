---
title: Add missing image alt and title text automatically
slug: image-seo
category: modules
category_title: Modules
tags: [modules, media]
order: 3
excerpt: The Image SEO module fills in alt and title attributes for images that have none, using a format such as the post title. Here is what it changes, what it leaves alone and how it differs from AI alt text.
plan: free
screenshots: [modules--image-seo--01-module-card.png, modules--image-seo--02-settings.png]
updated: 2026-11-21
---

Alt text describes an image for people using screen readers and for search engines. The Image SEO module adds alt text, and optionally a title attribute, to images on your pages that have none, using a simple format such as the post title. It changes the page as it is shown; your saved posts and Media Library are not edited.

## Switch it on

Image SEO is off by default, because it changes the alt and title text your pages show.

1. Go to **Statute SEO > Modules** and switch on **Image SEO**.
2. Click **Settings** on its card, or go to **Statute SEO > Settings > Image SEO**.

![The Image SEO module card switched on](../_media/modules--image-seo--01-module-card.png)

## Choose the formats

![Image SEO settings](../_media/modules--image-seo--02-settings.png)

| Setting | Default | What it does |
|---|---|---|
| **Add missing alt text** | On | Images with no alt text, or an empty one, get alt text built from the format below. Decorative images are left alone. |
| **Alt text format** | `%title%` | The text to use. |
| **Add missing title attributes** | Off | Images with no title attribute get one (the tooltip shown on hover). |
| **Title format** | `%title%` | The text to use. |

You can mix fixed words and these variables:

| Variable | Replaced with |
|---|---|
| `%title%` | The title of the post the image appears in |
| `%filename%` | The image's file name, without the extension and with dashes and underscores turned into spaces (`monument-valley-sunset.jpg` becomes "monument valley sunset") |
| `%category%` | The post's first category |
| `%sitename%` | Your site title |

Click **Save changes**.

## Which images it changes

Image SEO works on images in post content, on featured images, and, with WooCommerce, on product images.

Alt text is added when the image has none or an empty one (`alt=""`). The WordPress block editor saves `alt=""` for images you leave without alt text, so those images are filled in too. An image you have marked as **decorative** keeps its empty alt, so screen readers still skip it: an empty alt together with `role="presentation"`, `role="none"` or `aria-hidden="true"`. This is the same rule the SEO checks and the Site Auditor use.

A title attribute is added only when the image has no title attribute at all. In practice:

| Image | Result |
|---|---|
| Added in a Custom HTML block or old content with no alt attribute | Gets alt text from your format |
| Added with the block editor's Image block, alt text left empty | Gets alt text from your format |
| Marked decorative (empty alt with `role="presentation"`, `role="none"` or `aria-hidden="true"`) | Left as it is (empty alt) |
| Has alt text you wrote | Left as it is |

For example, on a post titled "Docs demo: How to bake sourdough bread at home", an image written as `<img src="monument-valley-sunset.jpg" width="600">` is shown to visitors and search engines as:

```html
<img decoding="async" alt="Docs demo: How to bake sourdough bread at home" src="…/monument-valley-sunset.jpg" width="600">
```

To check your own pages, open a post, view the page source (Ctrl+U, or Cmd+Option+U on a Mac) and search for `<img`.

## Image SEO or AI alt text?

| | Image SEO module | AI alt text |
|---|---|---|
| Cost | Free | 1 Statute Cloud credit per image |
| What it writes | The same pattern for every image, such as the post title | A description of what is actually in each image, using the post's focus keyword where it fits |
| Where it's stored | Added when the page is shown; nothing is saved | Saved to the image in the Media Library, and optionally copied into the posts that show it |
| Images it covers | Images with no alt text or an empty one, except decorative images | Media Library images with no alt text |

The post title is better than nothing, but it describes the post, not the picture. For images that carry meaning (products, charts, photos of your work), write the alt text yourself or use [Write image alt text with AI](../ai-tools/14-ai-image-alt-text.md). Use Image SEO as a safety net for older content.

## SEO checks and the audit

The editor's "all images have alt" check and the Site Auditor's "images missing alt text" warning read the alt text saved in your content, so text added by Image SEO on the fly does not make them pass.

An empty alt text (`alt=""`) on its own counts as missing. To mark an image as decorative so it does not fail the check, give it an empty alt and also `role="presentation"` (or `role="none"`) or `aria-hidden="true"`. The easy way is the Image block's **Mark as decorative** checkbox in the block settings, in newer WordPress versions: it saves an empty alt with `role="none"`. Without the checkbox, add the attributes in the block's **Edit as HTML** view. The Site Auditor counts images the same way, and copying AI alt text into your posts leaves decorative images alone.

## Related

- [Write image alt text with AI](../ai-tools/14-ai-image-alt-text.md)
- [Every SEO check explained](../editor/05-seo-checks-reference.md)
- [Every module at a glance](02-module-reference.md)
