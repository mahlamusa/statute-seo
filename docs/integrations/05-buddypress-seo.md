---
title: BuddyPress SEO
slug: buddypress-seo
category: integrations
category_title: Integrations
tags: [modules, titles, robots, schema]
order: 5
excerpt: Set titles and descriptions for BuddyPress member profiles and groups, choose which community pages search engines may index, and add profile and group structured data.
plan: free
screenshots: [integrations--buddypress-seo--01-module-card.png]
updated: 2026-11-14
---

The BuddyPress module gives your community pages proper search titles and descriptions, lets you keep member profiles, groups and activity streams out of search results, and describes profiles and groups with structured data. It is part of the free plugin.

## 1. Check the BuddyPress module is on

Statute SEO switches the BuddyPress module on by itself when BuddyPress is active. If you switched it off earlier, switch it back on:

1. Go to **Statute SEO > Modules**.
2. Scroll to **Integrations** and switch on **BuddyPress**.

If the card shows **Missing: BuddyPress**, BuddyPress is not installed and active.

![The BuddyPress module card when BuddyPress is not installed](../_media/integrations--buddypress-seo--01-module-card.png)

## 2. Set titles, descriptions and indexing

Go to **Statute SEO > Settings** and choose **BuddyPress SEO** under **Integrations** in the sidebar. The section appears only while the module is on.

| Setting | Default | What it does |
|---|---|---|
| **Member profile title** | `%user_name% - %sitename%` | The browser title of member profile pages. |
| **Member profile description** | `View %user_name% profile on %sitename%.` | The meta description of member profile pages. |
| **Group title** | `%group_name% - %sitename%` | The browser title of group pages. |
| **Group description** | `%group_description%` | The meta description of group pages. |
| **Noindex member profiles** | off | Keeps member profile pages out of search results. |
| **Noindex groups** | off | Keeps group pages out of search results. |
| **Noindex activity streams** | on | Keeps activity stream pages out of search results. |

Click **Save changes**.

### Variables

| Variable | Replaced with | Works in |
|---|---|---|
| `%user_name%` | The member's full name | Member title and description |
| `%user_login%` | The member's username | Member title and description |
| `%group_name%` | The group name | Group title and description |
| `%group_description%` | The group description | Group title and description |
| `%member_count%` | The group's member count | Group title and description |
| `%sitename%` | Your site title | All |
| `%sep%` | Your title separator | All |

If you clear the member description, Statute SEO uses "View *name* profile on *site name*." If you clear the group description, it uses the group's own description.

## What you see on the front end

- **Member profiles** get your member title and description, and a `ProfilePage` structured data item describing the member as a `Person`, with their name, profile URL, avatar and biography.
- **Groups** get your group title and description, and a `Group` structured data item with the group name, description, URL and avatar.
- Pages you chose to noindex carry `noindex` in their robots meta tag.

## Tips

- On most community sites, member profiles add little to search results and can expose members' names. Consider switching on **Noindex member profiles**.
- Keep **Noindex activity streams** on. Activity pages change constantly and repeat content found elsewhere.
- Public groups with a clear description are worth indexing. Write a short, specific description for each group.

## Related

- [Manage modules](../modules/01-manage-modules.md)
- [Robots meta and noindex](../titles-meta-and-schema/04-robots-meta-and-noindex.md)
- [Structured data overview](../titles-meta-and-schema/08-structured-data-overview.md)
- [bbPress forum SEO](04-bbpress-seo.md)
