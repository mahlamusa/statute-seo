---
title: Import from Rank Math
slug: import-from-rank-math
category: switching-plugins
category_title: Switching plugins
tags: [migration, redirects]
order: 3
excerpt: What the Rank Math importer brings across to Statute SEO, including redirects and the 404 log, and how to run it.
plan: free
screenshots: []
updated: 2026-11-14
---

The Rank Math importer is the most complete of the importers. Besides per-post and per-term SEO data and your settings, it brings across author SEO data, role permissions, your redirects and your 404 log.

## Run it

1. Back up your site. Keep Rank Math **active** until the import finishes.
2. Go to **Statute SEO > Status & Tools > Migrations**.
3. Find **Rank Math** under **Detected SEO Plugins** and click **Migrate**.
4. Tick **Migrate post and term data**, **Migrate plugin settings**, or both, and click **Start Migration**.
5. Wait for the row to reach 100%, then check **Migration History**. The summary counts posts, terms, settings and redirects.

See [Switch to Statute SEO from another SEO plugin](01-switching-overview.md) for the full walkthrough.

## What comes across

### Posts and pages (all post types)

| Rank Math | Statute SEO |
|---|---|
| SEO title and description | SEO title and meta description |
| Focus keywords | Focus keywords |
| Canonical URL | Canonical URL |
| Robots meta and advanced robots meta | Robots and advanced robots |
| Facebook title, description and image | Open Graph title, description and image |
| Twitter title, description and image, "use Facebook data" | Twitter title, description and image, "use Facebook data" |
| Breadcrumb title | Breadcrumb title |
| Exclude from sitemap | Exclude from sitemap |
| Pillar content | Pillar content |
| Primary category (and primary terms of other taxonomies) | Primary category, used in breadcrumbs and in permalinks that include the category. You can change it in the SEO drawer (**Advanced** tab). |
| Schema type per post | Schema type |

### Categories, tags and custom taxonomies

The term's SEO title, description, focus keyword, canonical URL, robots settings, social titles, descriptions and images, and breadcrumb title.

### Authors

Each user's SEO title, description and robots settings for their author archive.

### Settings

Your Rank Math title and meta settings, general settings, sitemap settings and Instant Indexing settings are copied into the matching Statute SEO settings. Every Statute SEO setting that is still at its default value is filled, even after the setup wizard; a setting you changed yourself, including one you switched off or emptied, is kept. Your Statute SEO module choices are not changed; switch on the modules you need in **Statute SEO > Modules**.

When Rank Math is active, its role permissions are also mapped to Statute SEO's roles (for example, Rank Math's on-page analysis permission becomes the Content Optimizer permission). See [Control who can use Statute SEO](../settings-and-tools/05-role-manager.md).

### Redirects and the 404 log

- **Redirects.** Your active Rank Math redirects are added to **Statute SEO > Redirections**, with the same redirect type (301, 302, 307, 410 or 451). Each source that uses **Exact** matching becomes its own redirect, so a Rank Math redirect with several exact sources becomes several Statute SEO redirects with the same target. Sources that already have a redirect in Statute SEO are left as they are.
- **404 log.** Entries from Rank Math's 404 monitor, with their hit counts, are added to the **404 Monitor** log. Addresses already in the log are skipped.

Statute SEO matches redirect sources exactly, so Rank Math sources that use regex, "contains", "starts with" or "ends with" matching are not imported. Recreate the ones you still need by hand, as exact addresses, before you deactivate Rank Math.

The **Redirections** and **404 Monitor** modules are on by default. If you switched either off, switch it back on in **Statute SEO > Modules** to see and use the imported entries.

Rank Math variables such as `%title%`, `%sep%` and `%sitename%` are converted to their Statute SEO equivalents.

## What does not come across

- **Rank Math Analytics data** (Search Console history and keyword positions). Connect Search Console in Statute SEO to see your data again: [Connect Google Search Console](../search-console/01-connect-search-console.md).
- **Local SEO and WooCommerce settings.** Re-enter them in Statute SEO: [Local business details and schema](../integrations/02-local-seo.md), [WooCommerce SEO](../integrations/01-woocommerce-seo.md).
- **Custom schema templates** built with Rank Math's schema builder.

## Related

- [Switch to Statute SEO from another SEO plugin](01-switching-overview.md)
- [After you switch: checklist](07-after-switching.md)
- [Create a redirect](../redirects/01-create-a-redirect.md)
- [Track 404 errors](../redirects/06-404-monitor.md)
