---
title: Template variables reference
slug: template-variables
category: titles-meta-and-schema
category_title: Titles, meta and schema
tags: [titles, meta-description, settings]
order: 2
excerpt: Every variable you can use in Statute SEO titles, descriptions and other templates, and what each one becomes on your site.
plan: free
screenshots: [titles-meta-and-schema--template-variables--01-variable-menu.png]
updated: 2026-11-17
---

Variables are placeholders written between percent signs, such as `%sitename%`. Statute SEO swaps them for real values when the page loads. In the SEO drawer and in **Settings > Titles & Meta** they appear as chips, and you insert them from a list instead of typing them:

- **SEO drawer:** type **@** in a title or description field and pick a variable.
- **Settings templates:** click in the template and pick a variable from the menu that opens. Each field only lists the variables that make sense for it.

![The variable menu of the post title template](../_media/titles-meta-and-schema--template-variables--01-variable-menu.png)

## General variables

Use these in post, page, homepage and archive titles and descriptions, and in the drawer's SEO and social fields.

| Variable | Chip | Becomes |
|---|---|---|
| `%title%` | Post title | The title of the post or page |
| `%excerpt%` | Excerpt / Post Excerpt | The excerpt, or the first 30 words of the content |
| `%sitename%` | Site name | The **Website name** from Titles & Meta, or your WordPress site title when that is empty. `%site_name%` works too. |
| `%sitedesc%` | Tagline | Your WordPress tagline. `%tagline%` works too. |
| `%sep%` | Separator | The **Title separator** from Titles & Meta (default `-`) |
| `%page%` | | "Page 2", "Page 3" and so on, on paginated archives, or nothing on page 1. Titles only. |
| `%primary_category%` | Primary Category (SEO drawer) | The post's primary category: the one chosen in **Primary category** on the drawer's Advanced tab, or its first category |

## Archive and special page variables

| Variable | Chip | Use in | Becomes |
|---|---|---|---|
| `%term_title%` | Term Name | Category, tag and other term titles and descriptions | The term name |
| `%term_description%` | | Category, tag and other term descriptions | The term's description, without HTML |
| `%user_name%` | Author name | Author archive title and description | The author's display name |
| `%date%` | Date | Date archive title | The archive date, for example "November 2026" on `/2026/11/` or "2026" on `/2026/` |
| `%search_query%` | Search query | Search title | What the visitor searched for. `%searchquery%` works too. |

These variables are filled in in the page `<title>`, in the meta description of terms and author archives, and in their share tags (Open Graph and X). The site variables (`%sitename%`, `%sep%`, `%tagline%` and their alternatives) also work in a homepage description when the homepage shows your latest posts.

## WooCommerce variables

Available with the WooCommerce module on, in **Settings > WooCommerce SEO** formats. See [WooCommerce SEO](../integrations/01-woocommerce-seo.md).

| Variable | Becomes |
|---|---|
| `%product_name%` | The product name |
| `%product_price%` | The product price as plain text |
| `%product_sku%` | The product SKU |
| `%product_shortdesc%` | The product short description |
| `%product_category%` | The product's categories |
| `%term_title%` | The product category name (category title format) |

## bbPress, BuddyPress and Web Stories variables

| Integration | Variables |
|---|---|
| bbPress | `%forum_title%`, `%topic_title%`, `%user_name%` (forum profiles) |
| BuddyPress | `%user_name%`, `%user_login%` (member pages), `%group_name%`, `%group_description%`, `%member_count%` (group pages) |
| Web Stories | `%poster_url%` (the story's poster image) |

See [bbPress forum SEO](../integrations/04-bbpress-seo.md), [BuddyPress SEO](../integrations/05-buddypress-seo.md) and [Web Stories SEO](../integrations/06-web-stories-seo.md).

## Image SEO variables

Used in **Settings > Image SEO** for automatic alt and title text. See [Add missing image alt and title text automatically](../modules/03-image-seo.md).

| Variable | Becomes |
|---|---|
| `%title%` | The title of the post the image is in |
| `%filename%` | The image file name |
| `%category%` | The post's category |
| `%sitename%` | Your site title |

## RSS variables

Used in **Settings > General > RSS before content / RSS after content**. These are written in capitals. See [General settings: links, RSS and category base](../settings-and-tools/01-general-settings.md).

| Variable | Becomes |
|---|---|
| `%POSTLINK%` | A link to the post |
| `%BLOGLINK%` | A link to your site |
| `%BLOGDESCLINK%` | A link to your site with its tagline |

## Tips

- A variable that has no value on a page (for example `%page%` on page 1) becomes nothing. Check that your title still reads well without it.
- Typing an unknown variable leaves it as plain text, so check the spelling. The chip menu avoids typos.

## Related

- [Title and meta description templates](01-title-and-meta-templates.md)
- [Author, date, search and 404 page titles](05-archive-and-special-pages.md)
- [Write the SEO title and meta description](../editor/02-seo-title-and-description.md)
