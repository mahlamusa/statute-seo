---
title: Import from All in One SEO
slug: import-from-aioseo
category: switching-plugins
category_title: Switching plugins
tags: [migration, titles]
order: 4
excerpt: What the All in One SEO (AIOSEO) importer brings across to Statute SEO, what it leaves behind, and how to run it.
plan: free
screenshots: []
updated: 2026-11-14
---

The All in One SEO importer copies your per-post and per-term SEO data and your main AIOSEO settings into Statute SEO. It reads both where AIOSEO keeps its data today (its own `aioseo_posts` database table) and the older post meta, so sites upgraded from old AIOSEO versions are covered. It fills only empty Statute SEO fields.

## Run it

1. Back up your site. Keep All in One SEO **active** until the import finishes.
2. Go to **Statute SEO > Status & Tools > Migrations**.
3. Find **All in One SEO** under **Detected SEO Plugins** and click **Migrate**.
4. Tick **Migrate post and term data**, **Migrate plugin settings**, or both, and click **Start Migration**.
5. Wait for the row to reach 100%, then check **Migration History**.

See [Switch to Statute SEO from another SEO plugin](01-switching-overview.md) for the full walkthrough.

## What comes across

### Posts and pages (all post types)

| All in One SEO | Statute SEO |
|---|---|
| Post title and meta description | SEO title and meta description |
| Focus keyphrase and additional keyphrases (up to 5 in total) | Focus keywords (the first is the primary keyword) |
| Canonical URL | Canonical URL |
| Facebook title, description and custom image | Open Graph title, description and image |
| X (Twitter) title, description and custom image | Twitter title, description and image |
| "No index" and "No follow" | `noindex` and `nofollow` |
| Cornerstone content | Pillar content |

### Categories, tags and custom taxonomies

SEO title, meta description, canonical URL, and Facebook and X titles and descriptions.

### Settings

| All in One SEO | Statute SEO setting |
|---|---|
| Separator | **Titles & Meta > Title separator** |
| Home page title and meta description | **Homepage title** and **Homepage description** |
| Post and page title and description templates | **Post/Page title template** and **Post/Page description template** |
| X (Twitter) card type | **Twitter card type** |
| Default social image, home page social title and description | **Social > Default OG image**, **Homepage OG title**, **Homepage OG description** |
| Facebook page URL and X username | **Social > Facebook page URL** and **Twitter (X) username** |
| Webmaster verification codes (Google, Bing, Yandex, Baidu, Pinterest) | **General > … verification** |
| Sitemap links per sitemap | **Sitemap > Items per page** |

The imported templates are used on your site's front end for every post and page without an SEO title or description of its own, and every imported verification code is printed on your homepage.

AIOSEO smart tags such as `#post_title` and `#separator_sa` are converted to Statute SEO variables.

## What does not come across

- **Redirects and the 404 log** (AIOSEO Pro). Recreate the redirects you still need in **Statute SEO > Redirections** before you deactivate AIOSEO.
- **Social images for terms.**
- **Local SEO, schema and WooCommerce settings.** Set them up again in Statute SEO.
- **Author (user) SEO data.**

## Existing values are kept

If a post already has a Statute SEO title, description or other field, the importer leaves it alone and only fills the empty ones. An on/off option you switched off yourself, such as noindex, is not switched back on. Settings work the other way round: every Statute SEO setting that is still at its default value is filled from the old plugin, even after the setup wizard, and a setting you changed yourself, including one you switched off or emptied, is kept.

## Related

- [Switch to Statute SEO from another SEO plugin](01-switching-overview.md)
- [After you switch: checklist](07-after-switching.md)
- [Create a redirect](../redirects/01-create-a-redirect.md)
- [Template variables](../titles-meta-and-schema/02-template-variables.md)
