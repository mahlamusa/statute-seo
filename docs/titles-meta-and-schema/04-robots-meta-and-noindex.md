---
title: Robots meta and noindex rules
slug: robots-meta-and-noindex
category: titles-meta-and-schema
category_title: Titles, meta and schema
tags: [robots, settings]
order: 4
excerpt: Control which pages search engines index, with site-wide robots rules, automatic noindex for search results, empty archives and paginated pages, and per-page overrides.
plan: free
screenshots: [titles-meta-and-schema--robots-meta-and-noindex--01-indexing-and-robots.png]
updated: 2026-11-17
---

The robots meta tag tells search engines whether to show a page in results (`index` or `noindex`) and whether to follow its links (`follow` or `nofollow`). Statute SEO sets it for you with sensible defaults. You can add site-wide rules and override single pages.

This is different from **robots.txt**, which controls crawling. See [Edit robots.txt](../sitemaps-and-indexing/04-robots-txt-editor.md).

## Site-wide rules

1. Go to **Statute SEO > Settings > Titles & Meta**.
2. Scroll to the **Indexing & robots** card.
3. Change the settings you need and click **Save changes**.

![The Indexing & robots card](../_media/titles-meta-and-schema--robots-meta-and-noindex--01-indexing-and-robots.png)

| Setting | Default | What it does |
|---|---|---|
| **Default robots meta** | empty (pages are indexed and followed) | Directives added to every page, separated by commas, for example `noindex, nofollow` for a staging site. Leave it empty on a live site. |
| **Advanced robots meta** | empty | Extra directives for every page, one per line, such as `max-snippet:-1` or `max-image-preview:large`. |
| **Noindex empty taxonomies** | off | Adds `noindex` to category, tag and other term archives that have no posts. |
| **Noindex search** | **on** | Adds `noindex` to your site's search results pages. |
| **Noindex paginated pages** | off | Adds `noindex` to page 2 and beyond of your blog page and archives. Posts split into several pages are not affected. |

The card warns: "Misconfiguration here can hide the entire site from Google." Double-check **Default robots meta** before you save.

## Per-page overrides

Any post, page, category, tag or author can add `noindex` or `nofollow` in the SEO drawer's **Advanced** tab. See [Canonical URL, noindex and other advanced options](../editor/08-advanced-tab.md). The homepage has its own robots fields. See [Homepage title, description and robots](03-homepage-seo.md).

Overrides add to the site-wide rules. They do not remove a site-wide `noindex`. The one exception is the homepage: when **Homepage robots** is filled in, it replaces the site-wide robots setting there.

## What you see on the front end

With **Noindex search** on (the default), a search for "garden" on our test site printed:

```html
<meta name='robots' content='noindex, follow, max-image-preview:large' />
```

A normal post with no rules shows only WordPress's own `max-image-preview:large`:

```html
<meta name='robots' content='max-image-preview:large' />
```

## Tips

- Keep search results noindexed. They are thin pages that can fill Google with near-duplicates.
- Noindexed pages are left out of your XML sitemap. See [Leave content out of your sitemap](../sitemaps-and-indexing/02-exclude-from-sitemap.md).
- Only use **Noindex paginated pages** if you understand the trade-off: Google may then crawl the posts linked from page 2 onwards less often.

## Related

- [Canonical URLs](06-canonical-urls.md)
- [Edit robots.txt](../sitemaps-and-indexing/04-robots-txt-editor.md)
- [Filter titles, robots and head output](../developers/02-front-end-hooks.md)
