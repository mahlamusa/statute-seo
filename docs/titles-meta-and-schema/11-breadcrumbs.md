---
title: Add breadcrumbs to your theme
slug: breadcrumbs
category: titles-meta-and-schema
category_title: Titles, meta and schema
tags: [breadcrumbs, schema]
order: 11
excerpt: Show a breadcrumb trail (Home > Category > Post) on your pages with a shortcode, a block or a PHP template tag, and get BreadcrumbList structured data.
plan: free
screenshots: [titles-meta-and-schema--breadcrumbs--01-breadcrumb-settings.png, titles-meta-and-schema--breadcrumbs--02-front-end-1280.png, titles-meta-and-schema--breadcrumbs--03-front-end-390.png]
updated: 2026-11-14
---

Breadcrumbs show visitors where a page sits in your site, for example **Home – Garden guides – Plan a small vegetable garden**. Statute SEO builds the trail for every page. You choose where it appears.

## Set up breadcrumbs

1. Go to **Statute SEO > Settings > General**.
2. Check the breadcrumb settings:

| Setting | Default | What it does |
|---|---|---|
| **Breadcrumbs** | on | Turns the visible breadcrumb trail on or off. |
| **Breadcrumbs separator** | `-` | The character between items, for example `/` or `»`. |
| **Breadcrumbs home** | empty (your site address) | Where the first item links to. |
| **Breadcrumbs home label** | empty ("Home") | The text of the first item. |

3. Click **Save changes**.

![Breadcrumb settings in Settings > General](../_media/titles-meta-and-schema--breadcrumbs--01-breadcrumb-settings.png)

## Show the trail on your site

Statute SEO does not place breadcrumbs on your pages by itself, because every theme is laid out differently. Add them in one of these ways.

### Block themes and the block editor

Add a **Shortcode** block containing:

```
[statute_seo_breadcrumbs]
```

To show breadcrumbs on every post, add the Shortcode block to the **Single Posts** template in **Appearance > Editor > Templates**, above the post title. To try it on one post, add the block to that post.

### Classic themes

Add the template tag to your theme's (or child theme's) `single.php`, `page.php` or `header.php` where the trail should appear:

```php
<?php
if ( function_exists( 'statute_seo_breadcrumbs' ) ) {
    statute_seo_breadcrumbs();
}
?>
```

## What the trail contains

| Page | Trail |
|---|---|
| Post | Home > parent categories > primary category > post |
| Page | Home > parent pages > page |
| Other post types | Home > post type archive (if it has one) > primary category-like term > parent items (for hierarchical types) > item |
| Category, tag or term archive | Home > parent terms > term |
| Author archive | Home > author name |
| Search results | Home > Search: your query |
| 404 page | Home > Not Found |
| Homepage | No trail (only one item) |

The primary category is the one chosen in **Primary category** on the SEO drawer's **Advanced** tab. The field shows when a post has more than one category; with **Default**, the post's first category is used. The same choice decides the category in permalinks that include `%category%`.

## What you see on the front end

On our test site, the shortcode at the top of the demo post renders like this on desktop and on a phone:

![Breadcrumbs above the post content at 1280 pixels wide](../_media/titles-meta-and-schema--breadcrumbs--02-front-end-1280.png)

![Breadcrumbs on a 390 pixel wide phone screen](../_media/titles-meta-and-schema--breadcrumbs--03-front-end-390.png)

The HTML is a `nav` element with classes you can style in your theme (address replaced by `example.com`):

```html
<nav class="statute-seo-breadcrumbs" aria-label="Breadcrumbs">
  <a href="https://example.com/">Home</a>
  <span class="statute-seo-breadcrumbs-separator">–</span>
  <a href="https://example.com/category/uncategorized/">Uncategorized</a>
  <span class="statute-seo-breadcrumbs-separator">–</span>
  <span class="statute-seo-breadcrumbs-current">Docs demo: Plan a small vegetable garden</span>
</nav>
```

In this example the separator setting is `-`. WordPress turns a spaced hyphen into an en dash (–) inside post content, so the shortcode in a post shows `–`. The PHP template tag prints the separator exactly as you set it.

While **Breadcrumbs** is on, the same trail is added to the page's structured data as a **BreadcrumbList**, whether or not you place it on the page. Turning **Breadcrumbs** off removes the BreadcrumbList too. See [Structured data Statute SEO adds](08-structured-data-overview.md).

## Tips

- Style the trail with CSS, for example `.statute-seo-breadcrumbs { font-size: 0.9em; margin-bottom: 1em; }`.
- Long category names make long trails. Short, clear category names read better.
- Developers can change the trail with a filter and set a shorter label for single items. See [Breadcrumbs template tag and filter](../developers/04-breadcrumbs-for-developers.md).

## Related

- [Structured data Statute SEO adds](08-structured-data-overview.md)
- [General settings: links, RSS and category base](../settings-and-tools/01-general-settings.md)
