---
title: Import from Yoast SEO
slug: import-from-yoast
category: switching-plugins
category_title: Switching plugins
tags: [migration, titles]
order: 2
excerpt: What the Yoast SEO importer brings across to Statute SEO, what it leaves behind, and how to run it.
plan: free
screenshots: []
updated: 2026-11-14
---

The Yoast SEO importer copies your per-post and per-term SEO data and your main Yoast settings into Statute SEO. It fills only empty Statute SEO fields, so anything you have already set in Statute SEO is kept.

## Run it

1. Back up your site. Keep Yoast SEO **active** until the import finishes.
2. Go to **Statute SEO > Status & Tools > Migrations**.
3. Find **Yoast SEO** under **Detected SEO Plugins** and click **Migrate**.
4. Tick **Migrate post and term data**, **Migrate plugin settings**, or both, and click **Start Migration**.
5. Wait for the row to reach 100%, then check **Migration History**.

See [Switch to Statute SEO from another SEO plugin](01-switching-overview.md) for the full walkthrough.

## What comes across

### Posts and pages (all post types)

| Yoast SEO | Statute SEO |
|---|---|
| SEO title | SEO title |
| Meta description | Meta description |
| Focus keyphrase | Focus keyword |
| Canonical URL | Canonical URL |
| Facebook title, description and image | Open Graph title, description and image |
| X (Twitter) title, description and image | Twitter title, description and image |
| Breadcrumbs title | Breadcrumb title |
| "Allow search engines to show this content" set to No | `noindex` |
| "Should search engines follow links" set to No | `nofollow` |
| Advanced robots settings | Advanced robots settings |
| Cornerstone content | Pillar content |
| Primary category | **Primary category** (SEO drawer, **Advanced** tab), used in breadcrumbs and in permalinks that include the category |

### Categories, tags and custom taxonomies

SEO title, meta description, focus keyphrase, canonical URL, Facebook and X titles, descriptions and images, breadcrumbs title, and `noindex`.

### Settings

| Yoast SEO | Statute SEO setting |
|---|---|
| Title separator | **Titles & Meta > Title separator** |
| Homepage SEO title and meta description | **Homepage title** and **Homepage description** |
| Post and page SEO title and meta description templates | **Post/Page title template** and **Post/Page description template** |
| Author archive title | **Author archive title** |
| Author archives switched off | **Disable author archives** |
| Date archives switched off | **Disable date archives** |
| X (Twitter) card type | **Twitter card type** |
| Default social image, homepage social title and description | **Social > Default OG image**, **Homepage OG title**, **Homepage OG description** |
| Facebook page URL and X username | **Social > Facebook page URL** and **Twitter (X) username** |
| Webmaster verification codes | **General > Google / Bing / Yandex / Baidu / Pinterest verification** |

All imported verification codes are printed on your homepage. With **Disable author archives** or **Disable date archives** on, those archive pages redirect to your homepage, as they did in Yoast SEO.

Yoast's setting that only sets author archives to `noindex` is not imported, because Statute SEO has no matching setting. To keep author archives out of search without switching them off, set `noindex` for each author in the SEO drawer; see [Robots meta and noindex rules](../titles-meta-and-schema/04-robots-meta-and-noindex.md).

Yoast variables such as `%%title%%`, `%%sep%%` and `%%sitename%%` are converted to Statute SEO's `%title%`, `%sep%` and `%sitename%`.

## What does not come across

- **Redirects.** Yoast's redirect manager is part of Yoast SEO Premium, and the importer does not read it. Recreate the redirects you still need in **Statute SEO > Redirections** before you deactivate Yoast SEO.
- **Additional keyphrases** (Yoast Premium). Only the main focus keyphrase is imported.
- **Schema settings per post** (page type and article type). Statute SEO uses its own defaults; set a schema type per post if you need one.
- **Author (user) SEO data.**

## Existing values are kept

If a post already has a Statute SEO title, description or other field, the importer leaves it alone and only fills the empty ones. An on/off option you switched off yourself, such as noindex, is not switched back on. Settings work the other way round: every Statute SEO setting that is still at its default value is filled from the old plugin, even after the setup wizard, and a setting you changed yourself, including one you switched off or emptied, is kept. Running the import twice is safe.

## Related

- [Switch to Statute SEO from another SEO plugin](01-switching-overview.md)
- [After you switch: checklist](07-after-switching.md)
- [Create a redirect](../redirects/01-create-a-redirect.md)
- [Import and export redirects](../redirects/05-import-export-redirects.md)
- [Template variables](../titles-meta-and-schema/02-template-variables.md)
