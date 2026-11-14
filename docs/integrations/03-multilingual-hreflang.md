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
updated: 2026-11-14
---

When your site is in more than one language, search engines need to know which pages are translations of each other. That is what `hreflang` links do. Statute SEO detects your translation plugin and adds these links for you. There is nothing to switch on and no setting to change.

## Supported translation plugins

Statute SEO recognises these plugins. If more than one is active, the first one in this list is used.

| Plugin | Who outputs the hreflang links |
|---|---|
| WPML | Statute SEO |
| Polylang | Statute SEO (Polylang's own links are removed on pages Statute SEO handles, so there is one set) |
| MultilingualPress | Statute SEO |
| qTranslate-XT | Statute SEO |
| Bogo | Statute SEO |
| TranslatePress | TranslatePress |
| Weglot | Weglot |
| GTranslate | GTranslate |
| Linguise | Linguise |

TranslatePress, Weglot, GTranslate and Linguise translate pages on the fly and print their own hreflang links, so Statute SEO leaves them in charge and adds nothing.

With WPML, as with Polylang, each page carries a single set of hreflang links, the one Statute SEO prints.

## What Statute SEO adds

With WPML, Polylang, MultilingualPress, qTranslate-XT or Bogo active:

**In the page head** of each post, page and category or tag archive that has translations:

```html
<link rel="alternate" hreflang="en-GB" href="https://example.com/about/" />
<link rel="alternate" hreflang="fr-FR" href="https://example.com/fr/a-propos/" />
<link rel="alternate" hreflang="x-default" href="https://example.com/about/" />
```

- One link per language, including the page itself.
- An `x-default` link that points at the version in your default language.

**In the XML sitemap**, each post and term entry lists its translations as `xhtml:link` alternates, so search engines can find every language version from the sitemap too. The Sitemap module must be on.

## What is left out

Statute SEO only advertises translations that search engines can actually index:

- Draft, pending, scheduled and private translations are left out.
- Translations marked `noindex` are left out.
- A page that is itself `noindex` gets no hreflang links.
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
- **Two sets of hreflang links.** With TranslatePress, Weglot, GTranslate or Linguise, the links come from that plugin, not from Statute SEO. If you see duplicates with another plugin, check whether a second SEO or translation add-on is also printing them.

## Related

- [Set up XML sitemaps](../sitemaps-and-indexing/01-xml-sitemaps.md)
- [Robots meta and noindex](../titles-meta-and-schema/04-robots-meta-and-noindex.md)
- [Use the Advanced tab](../editor/08-advanced-tab.md)
- [Multilingual, Cloud, jobs, email and admin hooks](../developers/07-integration-hooks.md)
