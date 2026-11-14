---
title: Automatic redirects for changed and deleted posts
slug: automatic-redirects
category: redirects
category_title: Redirects and 404s
tags: [redirects, settings]
order: 3
excerpt: Statute SEO can create a 301 redirect for you when you change a post's URL, and when you permanently delete a post.
plan: free
screenshots: [redirects--automatic-redirects--01-settings.png]
updated: 2026-11-14
---

Changing a post's URL breaks every link to the old address. Statute SEO can create the redirect for you, so visitors and search engines still find the post.

## The settings

1. Go to **Statute SEO > Settings** and click **Redirections** in the sidebar (shown while the Redirections module is on).
2. Set the two automatic options:
   - **Auto-redirect slug changes** (on by default)
   - **Auto-redirect deleted posts** (off by default)
3. Click **Save changes**.

![The Redirections settings section](../_media/redirects--automatic-redirects--01-settings.png)

## When you change a slug

With **Auto-redirect slug changes** on, changing the slug (the URL part) of a **published** post, page or product creates a 301 redirect from the old address to the new one.

- It only happens for published content. Changing the slug of a draft creates nothing, because nobody has the old link yet.
- If a redirect already exists for the old address, Statute SEO leaves it alone.
- The new redirect appears in **Statute SEO > Redirections**, where you can edit or delete it like any other.

## When you delete a post

With **Auto-redirect deleted posts** on, **permanently** deleting a post creates a 301 redirect from its address to your homepage.

- Moving a post to the trash does not create a redirect. The redirect is only made when the post is deleted permanently (**Delete Permanently**, or emptying the trash).
- If a redirect already exists for that address, nothing changes.

This option is off by default because sending removed pages to the homepage is a blunt fix: search engines may treat it like a missing page. A better approach is to redirect the old address to the closest related page yourself, or to use a 410 Gone redirect. Check the new redirects in **Statute SEO > Redirections** and change the target where a better page exists.

## Related

- [Create a redirect](01-create-a-redirect.md)
- [Which redirect type to use](02-redirect-types.md)
- [Track 404 errors](06-404-monitor.md)
