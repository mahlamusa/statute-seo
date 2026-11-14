---
title: Leave content out of your sitemap
slug: exclude-from-sitemap
category: sitemaps-and-indexing
category_title: Sitemaps and indexing
tags: [sitemap, robots]
order: 2
excerpt: Keep posts, pages, categories and tags out of your XML sitemap by ID, by marking them noindex, or by leaving out empty categories and tags.
plan: free
screenshots: [sitemaps-and-indexing--exclude-from-sitemap--01-exclude-fields.png, sitemaps-and-indexing--exclude-from-sitemap--02-drawer-noindex.png]
updated: 2026-11-14
---

Your sitemap should list the pages you want people to find in search. Thank-you pages, test pages and thin archive pages are better left out. Statute SEO gives you three ways to do that.

## Option 1: exclude by ID

Use this for content you still want indexed but don't want listed in the sitemap.

1. Find the ID of the post, page or term. In **Posts > All Posts**, hover over the title and look at the link in your browser's status bar: the number after `post=` is the ID. For categories and tags, the number after `tag_ID=`.
2. Go to **Statute SEO > Settings > Sitemap**.
3. Enter post and page IDs in **Exclude posts**, separated by commas (for example `12, 48, 301`).
4. Enter category, tag or other term IDs in **Exclude terms**.
5. Click **Save changes**.

![The Exclude posts and Exclude terms fields in the Sitemap settings](../_media/sitemaps-and-indexing--exclude-from-sitemap--01-exclude-fields.png)

## Option 2: mark the content noindex

Use this for content you don't want in search results at all. A noindex post or term is left out of the sitemap automatically.

For a post or page:

1. Open the SEO drawer for the post (the score chip in the editor header or on the post's row).
2. Click the **Advanced** tab.
3. Under **Robots directives**, tick **noindex** ("Hide from search engines").
4. Click **Save changes**.

![The noindex option in the Advanced tab of the SEO drawer](../_media/sitemaps-and-indexing--exclude-from-sitemap--02-drawer-noindex.png)

Categories, tags and author profiles have the same **Advanced** tab in their SEO drawer: open it from the SEO chip on **Posts > Categories**, **Posts > Tags** or **Users**.

## Option 3: leave out empty categories and tags

Categories and tags with no posts make thin pages.

1. Go to **Statute SEO > Settings > Titles & Meta**.
2. In **Indexing & robots**, turn on **Noindex empty taxonomies**.
3. Click **Save changes**.

Empty terms then get a noindex tag and are left out of the taxonomy sitemaps.

## Other things that keep content out

- Drafts, scheduled and private posts are never listed; only published content is.
- A whole post type is left out when it is not chosen under **Statute SEO > Settings > Optimization > Post types**.

## Check the result

Open your sitemap, for example `https://your-site.com/sitemap-page-1.xml`, and check the address is gone. The sitemap updates as soon as you save.

## Related

- [Set up XML sitemaps](01-xml-sitemaps.md)
- [Robots meta and noindex rules](../titles-meta-and-schema/04-robots-meta-and-noindex.md)
- [Help AI search tools read your site with llms.txt](05-llms-txt.md)
