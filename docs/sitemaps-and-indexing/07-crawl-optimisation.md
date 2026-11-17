---
title: Remove clutter from your page head
slug: crawl-optimisation
category: sitemaps-and-indexing
category_title: Sitemaps and indexing
tags: [performance, settings]
order: 7
excerpt: WordPress adds tags and scripts to every page that most sites never use. Remove them with Crawl Optimization to make pages lighter for visitors and crawlers.
plan: free
screenshots: [sitemaps-and-indexing--crawl-optimisation--01-settings.png]
updated: 2026-11-17
---

WordPress adds a number of links, tags and scripts to the `<head>` of every page: a shortlink, links for old blogging apps, the WordPress version, emoji scripts and more. Most sites never use them. Removing them makes each page a little smaller and gives search engines fewer extra URLs to follow.

All the options are off by default, so nothing changes until you choose.

## Apply the recommended cleanups

1. Go to **Statute SEO > Settings** and click **Crawl Optimization** in the sidebar.
2. In **Apply recommended cleanups**, click **Enable recommended**. This turns on the eight low-risk options. You see "Recommended cleanups enabled — review and click Save changes."
3. Review the switches, then click **Save changes**.

![The Crawl Optimization settings with the Apply recommended cleanups box](../_media/sitemaps-and-indexing--crawl-optimisation--01-settings.png)

## What each option removes

**Recommended (low risk)**

| Option | Removes | Turn it off if… |
|---|---|---|
| **Remove shortlinks** | The `<link rel="shortlink">` tag and header (`?p=123` links). | You share WordPress short links. |
| **Remove RSD link** | The Really Simple Discovery link used by external blogging apps. | You publish from an external desktop or mobile blogging app that uses XML-RPC. |
| **Remove WLW manifest** | The Windows Live Writer manifest link. | Rarely needed today. |
| **Remove WordPress generator** | The `<meta name="generator">` tag that shows your WordPress version. | Rarely needed. |
| **Remove emoji scripts** | WordPress's emoji detection script and styles. Browsers still show emoji themselves. | You need WordPress's emoji images on very old browsers. |
| **Remove REST API link** | The `<link rel="https://api.w.org/">` tag and header. The REST API itself keeps working. | A tool discovers your API through that link. |
| **Remove oEmbed discovery links** | The links other sites use to embed your posts as cards. | You want other WordPress sites to embed your posts. |
| **Remove adjacent post links** | The `rel="prev"` and `rel="next"` links between single posts. | Rarely needed. |

**Other options (check before you use them)**

| Option | Removes | Risk |
|---|---|---|
| **Remove feed links** | The RSS and Atom feed links in the head. | Feed readers can no longer find your feed automatically. Only use it if you don't publish a feed. |
| **Remove DNS prefetch for the emoji CDN** | The DNS prefetch hint for WordPress's emoji image server. | Low, but pointless unless you also remove emoji scripts. |
| **Remove global styles inline CSS** | The inline global-styles CSS block themes print. | Can break the look of block themes. Only use it if your theme does not rely on it. |

## Check the result

Open any page on your site, right-click and choose **View page source**. The removed tags no longer appear in the `<head>`. If you use a caching plugin, clear the cache first.

If something on the site stops working, turn the last option you changed back off and save.

## Related

- [Edit robots.txt](04-robots-txt-editor.md)
- [General settings](../settings-and-tools/01-general-settings.md)
