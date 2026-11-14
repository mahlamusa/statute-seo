---
title: Homepage title, description and robots
slug: homepage-seo
category: titles-meta-and-schema
category_title: Titles, meta and schema
tags: [titles, meta-description, robots]
order: 3
excerpt: Set the title, description, robots rules and social sharing text for your homepage, and check the result in the preview and the page source.
plan: free
screenshots: [titles-meta-and-schema--homepage-seo--01-serp-preview.png, titles-meta-and-schema--homepage-seo--02-homepage-card.png]
updated: 2026-11-14
---

Your homepage is usually the page that ranks for your brand name, so it deserves a hand-written title and description. Where you set them depends on what your homepage shows.

## If your homepage shows your latest posts

1. Go to **Statute SEO > Settings > Titles & Meta**.
2. In the **Homepage** card, fill in:
   - **Homepage title**: click in the field to add variables such as **Site name** and the **Separator**, and type the rest. Leave it blank to use the WordPress site title.
   - **Homepage description**: one sentence of 120–160 characters that sums up your site. Site variables such as `%sitename%`, `%sep%` and `%tagline%` are filled in here too, in the meta description and in the share tags.
3. Click **Save changes**.
4. Check the **SERP preview** at the top of the page. It shows the homepage title and description, with character counts.

![The SERP preview showing the homepage title and description](../_media/titles-meta-and-schema--homepage-seo--01-serp-preview.png)

![The Homepage card](../_media/titles-meta-and-schema--homepage-seo--02-homepage-card.png)

## If your homepage is a static page

When **Settings > Reading** in WordPress uses a static page as the homepage, open that page and set its SEO title and description in the SEO drawer. Values set on the page win over the **Homepage** card. The card's values are used only when the page's own fields are empty.

## Homepage robots

The **Homepage** card also has robots fields for the front page only:

- **Homepage robots**: directives such as `noindex`, one per line.
- **Homepage advanced robots**: directives such as `max-snippet:-1` or `max-image-preview:large`, one per line.

When **Homepage robots** has any directives, they replace the site-wide **Default robots meta** on the homepage; when it is empty, the homepage uses the site-wide setting. **Homepage advanced robots** is added to the site-wide advanced robots settings. Leave both empty unless you have a reason. A `noindex` here hides your homepage from search engines.

## Homepage social sharing text

When someone shares your homepage, Statute SEO uses **Homepage OG title** and **Homepage OG description** from **Statute SEO > Settings > Social**. If the OG title is empty, the share title is your site name (the **Website name** setting, or the WordPress site title). If the OG description is empty, the homepage description is used, then your WordPress tagline. If your homepage is a static page, the OG title and description set on that page in the SEO drawer come first. See [Default social images and profiles](07-social-defaults.md).

## What you see on the front end

After setting the title to **Site name**, **Separator**, "Easy home gardening guides" and a description, the homepage source on our test site showed (address replaced by `example.com`, site name by "Example Site"):

```html
<meta name="description" content="Simple, practical guides to planning and growing a small vegetable garden at home, from choosing a sunny spot to your first harvest." />
<link rel="canonical" href="https://example.com/" />
...
<meta property="og:type" content="website" />
<meta property="og:url" content="https://example.com/" />
<meta property="og:description" content="Simple, practical guides to planning and growing a small vegetable garden at home, from choosing a sunny spot to your first harvest." />
...
<title>Example Site - Easy home gardening guides</title>
```

The homepage canonical always points to your site's root address.

## Tips

- Lead with what you do, not only your brand: "Example Site - Easy home gardening guides" tells searchers more than "Example Site - Home".
- Webmaster verification tags (Google, Bing) are only printed on the homepage. See [Verify your site with Google and Bing](12-webmaster-verification.md).

## Related

- [Set your site name, separator and homepage meta](../getting-started/05-set-site-titles-and-homepage.md)
- [Title and meta description templates](01-title-and-meta-templates.md)
- [Robots meta and noindex rules](04-robots-meta-and-noindex.md)
