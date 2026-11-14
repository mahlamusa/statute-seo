---
title: "General settings: links, RSS and category base"
slug: general-settings
category: settings-and-tools
category_title: Settings and tools
tags: [settings, robots]
order: 1
excerpt: What the link options, RSS feed snippets and Strip category base setting in Statute SEO > Settings > General do, and when to use them.
plan: free
screenshots: [settings-and-tools--general-settings--01-links.png, settings-and-tools--general-settings--02-rss.png]
updated: 2026-11-14
---

**Statute SEO > Settings > General** holds site-wide options that don't belong to one feature. This article covers the link, RSS and category base options. The same screen also holds the breadcrumb and site verification settings, explained in [Add breadcrumbs to your theme](../titles-meta-and-schema/11-breadcrumbs.md) and [Verify your site with Google and Bing](../titles-meta-and-schema/12-webmaster-verification.md).

All of these are off or empty by default. After changing anything, click **Save changes** in the bar at the top of the page.

## Link options

![Link options in General settings](../_media/settings-and-tools--general-settings--01-links.png)

These change the links inside your post and page content as they are shown to visitors. Your saved content is not edited, so switching an option off undoes it everywhere at once.

| Setting | What it does | When to use it |
|---|---|---|
| **Nofollow external links** | Adds `rel="nofollow"` to every link in your content that points to another site. | Rarely. Nofollow tells search engines you don't vouch for a link. Linking out to good sources is normal and helps readers. Mark individual paid or untrusted links as nofollow instead. |
| **Nofollow image links** | Adds `rel="nofollow"` to links that point straight to an image file (a `.jpg`, `.png`, `.gif`, `.webp`, `.svg`, `.bmp` or `.ico` address), such as "view full size" or lightbox links, including links to images on your own site. | When your theme or gallery links every thumbnail to its full-size file and you don't want search engines following those links. |
| **Open external links in new window** | Adds `target="_blank"` and `rel="noopener"` to links that point to other sites, so they open in a new tab. | If you prefer visitors to keep your page open. Some readers find new tabs annoying, so it is a matter of taste rather than SEO. |

Links to your own site are never given nofollow by **Nofollow external links**, and never open in a new window.

## Strip category base

By default, WordPress category archives live under `/category/`, for example `yoursite.com/category/news/`. **Strip category base** removes that part, so the address becomes `yoursite.com/news/`.

When it is on, category links across your site use the shorter address, and visits to the old `/category/` address are redirected to the new one with a permanent (301) redirect. Statute SEO refreshes WordPress's address rules when you save the change, so the short addresses work straight away. Switching it off again brings back the `/category/` addresses.

Think before switching it on for an established site: the addresses of all your category pages change. Search engines follow the redirects, but it takes time for them to update. A post or page with the same slug as a category (for example a page called "News" and a category called "News") clashes with the shorter address.

## RSS feed snippets

![RSS before and after content settings](../_media/settings-and-tools--general-settings--02-rss.png)

**RSS before content** and **RSS after content** add a short snippet before or after each post in your RSS feed (`yoursite.com/feed/`). The most common use is a "This post first appeared on…" line with a link back to the original, so sites that copy your feed still credit and link to you.

You can use these variables:

| Variable | Becomes a link to |
|---|---|
| `%POSTLINK%` | The post, with the post title as the link text |
| `%BLOGLINK%` | Your homepage, with your site title as the link text |
| `%BLOGDESCLINK%` | Your homepage, with your site tagline as the link text |

For example, **RSS after content**:

```
The post %POSTLINK% first appeared on %BLOGLINK%.
```

The variables must be in capitals, exactly as above. Other variables, such as `%title%`, are not replaced.

You can use simple HTML in these fields, such as `<p>` and `<a>`, and the boxes keep your line breaks. With the example above wrapped in `<p>…</p>`, a post on our test site ended with (address replaced by `example.com`, site name by "Example Site"):

```html
<p>The post <a href="https://example.com/how-to-bake-sourdough-bread/">Docs demo: How to bake sourdough bread at home</a> first appeared on <a href="https://example.com/">Example Site</a>.</p>
```

To check the result, open `yoursite.com/feed/` in your browser (some browsers download it instead; open the file in a text editor) and look at the start or end of a post's content. Feed readers can take a while to fetch the change.

## Related

- [Add breadcrumbs to your theme](../titles-meta-and-schema/11-breadcrumbs.md)
- [Verify your site with Google and Bing](../titles-meta-and-schema/12-webmaster-verification.md)
- [Remove clutter from your page head](../sitemaps-and-indexing/07-crawl-optimisation.md)
- [Uninstall Statute SEO and your data](08-remove-statute-seo.md)
