---
title: Title and meta description templates
slug: title-and-meta-templates
category: titles-meta-and-schema
category_title: Titles, meta and schema
tags: [titles, meta-description, settings]
order: 1
excerpt: Set the default SEO title and meta description for every post and page that has no custom values, and control title rewriting and capitalisation.
plan: free
screenshots: [titles-meta-and-schema--title-and-meta-templates--01-posts-and-pages.png, titles-meta-and-schema--title-and-meta-templates--02-site-identity.png]
updated: 2026-11-14
---

You do not have to write an SEO title for every post. Templates give each post and page a sensible title and description automatically, built from variables such as the post title and your site name. A custom title or description in the SEO drawer always wins over the template.

## Edit the post and page templates

1. Go to **Statute SEO > Settings** and click **Titles & Meta** in the sidebar.
2. In the **Posts** card, edit:
   - **Post title template** (default: Post title, separator, Site name, which is `%title% %sep% %sitename%`),
   - **Post description template** (default: Excerpt, which is `%excerpt%`).
3. In the **Pages** card, edit **Page title template** and **Page description template** the same way.
4. Click in a template to open the list of variables, then click a variable to add it as a chip. Type plain text between chips. Click the **×** on a chip to remove it.
5. Click **Save changes**.

![Posts and Pages template cards](../_media/titles-meta-and-schema--title-and-meta-templates--01-posts-and-pages.png)

Other public post types (except WooCommerce products, which have their own formats) use the **Posts** templates.

## Where templates are used

For a post or page with no custom SEO title, Statute SEO uses the title template for the page's `<title>`, the search preview, the list columns and the SEO checks. With no custom meta description, the description template fills the `<meta name="description">` tag. Share titles (`og:title` and `twitter:title`) are different: without a custom SEO or social title they use the plain post title, without the template. For example, with the default post template a post called "Spring planting checklist" on a site called "Example Site" gets:

```html
<title>Spring planting checklist - Example Site</title>
```

In the SEO drawer, the template shows in grey in the empty field, so you can see what will be used.

## Site identity and title formatting

The **Site identity & title formatting** card has settings that affect every title:

| Setting | Default | What it does |
|---|---|---|
| **Website name** | empty (uses the WordPress site title) | The name the **Site name** variable (`%sitename%`) becomes in every title and description, and the name used for your site in structured data and social tags (`og:site_name`). |
| **Title separator** | `-` | The character the **Separator** variable (`%sep%`) becomes, for example "My Post - My Site". |
| **Rewrite title** | on | Lets Statute SEO set the page `<title>`. Turn it off only if another plugin or your theme must control titles. |
| **Capitalize titles** | off | Capitalises Each Word of the title in the `<title>` tag, including titles built from a template. |
| **Knowledge graph type** | Organization | Whether your site is an Organization or a Person in structured data. See [Structured data Statute SEO adds](08-structured-data-overview.md). |
| **Twitter card type** | `summary_large_image` | The default X card style. Posts can override it in the drawer's Social tab. |

![The Site identity & title formatting card](../_media/titles-meta-and-schema--title-and-meta-templates--02-site-identity.png)

## Tips

- Keep the site name at the end of the title template. People read the start of a title first.
- `%excerpt%` uses the post excerpt, or the first 30 words of the content if there is no excerpt. Write excerpts for your key posts to control this.
- Templates are a safety net. For important pages, write a custom title and description in the drawer.

## Troubleshooting

- **Titles on the site do not follow the template.** Check that **Rewrite title** is on, that the post has no custom SEO title, and clear your page cache. See [My SEO title doesn't show on the site](../troubleshooting/02-title-not-changing.md).

## Related

- [Template variables reference](02-template-variables.md)
- [Homepage title, description and robots](03-homepage-seo.md)
- [Write the SEO title and meta description](../editor/02-seo-title-and-description.md)
