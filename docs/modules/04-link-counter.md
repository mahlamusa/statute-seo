---
title: Count internal and external links
slug: link-counter
category: modules
category_title: Modules
tags: [modules, hooks]
order: 4
excerpt: The Link Counter module records how many internal and external links each post contains every time you save it, and shows the counts in a Links column of the posts list.
plan: free
screenshots: [modules--link-counter--01-module-card.png, modules--link-counter--02-links-column.png]
updated: 2026-11-14
---

The Link Counter module counts the links in each post when you save it and stores two numbers with the post: how many links point to your own site (internal) and how many point elsewhere (external).

## Check it is on

Link Counter is on by default on new installs. If you switched it off, go to **Statute SEO > Modules** and switch on **Link Counter**. It has no settings.

![The Link Counter module card switched on](../_media/modules--link-counter--01-module-card.png)

## What it records

Each time you save a post of a type you optimise (**Settings > Optimization**), Link Counter reads the content and saves:

| Stored as (post meta) | Counts |
|---|---|
| `_statute_seo_internal_links` | Links to pages on your own site |
| `_statute_seo_external_links` | Links to other sites |

Posts saved before you switched the module on have no counts until they are saved again. When a post is deleted, its counts are deleted too.

## Where you see the counts

While Link Counter is on, the posts list (and the list of every post type you optimise) has a **Links** column showing, for example, "2 internal, 1 external". Posts without counts show a dash until they are saved again.

![The Links column in the Posts list](../_media/modules--link-counter--02-links-column.png)

The counts are also available for reporting and custom code:

- **Statute SEO's REST API**: each post returned by the `statute-seo/v1` posts endpoint includes `link_data` with `internal` and `external` counts.
- **Your own code or reports**: read the two meta keys with `get_post_meta()`, or with any reporting plugin that can show custom fields.

See [Developer overview](../developers/01-developer-overview.md) and [Meta keys and options reference](../developers/08-data-reference.md).

## You don't need it for link checks

The SEO checks and the Site Auditor work out links on their own, with or without this module:

- The editor checklist's **Additional** and **Links** groups check for internal links, external links and broken internal links. See [Every SEO check explained](../editor/05-seo-checks-reference.md).
- The Site Auditor lists posts with no internal links pointing to them. See [Audit your whole site](../dashboard/04-site-auditor.md).
- Broken link detection finds links that no longer work. See [Find and fix broken links](../settings-and-tools/03-broken-link-detection.md).

Switch Link Counter on if you want to see the counts in the posts list or use them in your own reports or code.

## Related

- [Every module at a glance](02-module-reference.md)
- [Add internal links with AI](../ai-tools/13-internal-link-suggestions.md)
