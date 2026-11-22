---
title: Multilingual sites and hreflang
slug: multilingual-hreflang
category: integrations
category_title: Integrations
tags: [multilingual, sitemap]
order: 3
excerpt: Statute SEO works with WPML, Polylang and other translation plugins, adding hreflang links to your pages and sitemaps so search engines show each visitor the right language.
plan: free
screenshots: []
updated: 2026-11-22
---

When your site is in more than one language, search engines need to know which pages are translations of each other. That is what `hreflang` links do. Statute SEO detects your translation plugin and adds these links for you. There is nothing to switch on and no setting to change.

## Supported translation plugins

Statute SEO recognises these plugins. If more than one is active, the first one in this list is used.

| Plugin | Who outputs the hreflang links |
|---|---|
| WPML | Statute SEO (WPML's own links are removed on pages Statute SEO handles, so there is never a second set) |
| Polylang | Statute SEO (Polylang's own links are removed on pages Statute SEO handles, so there is never a second set) |
| MultilingualPress | MultilingualPress |
| qTranslate-XT | Statute SEO and qTranslate-XT, so posts and term archives carry two sets (see below) |
| Bogo | Statute SEO on translated posts (Bogo's own links are removed there, so there is never a second set); Bogo everywhere else |
| TranslatePress | TranslatePress |
| Weglot | Weglot |
| GTranslate | GTranslate |
| Linguise | Linguise |

TranslatePress, Weglot, GTranslate and Linguise translate pages on the fly and print their own hreflang links, so Statute SEO leaves them in charge and adds nothing.

With WPML and Polylang, Statute SEO removes the plugin's own hreflang links only on the pages it handles: single posts, pages and other single items, category, tag or other term archives, and the archive of a translated post type, such as the knowledge base at `/docs/`. Those pages carry at most one set, the one Statute SEO prints. A page that is itself `noindex` carries none, and a page whose translations are all unpublished or `noindex` carries one link to itself plus `x-default`. On other pages, such as date archives or a homepage that shows your latest posts, Statute SEO prints none and the translation plugin's own links stay.

With Bogo, Statute SEO removes Bogo's own hreflang links only on a post, page or other single item that has translations. Those pages carry at most one set, the one Statute SEO prints. A page that is itself `noindex` carries none, and a page whose translations are all unpublished or `noindex` carries one link to itself plus `x-default`. Bogo's own list on those pages includes draft, pending, private and scheduled translations; Statute SEO's leaves them out. Statute SEO does not map Bogo's category, tag or post type archives, so on those pages, and on any other page, Bogo's own links stay.

With qTranslate-XT, both plugins print hreflang links on posts and term archives, so those pages carry two sets. qTranslate-XT prints its links on every page except 404 pages and has no setting or filter to turn them off. They come from the same function that prints qTranslate-XT's header styles, so Statute SEO cannot remove one without the other and leaves both alone. If you want only Statute SEO's set, a developer can remove qTranslate-XT's head output with `remove_action( 'wp_head', 'qtranxf_wp_head' );` run on the `init` hook. That also removes qTranslate-XT's header styles. With qTranslate-XT's Slugs module on, the links come from that module instead: remove `array( $GLOBALS['qtranslate_slugs'], 'head_hreflang' )` from `wp_head`.

With MultilingualPress 2, the hreflang links come from MultilingualPress itself. It prints them in the page head and also sends them as HTTP `Link` headers, which page source does not show, and it lists only published translations. Statute SEO adds no hreflang links or sitemap alternates of its own and removes nothing MultilingualPress prints. Later MultilingualPress versions have not been checked; view the page source to see which set appears.

With qTranslate-XT or Bogo, Statute SEO prints no hreflang links on post type archives.

## What Statute SEO adds

With WPML, Polylang, qTranslate-XT or Bogo active:

**In the page head** of each post, page, category or tag archive and post type archive that has translations. With Bogo, only posts, pages and other single items get these links, and with qTranslate-XT, post type archives get none:

```html
<link rel="alternate" hreflang="en-GB" href="https://example.com/about/" />
<link rel="alternate" hreflang="fr-FR" href="https://example.com/fr/a-propos/" />
<link rel="alternate" hreflang="x-default" href="https://example.com/about/" />
```

- One link per language, including the page itself.
- An `x-default` link that points at the version in your default language.
- On page 2 and later of an archive, each link points at the same page in that language, matching the page's canonical. A language whose archive has fewer pages is left out, so no link points at a page that does not exist, and when no other language has that page the archive prints no hreflang links. The knowledge base archive is the exception: its later pages show the same categories as page 1 and their canonical is page 1, so its links point at page 1.
- On a post type archive with Polylang, the links are the ones Polylang's own language switcher uses, so an add-on that translates the archive slug changes them too. Only languages with published posts of that type are listed. WPML lists every active language on page 1, and Statute SEO prints no links on page 2 and later because it cannot count each language's posts there; WPML's own links stay on those pages.

**In the XML sitemap**, each post and term entry lists its translations as `xhtml:link` alternates, so search engines can find every language version from the sitemap too. The Sitemap module must be on.

## What is left out

Statute SEO only advertises translations that search engines can actually index:

- Draft, pending, scheduled and private translations are left out.
- Translations marked `noindex` are left out.
- A page that is itself `noindex` gets no hreflang links. That includes page 2 and later of an archive when **Noindex paginated pages** is on.
- The homepage when it shows your latest posts, date archives, search results and 404 pages get no hreflang links from Statute SEO.

## Set up a multilingual site

1. Install and set up your translation plugin, and translate some content.
2. Make sure each translation is published and not set to `noindex` in its SEO drawer (**Advanced** tab).
3. Open a translated post on the front end and view its source. Look for the `rel="alternate" hreflang` lines near the other Statute SEO tags.
4. If the Sitemap module is on, open `/sitemap_index.xml`, open a post sitemap and check that entries list their translations.

## Tips

- Give every language its own SEO title and description in the SEO drawer. Statute SEO stores them per post, so each translation keeps its own.
- The SEO score's **hreflang** check passes when the page's hreflang links are valid or when it has none.

## Troubleshooting

- **No hreflang links on a page.** Check that the page has a published translation that is not `noindex`, and that the page itself is not `noindex`.
- **Two sets of hreflang links.** With TranslatePress, Weglot, GTranslate, Linguise or MultilingualPress, the links come from that plugin, not from Statute SEO. With qTranslate-XT, the second set comes from qTranslate-XT itself; see [Supported translation plugins](#supported-translation-plugins) for how a developer can remove it. Otherwise, check whether a second SEO or translation add-on is also printing them.

## Related

- [Set up XML sitemaps](../sitemaps-and-indexing/01-xml-sitemaps.md)
- [Robots meta and noindex](../titles-meta-and-schema/04-robots-meta-and-noindex.md)
- [Use the Advanced tab](../editor/08-advanced-tab.md)
- [Multilingual, Cloud, jobs, email and admin hooks](../developers/07-integration-hooks.md)
