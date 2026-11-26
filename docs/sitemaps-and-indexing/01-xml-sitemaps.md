---
title: Set up XML sitemaps
slug: set-up-xml-sitemaps
category: sitemaps-and-indexing
category_title: Sitemaps and indexing
tags: [sitemap, settings]
order: 1
excerpt: Statute SEO builds an XML sitemap index of your posts, pages, categories and tags so search engines find all your content. Learn where it is and how to set it up.
plan: free
screenshots: [sitemaps-and-indexing--xml-sitemaps--01-settings.png, sitemaps-and-indexing--xml-sitemaps--02-sitemap-index.png, sitemaps-and-indexing--xml-sitemaps--03-post-sitemap.png]
updated: 2026-11-15
---

An XML sitemap is a list of the pages on your site that you want search engines to find. Statute SEO builds one for you and keeps it up to date as you publish.

## Check the Sitemap module is on

The **Sitemap** module is on by default. If your sitemap does not load, go to **Statute SEO > Modules** and make sure **Sitemap** is switched on.

While the module is on, Statute SEO turns off the sitemap WordPress builds itself, so search engines see one sitemap. Old links to `/wp-sitemap.xml` are redirected to the new index.

## Find your sitemap

Open `https://your-site.com/sitemap_index.xml`. This is the **sitemap index**: a list of smaller sitemaps, one for each type of content.

![The sitemap index on the front end, listing sub-sitemaps for posts, pages, categories and product categories](../_media/sitemaps-and-indexing--xml-sitemaps--02-sitemap-index.png)

Each sub-sitemap lists the addresses of that type and when each was last changed:

- `sitemap-post-1.xml`, `sitemap-page-1.xml` and one for each other post type you choose.
- `sitemap-category-1.xml`, `sitemap-post_tag-1.xml` and one for each other public taxonomy, such as `sitemap-product_cat-1.xml` for WooCommerce product categories.
- `sitemap-author-1.xml` when the authors sitemap is on.

The number at the end is the page. When a type has more entries than **Items per page**, it is split over `-1`, `-2` and so on.

If your site uses **Plain** permalinks (**Settings > Permalinks**), these addresses do not exist. The sitemap index is then at `https://your-site.com/?statute_seo_sitemap=index`, and the index links to each sub-sitemap at its plain address, such as `?statute_seo_sitemap=post&statute_seo_sitemap_page=1`.

![A post sitemap with post addresses, last-modified dates and, with Include images on, image entries](../_media/sitemaps-and-indexing--xml-sitemaps--03-post-sitemap.png)

## What is included

- Published posts of each post type chosen under **Statute SEO > Settings > Optimization > Post types** (posts, pages and, on a site with Elementor landing pages, landing pages by default).
- Elementor landing pages are listed in their own `sitemap-e-landing-page-1.xml` while **Landing Pages** is chosen there. Remove it from the post types to take them out of the sitemap. Elementor templates are never listed.
- Every public taxonomy, such as categories and tags.
- Not included: drafts, private posts, anything marked **noindex**, and the posts and terms you exclude. See [Leave content out of your sitemap](02-exclude-from-sitemap.md).

## Change the sitemap settings

1. Go to **Statute SEO > Settings** and click **Sitemap** in the sidebar.
2. Change the settings you need (below).
3. Click **Save changes**.

![The Sitemap settings section](../_media/sitemaps-and-indexing--xml-sitemaps--01-settings.png)

| Setting | Default | What it does |
|---|---|---|
| **Items per page** | 200 | The most addresses in one sub-sitemap. Larger types are split over several files. |
| **Include images** | Off | Adds the images used in each post (`<image:image>` entries) so search engines can find them. |
| **Include featured image** | On | Adds each post's featured image to its entry. Only takes effect when **Include images** is on. |
| **Exclude posts** | Empty | Comma-separated post IDs to leave out. |
| **Exclude terms** | Empty | Comma-separated category, tag or other term IDs to leave out. |
| **Authors sitemap** | Off | Adds a sitemap of author archive pages. |

## How the sitemap stays up to date

Statute SEO keeps a copy of each sitemap for up to 12 hours. It clears that copy as soon as you publish, update or delete a post, term or user, or activate or deactivate a plugin, so new content shows straight away.

Sitemaps send an `X-Robots-Tag: noindex, follow` header. That stops the XML file itself appearing in search results; search engines still follow the addresses in it.

## Next steps

- [Submit your sitemap to Google and Bing](03-submit-sitemap.md)
- [Leave content out of your sitemap](02-exclude-from-sitemap.md)

## Related

- [My sitemap shows a 404](../troubleshooting/01-sitemap-not-working.md)
- [Edit robots.txt](04-robots-txt-editor.md)
