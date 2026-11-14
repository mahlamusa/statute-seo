---
title: Canonical URL, noindex and other advanced options
slug: advanced-tab
category: editor
category_title: The SEO editor
tags: [editor, robots, redirects]
order: 8
excerpt: Use the Advanced tab to set a canonical URL, hide a page from search engines with noindex or nofollow, and send old URLs to the page.
plan: free
screenshots: [editor--advanced-tab--01-indexing-and-content.png, editor--advanced-tab--02-redirects-card.png, editor--advanced-tab--03-primary-category.png]
updated: 2026-11-14
---

The **Advanced** tab of the SEO drawer controls how search engines treat one page. Most pages need nothing here. Use it when you want to hide a page, point search engines to another copy of the content, or redirect an old address.

## Open the Advanced tab

1. Open the SEO drawer for the post, page, category, tag or author (see [Open the SEO drawer](01-open-the-seo-drawer.md)).
2. Click **Advanced**.

![Canonical URL, robots directives and the Pillar content switch on the Advanced tab](../_media/editor--advanced-tab--01-indexing-and-content.png)

## Canonical URL

The canonical URL tells search engines which address is the main copy of a page. Statute SEO already adds a canonical that points to the page itself, so leave this empty unless the same content lives at another address (for example, you republished an article that first appeared elsewhere).

1. In **Canonical URL**, paste the full address of the main copy, starting with `https://`. An invalid address shows "Please enter a valid URL."
2. Click **Save changes**.

The page head then points to that address. The `og:url` share tag follows it too:

```html
<link rel="canonical" href="https://example.com/support/" />
```

If the canonical points to another page, the **Self-referencing canonical** check shows a warning. That is expected when you mean it. See [Canonical URLs](../titles-meta-and-schema/06-canonical-urls.md).

## Robots directives: noindex and nofollow

| Option | What it does |
|---|---|
| **noindex** ("Hide from search engines") | Asks search engines not to show this page in results. |
| **nofollow** ("Don't pass link equity") | Asks search engines not to follow the links on this page. |

Tick the box you need and click **Save changes**. With **noindex** ticked, the page's robots tag on our test site became:

```html
<meta name='robots' content='max-image-preview:large, noindex' />
```

A noindex page fails the **Not noindex** check (weight 9), so its score drops. That is expected for pages you hide on purpose, such as thank-you pages.

Site-wide rules, such as noindex for search results, are in **Statute SEO > Settings > Titles & Meta**. See [Robots meta and noindex rules](../titles-meta-and-schema/04-robots-meta-and-noindex.md).

## Content signals

The **Content signals** card has one switch, **Pillar content**. Turn it on for your hub pages: the main guides that other posts should link to. Statute SEO then offers the page first as a link target, however old it is, in [internal link suggestions](../ai-tools/13-internal-link-suggestions.md) and when [AI optimisation](../ai-tools/02-optimize-a-post.md) adds internal links. Click **Save changes** to keep it.

For a post saved with two or more categories, the card also has a **Primary category** list. The category you pick is used in the breadcrumb trail and in permalinks that include the category. **Default** keeps WordPress's usual choice. The list shows the categories saved with the post, so save the post after changing its categories.

![The Primary category list in the Content signals card](../_media/editor--advanced-tab--03-primary-category.png)

## Redirects: send old URLs to this page

For posts and pages, the **Redirects** card ("Send old URLs to this page") lists the redirects that already point here and lets you add one. It only appears when the **Redirections** module is on (**Statute SEO > Modules**) and you are an administrator.

1. In **Old URL**, type a path on your site, such as `/old-path/`.
2. Choose the **Redirect type**: **301 — Permanent** (the page has moved for good) or **302 — Temporary**.
3. Click **Add redirect**.

![The Redirects card on the Advanced tab](../_media/editor--advanced-tab--02-redirects-card.png)

Redirects are saved straight away, without the **Save changes** button. To remove one, click **Delete** next to it. You cannot redirect the page's own address to itself ("The old URL is the URL of this page."). Manage all redirects, and other redirect types, on **Statute SEO > Redirections**.

## Related

- [Canonical URLs](../titles-meta-and-schema/06-canonical-urls.md)
- [Robots meta and noindex rules](../titles-meta-and-schema/04-robots-meta-and-noindex.md)
- [Create a redirect](../redirects/01-create-a-redirect.md)
