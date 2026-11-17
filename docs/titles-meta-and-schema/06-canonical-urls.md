---
title: Canonical URLs
slug: canonical-urls
category: titles-meta-and-schema
category_title: Titles, meta and schema
tags: [robots, settings]
order: 6
excerpt: How Statute SEO adds canonical tags automatically, when to override one for a single post or term, and how to check it in your page source.
plan: free
screenshots: []
updated: 2026-11-17
---

A canonical tag tells search engines which address is the main version of a page, so that copies (with tracking parameters, for example) do not compete with it. Statute SEO adds one for you. There is nothing to switch on.

## What Statute SEO adds automatically

Statute SEO replaces WordPress's own canonical tag with its own, so each page has exactly one:

| Page | Canonical points to |
|---|---|
| Homepage | Your site's root address, for example `https://example.com/` |
| Post or page | Its own permalink (including the page number for posts split over several pages) |
| Category, tag or other term archive | The term's archive address |
| Author archive | The author's archive address |

Page 2 and later of a category, tag or author archive point to themselves (for example `/category/garden/page/2/`), as Google recommends for paginated pages. A custom canonical you set on the term or author wins over this.

On AMP pages (with the AMP module), the canonical points to the normal version of the page, with the AMP parameters removed.

## What you see on the front end

View the source of any post (right-click > View Page Source) and look for `rel="canonical"`. On our test site's demo post (address replaced by `example.com`):

```html
<link rel="canonical" href="https://example.com/docs-demo-vegetable-garden/" />
```

## Override the canonical for one post or term

Use this only when the same content is published at another address that should rank instead, for example a syndicated copy of an article.

1. Open the post, page, category or tag's SEO drawer (see [Open the SEO drawer](../editor/01-open-the-seo-drawer.md)).
2. Click the **Advanced** tab.
3. In **Canonical URL**, paste the full address of the main copy.
4. Click **Save changes**.

The canonical tag, the `og:url` share tag and the `WebPage` and `Article` structured data all follow the new address. On our test site, pointing the demo post at the Support page gave:

```html
<link rel="canonical" href="https://example.com/support/" />
<meta property="og:url" content="https://example.com/support/" />
```

Clear the field to go back to the automatic canonical.

## How the SEO score reacts

The **Self-referencing canonical** check passes when the canonical points to the page itself. It shows a warning when it points to another page on your site ("intentional consolidation?") and fails when it points to another site or is missing.

## Tips

- Do not point many pages at your homepage. Search engines treat a wrong canonical as a hint and may ignore it, or drop the page.
- To move a page for good, use a 301 redirect instead of a canonical. See [Create a redirect](../redirects/01-create-a-redirect.md).

## Related

- [Canonical URL, noindex and other advanced options](../editor/08-advanced-tab.md)
- [AMP and ACF compatibility](../integrations/07-amp-and-acf.md)
