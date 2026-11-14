---
title: Help AI search tools read your site with llms.txt
slug: llms-txt
category: sitemaps-and-indexing
category_title: Sitemaps and indexing
tags: [llms-txt, settings]
order: 5
excerpt: Statute SEO publishes llms.txt and llms-full.txt, plain-text summaries of your site for AI tools. Learn what they contain and how to set them up.
plan: free
screenshots: [sitemaps-and-indexing--llms-txt--01-settings.png, sitemaps-and-indexing--llms-txt--02-front-end.png]
updated: 2026-11-14
---

`llms.txt` is a proposed standard: a plain-text file at the root of your site that gives AI tools and large language models a short, readable map of your content. Statute SEO creates two files for you:

- `https://your-site.com/llms.txt`: your site name, a short description, and a list of your posts and pages with their titles, links and descriptions.
- `https://your-site.com/llms-full.txt`: the same list, plus the text of each post.

Both are on by default. You don't need a module or Statute Cloud.

Support for llms.txt varies between AI tools; publishing it does no harm and takes no work once set up.

## See your llms.txt

Open `https://your-site.com/llms.txt`. It looks like this:

```
# Your Site Name

> A short description of your site.

## Blog Posts

- [Post title](https://your-site.com/post/): The post's meta description.

## Pages

- [About us](https://your-site.com/about/): The page's meta description.
```

![llms.txt on the front end](../_media/sitemaps-and-indexing--llms-txt--02-front-end.png)

- The heading is your site title (**Settings > General**).
- The quoted line is your **Custom about text**, or your site's tagline if that is empty.
- Each post type gets a section ("Blog Posts", "Pages", "Products" for WooCommerce, or the post type's name).
- Each entry uses the post's SEO title and meta description, or the post title and excerpt when those are empty. Variables in them, such as `%sep%` and `%sitename%`, are filled in the same way as in the page title.
- The newest posts come first.

Statute SEO also adds a `Llms-Txt:` line to your [robots.txt](04-robots-txt-editor.md) so tools can find the file.

## Change the settings

1. Go to **Statute SEO > Settings** and click **LLM txt** in the sidebar.
2. Change the settings you need.
3. Click **Save changes**.

![The LLM txt settings section](../_media/sitemaps-and-indexing--llms-txt--01-settings.png)

| Setting | Default | What it does |
|---|---|---|
| **Enable llms.txt** | On | Serves `/llms.txt`. When off, both files return "not found". |
| **Post types** | Posts, Pages | Which post types are listed. |
| **Max posts per type** | 100 | How many of the newest posts of each type are listed. |
| **Enable llms-full.txt** | On | Serves `/llms-full.txt` with the post text. |
| **Max words per entry (full)** | 2000 | The most words of each post included in `llms-full.txt`. |
| **Custom about text** | Empty | The description shown under your site name. |
| **Excluded post IDs** | Empty | Comma-separated post IDs to leave out of both files. |

## What is left out

- Drafts, private and other unpublished posts.
- Posts marked **noindex** in the SEO drawer.
- Posts in **Excluded post IDs**.

## How it stays up to date

Statute SEO keeps each file for up to 12 hours. It rebuilds them when you publish, update or delete a post of a listed type, or change a post's noindex setting. Changes to the settings above show after that, or as soon as you next update a post.

## Tips

- Write good meta descriptions: they become the summary AI tools read.
- Use **Custom about text** to say in one or two sentences who the site is for and what it offers.
- Turn off **Enable llms-full.txt** if you don't want the full text of your posts in one file.

## Related

- [Edit robots.txt](04-robots-txt-editor.md)
- [Set up XML sitemaps](01-xml-sitemaps.md)
- [Leave content out of your sitemap](02-exclude-from-sitemap.md)
