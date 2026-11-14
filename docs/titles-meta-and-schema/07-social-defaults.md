---
title: Default social images and profiles
slug: social-defaults
category: titles-meta-and-schema
category_title: Titles, meta and schema
tags: [social, settings]
order: 7
excerpt: Set a default share image, the homepage's share title and description, and your Facebook page and X username, so every shared page looks right.
plan: free
screenshots: [titles-meta-and-schema--social-defaults--01-social-settings.png]
updated: 2026-11-14
---

Every page needs an image when it is shared on Facebook, LinkedIn or X. **Statute SEO > Settings > Social** holds the site-wide defaults that fill the gaps when a page has nothing of its own.

## Set the defaults

1. Go to **Statute SEO > Settings** and click **Social** in the sidebar (under **Output**).
2. Fill in the fields below.
3. Click **Save changes**.

![The Social settings](../_media/titles-meta-and-schema--social-defaults--01-social-settings.png)

| Field | What it does |
|---|---|
| **Default OG image** | The URL of an image used when a post has no OG image of its own and no featured image. Use a 1200 × 630 image, such as your logo on a plain background. |
| **Homepage OG title** | The share title (`og:title`) for your front page. Falls back to your site name when empty. |
| **Homepage OG description** | The share description (`og:description`) for your front page. Falls back to the homepage meta description, then your WordPress tagline, when empty. |
| **Facebook page URL** | The full address of your Facebook page, for example `https://www.facebook.com/yourpage`. Printed as `article:publisher` on posts and added to the `sameAs` list of your Organization's structured data. |
| **Twitter (X) username** | Your X handle, with or without the @ (a full `x.com` profile address also works). Printed as `twitter:site` on every page and added to the Organization's `sameAs` list as your X profile address. |

Values that are not a valid Facebook address or X handle are left out of the page.

## The order Statute SEO uses for share images

For a post or page, the share image (`og:image`) comes from the first of these that is set:

1. The **OG image** in the post's SEO drawer (Social tab).
2. The post's **featured image**.
3. The **Default OG image** from Settings > Social.
4. Your site icon (Appearance > Customize > Site Identity).

The X image (`twitter:image`) uses the post's **Twitter image** first, then its OG image or featured image. When neither is set, no `twitter:image` tag is printed and X uses the `og:image` instead, so the default image still shows.

## Card type

The default X card style is not on this screen. It is the **Twitter card type** in **Statute SEO > Settings > Titles & Meta > Site identity & title formatting** (default `summary_large_image`, a wide image above the text). Each post can choose **Summary** or **Large image** in its Social tab.

## Check the result

View the source of a page with no featured image and look for `og:image`. Or paste the page address into Facebook's Sharing Debugger or LinkedIn's Post Inspector to see the card.

## Tips

- Choose a default image that still makes sense when cropped to a square. Some networks crop it.
- Keep images under 2 MB. The SEO checks warn about larger share images.

## Related

- [Control how posts look when shared](../editor/07-social-tab.md)
- [Homepage title, description and robots](03-homepage-seo.md)
- [Structured data Statute SEO adds](08-structured-data-overview.md)
