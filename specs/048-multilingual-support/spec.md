# 048 — Multilingual Support

> **Priority:** P2
> **Effort:** Medium | **Est.:** 2–3 days
> **Status:** Not started

---

## 1. Problem

Statute SEO currently outputs standard metadata and sitemaps, but does not deeply integrate with popular multilingual plugins like WPML, Polylang, and TranslatePress. Without explicit integration:
- Frontend pages lack `hreflang` alternate links, which are critical for international SEO.
- XML Sitemaps lack `<xhtml:link rel="alternate">` nodes for translated posts.
- Meta tags might fall back to the default language or duplicate content issues can arise.

Competitors (Yoast, Rank Math, AIOSEO) all include deep integration with these translation plugins out of the box in their free tier.

## 2. Goals

- **Hreflang Tags:** Output `<link rel="alternate" hreflang="xx-XX" href="..." />` tags in the `<head>` for all available translations of the current post/page/term.
- **Sitemap Integration:** Include translated variants in the XML sitemap using `xhtml:link` structure, or ensure translated posts are correctly grouped if separate.
- **Provider Support:** Provide native bridge classes for the big three: WPML, Polylang, and TranslatePress.
- **Seamless:** The integration should be automatic with no extra configuration needed if the supported translation plugins are active.

## 3. Supported Translation Plugins

### 3.1 Polylang
- API: `pll_get_post_translations( $post_id )` returns array of language slug => post_id.
- API: `pll_the_languages( ['raw' => 1] )` gets current language context.

### 3.2 WPML
- API: `apply_filters( 'wpml_get_element_translations', NULL, $trid, 'post_' . $post_type )` gets translations.
- Core logic: Look up `icl_translations` table to find language codes and translated post IDs.

### 3.3 TranslatePress
- Works differently: it translates strings dynamically on the frontend rather than creating separate posts. 
- API: `trp_custom_language_switcher` or accessing the `$TRP_LANGUAGE` global to determine current language context. 
- It usually handles its own `hreflang` output, but we must ensure our canonical URLs and meta tags play nicely with its language parameter or permalink structure.

## 4. Functional Requirements

- **FR-1:** If Polylang or WPML is active, append `hreflang` tags to the frontend SEO meta output automatically.
- **FR-2:** The `hreflang` output must include the "x-default" link pointing to the default language page.
- **FR-3:** XML Sitemaps must be updated: when rendering a post URL, if translations exist (via WPML/Polylang), append `<xhtml:link rel="alternate" hreflang="xx-xx" href="..." />` nodes to the `<url>` entry.
- **FR-4:** Do not output `hreflang` tags if the post is set to `noindex` or if it's not the canonical URL.
- **FR-5:** Expose a filter `statute_seo_hreflang_links` so third-party developers can modify the array of translations before they are rendered to HTML/XML.

## 5. Security

- No user input involved.
- Read-only queries to translation plugin APIs.
