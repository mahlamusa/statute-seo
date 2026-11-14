---
title: Web Stories SEO
slug: web-stories-seo
category: integrations
category_title: Integrations
tags: [modules, titles, schema, social]
order: 6
excerpt: Set title and description templates for Web Stories, use each story's poster as its sharing image, and let Statute SEO print one clean set of meta tags and structured data for every story.
plan: free
screenshots: [integrations--web-stories-seo--01-module-card.png]
updated: 2026-11-14
---

If you publish Web Stories with Google's Web Stories plugin, the Web Stories module lets Statute SEO handle their search and sharing tags. Stories get title and description templates, the story poster becomes the sharing image, and the Web Stories plugin's own meta tags are switched off so nothing is printed twice. It is part of the free plugin.

## 1. Check the Web Stories module is on

Statute SEO switches the Web Stories module on by itself when the Web Stories plugin is active. If you switched it off earlier, switch it back on:

1. Go to **Statute SEO > Modules**.
2. Scroll to **Integrations** and switch on **Web Stories**.

If the card shows **Missing: Web Stories**, the Web Stories plugin is not installed and active.

![The Web Stories module card when the Web Stories plugin is not installed](../_media/integrations--web-stories-seo--01-module-card.png)

## 2. Set the story templates

Go to **Statute SEO > Settings** and choose **Web Stories SEO** under **Integrations** in the sidebar. The section appears only while the module is on.

| Setting | Default | What it does |
|---|---|---|
| **Story title format** | `%title% - %sitename%` | The browser title of each story. |
| **Story description format** | `%excerpt%` | The meta description of each story, used when the story has no description of its own. |
| **Enable Article schema for stories** | on | Adds `Article` structured data describing the story, the markup Google recommends for Web Stories. |

Variables you can use: `%title%` (story title), `%excerpt%` (story excerpt), `%sitename%`, `%sep%` and `%poster_url%` (the poster image address).

Click **Save changes**.

## 3. List your stories in the sitemap

Google asks you to link to your stories from your site or list them in your sitemap.

1. Go to **Statute SEO > Settings > Optimization**.
2. Tick **Stories** in **Post types**, and save.

With the Sitemap module on, each published story is then listed in your XML sitemap.

## What you see on the front end

Open a story and view its source:

- The `<title>` follows your story title format, and the meta description follows your description format.
- The story's poster image is used as the Open Graph and Twitter image, with a large-image Twitter card. `og:type` is `article`.
- The Web Stories plugin's own description, structured data, Open Graph and Twitter tags are switched off, so each tag appears once.

- Each story has a single canonical link. It points at the story itself, unless you set a canonical URL for the story in its SEO drawer (**Advanced** tab), in which case your URL is used.
- With **Enable Article schema for stories** on, the structured data has an `Article` item for the story with its headline, description, publish and update dates, author and image (the featured image, or the story's poster when it has none). This setting alone decides it: the Rich Snippet module does not need to be on.

## Tips

- Give every story a poster image. It is the image shown when the story is shared and in its structured data.
- Write a short excerpt for each story, or the description template has nothing to use.

## Related

- [Manage modules](../modules/01-manage-modules.md)
- [Choose which post types to optimise](../settings-and-tools/02-choose-post-types.md)
- [Set up XML sitemaps](../sitemaps-and-indexing/01-xml-sitemaps.md)
- [Set social sharing defaults](../titles-meta-and-schema/07-social-defaults.md)
