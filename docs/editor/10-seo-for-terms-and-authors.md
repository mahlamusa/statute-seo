---
title: SEO for categories, tags and author pages
slug: seo-for-terms-and-authors
category: editor
category_title: The SEO editor
tags: [editor, titles, meta-description]
order: 10
excerpt: Give category, tag and author archive pages their own SEO title, description and robots settings, and categories and tags their own social settings, with the same SEO drawer you use for posts.
plan: free
screenshots: [editor--seo-for-terms-and-authors--01-category-list-chip.png, editor--seo-for-terms-and-authors--02-term-drawer.png, editor--seo-for-terms-and-authors--03-users-list-chip.png]
updated: 2026-11-17
---

Category, tag and author archive pages can rank in search too. Statute SEO adds the SEO drawer to them, so you can set their title and description just like a post.

## Edit SEO for a category or tag

1. Go to **Posts > Categories** (or **Posts > Tags**, or any other public taxonomy, such as product categories).
2. Find the term and click the chip in the **SEO** column.

   ![The SEO column on the Categories screen](../_media/editor--seo-for-terms-and-authors--01-category-list-chip.png)

3. The drawer opens with three tabs: **General**, **Social** and **Advanced**.
4. On **General**, fill in the **SEO title** and **Meta description**. You can also add focus keywords.
5. Click **Save changes**.

![The SEO drawer for a category, with title and description filled in](../_media/editor--seo-for-terms-and-authors--02-term-drawer.png)

On **Social** you can set Open Graph and X values for the archive. On **Advanced** you can set a canonical URL and noindex or nofollow for the archive.

## Edit SEO for an author page

1. Go to **Users** and click the chip in the **SEO** column, or open a user's profile and click the **SEO** chip.

   ![The SEO column on the Users screen](../_media/editor--seo-for-terms-and-authors--03-users-list-chip.png)

2. The drawer opens with two tabs: **General** and **Advanced**. Authors have no **Social** tab.
3. Fill in the **SEO title** and **Meta description** for the author archive (`/author/username/`).
4. On **Advanced**, tick **noindex** if the author page should stay out of search results, or set a **Canonical URL** if another page should rank instead of the author archive.
5. Click **Save changes**.

If an author has no SEO description, Statute SEO uses the **Author archive description** template from **Statute SEO > Settings > Titles & Meta > Archive pages**. See [Author, date, search and 404 page titles](../titles-meta-and-schema/05-archive-and-special-pages.md).

When someone shares an author page, the Open Graph and X title is the author's display name, and the description is the author's **Meta description**, or their profile **Biographical Info** when that is empty.

## The SEO chip on terms and users

Categories, tags and authors do not have an SEO audit, so their chip does not show a full score. It shows how complete their SEO fields are:

| Chip | Meaning |
|---|---|
| **100** | Both SEO title and meta description are set. |
| **50** | Only one of them is set. |
| **0** (Critical) | Neither is set. |

## What you see on the front end

The category archive from the example above, as it appears in the page source on our test site (address replaced by `example.com`):

```html
<meta name="description" content="Practical guides for planning, planting and looking after a small home garden, written for complete beginners and busy weekend gardeners." />
<link rel="canonical" href="https://example.com/category/uncategorized/" />
<meta property="og:title" content="Garden guides and tips" />
<title>Garden guides and tips</title>
```

You can use variables (type **@**) in category, tag and author titles and descriptions, for example the **Separator** and **Site Name** chips. Statute SEO fills them in on the archive page.

## Tips

- Write a short introduction for important category pages in the category's own **Description** field (Posts > Categories). Many themes show it on the archive, which gives the page unique content.
- If you have many thin tag pages, consider **Noindex empty taxonomies** in Titles & Meta, or noindex individual tags. See [Robots meta and noindex rules](../titles-meta-and-schema/04-robots-meta-and-noindex.md).

## Related

- [Open the SEO drawer](01-open-the-seo-drawer.md)
- [Author, date, search and 404 page titles](../titles-meta-and-schema/05-archive-and-special-pages.md)
