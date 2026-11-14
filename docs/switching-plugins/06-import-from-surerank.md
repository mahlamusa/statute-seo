---
title: Import from SureRank
slug: import-from-surerank
category: switching-plugins
category_title: Switching plugins
tags: [migration, redirects]
order: 6
excerpt: What the SureRank importer brings across to Statute SEO, including schema, robots.txt and redirects, and how to run it.
plan: free
screenshots: []
updated: 2026-11-14
---

The SureRank importer copies your per-post, per-term and author SEO data, your SureRank settings, your custom robots.txt and your redirects into Statute SEO.

## Run it

1. Back up your site. Keep SureRank **active** until the import finishes.
2. Go to **Statute SEO > Status & Tools > Migrations**.
3. Find **SureRank** under **Detected SEO Plugins** and click **Migrate**.
4. Tick **Migrate post and term data**, **Migrate plugin settings**, or both, and click **Start Migration**.
5. Wait for the row to reach 100%, then check **Migration History**. The summary counts posts, terms, settings and redirects.

See [Switch to Statute SEO from another SEO plugin](01-switching-overview.md) for the full walkthrough.

## What comes across

### Posts and pages (all post types)

- SEO title and meta description;
- canonical URL;
- focus keywords (up to 5);
- Facebook and X titles, descriptions and images;
- `noindex`, `nofollow` and `noarchive` settings;
- schema set on the post.

### Categories, tags and custom taxonomies

The same SEO title, description, canonical, social and robots data for each term.

### Authors

Schema set on author profiles.

### Settings

SureRank's title and meta settings, general settings, sitemap, image SEO and schema defaults, and homepage robots settings are copied into the matching Statute SEO settings. Every Statute SEO setting that is still at its default value is filled, even after the setup wizard; a setting you changed yourself, including one you switched off or emptied, is kept. Your Statute SEO module choices are not changed.

### robots.txt

If you edited robots.txt in SureRank, the content is copied into the Statute SEO robots.txt editor, but only when you have not saved any custom robots.txt content in Statute SEO yet. See [Edit robots.txt](../sitemaps-and-indexing/04-robots-txt-editor.md).

### Redirects

Your SureRank redirects (SureRank Pro) are added to **Statute SEO > Redirections**, with the same redirect type. Sources that already have a redirect in Statute SEO are left as they are. The **Redirections** module is on by default; if you switched it off, switch it back on in **Statute SEO > Modules** to see and use them.

## Variables

SureRank variables in your title and description templates are converted to their Statute SEO equivalents.

## Existing values are kept

If a post already has a Statute SEO title, description or other field, the importer leaves it alone and only fills the empty ones. An on/off option you switched off yourself is not switched back on. Statute SEO also keeps a copy of your original SureRank settings in the database, so nothing is lost.

## Related

- [Switch to Statute SEO from another SEO plugin](01-switching-overview.md)
- [After you switch: checklist](07-after-switching.md)
- [Create a redirect](../redirects/01-create-a-redirect.md)
- [Edit robots.txt](../sitemaps-and-indexing/04-robots-txt-editor.md)
