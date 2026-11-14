---
title: Import from SEOPress
slug: import-from-seopress
category: switching-plugins
category_title: Switching plugins
tags: [migration, titles]
order: 5
excerpt: What the SEOPress importer brings across to Statute SEO, what it leaves behind, and how to run it.
plan: free
screenshots: []
updated: 2026-11-14
---

The SEOPress importer copies your per-post and per-term SEO data and your main SEOPress settings into Statute SEO. It fills only empty Statute SEO fields, so anything you have already set in Statute SEO is kept.

## Run it

1. Back up your site. Keep SEOPress **active** until the import finishes.
2. Go to **Statute SEO > Status & Tools > Migrations**.
3. Find **SEOPress** under **Detected SEO Plugins** and click **Migrate**.
4. Tick **Migrate post and term data**, **Migrate plugin settings**, or both, and click **Start Migration**.
5. Wait for the row to reach 100%, then check **Migration History**.

See [Switch to Statute SEO from another SEO plugin](01-switching-overview.md) for the full walkthrough.

## What comes across

### Posts and pages (all post types)

| SEOPress | Statute SEO |
|---|---|
| Title and meta description | SEO title and meta description |
| Target keywords (up to 5; the first becomes the primary keyword) | Focus keywords |
| Canonical URL | Canonical URL |
| Facebook title, description and image | Open Graph title, description and image |
| X (Twitter) title, description and image | Twitter title, description and image |
| "Do not display this page in search engine results" | `noindex` |
| "Do not follow links for this page" | `nofollow` |
| Primary category | **Primary category** (SEO drawer, **Advanced** tab), used in breadcrumbs and in permalinks that include the category |

### Categories, tags and custom taxonomies

SEO title, meta description, canonical URL and `noindex`.

### Settings

| SEOPress | Statute SEO setting |
|---|---|
| Separator | **Titles & Meta > Title separator** |
| Home site title and meta description | **Homepage title** and **Homepage description** |
| Post and page title and description templates | **Post/Page title template** and **Post/Page description template** |
| X (Twitter) card type | **Twitter card type** |
| Default social image, home page social title and description | **Social > Default OG image**, **Homepage OG title**, **Homepage OG description** |
| Facebook page URL and X username | **Social > Facebook page URL** and **Twitter (X) username** |
| Webmaster verification codes (Google, Bing, Yandex, Pinterest) | **General > … verification** |

The imported templates are used on your site's front end for every post and page without an SEO title or description of its own, and every imported verification code is printed on your homepage.

SEOPress variables such as `%%post_title%%`, `%%sitetitle%%` and `%%sep%%` are converted to Statute SEO's `%title%`, `%sitename%` and `%sep%`.

## What does not come across

- **Redirects and the 404 log** (SEOPress PRO). Recreate the redirects you still need in **Statute SEO > Redirections** before you deactivate SEOPress.
- **Social data for terms.**
- **Local business, schema, breadcrumbs and WooCommerce settings.** Set them up again in Statute SEO.
- **The XML sitemap on/off setting.** Statute SEO's sitemap is controlled by the Sitemap module. See [Set up XML sitemaps](../sitemaps-and-indexing/01-xml-sitemaps.md).
- **Author (user) SEO data.**

## Existing values are kept

If a post already has a Statute SEO title, description or other field, the importer leaves it alone and only fills the empty ones. An on/off option you switched off yourself, such as noindex, is not switched back on. Settings work the other way round: every Statute SEO setting that is still at its default value is filled from the old plugin, even after the setup wizard, and a setting you changed yourself, including one you switched off or emptied, is kept.

## Related

- [Switch to Statute SEO from another SEO plugin](01-switching-overview.md)
- [After you switch: checklist](07-after-switching.md)
- [Create a redirect](../redirects/01-create-a-redirect.md)
- [Template variables](../titles-meta-and-schema/02-template-variables.md)
