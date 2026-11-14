---
title: Author, date, search and 404 page titles
slug: archive-and-special-pages
category: titles-meta-and-schema
category_title: Titles, meta and schema
tags: [titles, settings]
order: 5
excerpt: Set title templates for author archives, date archives, search results and the 404 page, plus a default description for author pages.
plan: free
screenshots: [titles-meta-and-schema--archive-and-special-pages--01-archive-pages.png, titles-meta-and-schema--archive-and-special-pages--02-special-pages.png]
updated: 2026-11-14
---

WordPress creates some pages automatically: author archives, date archives, search results and the "page not found" (404) page. Statute SEO lets you set their titles with templates. If you leave a template empty, WordPress's default title is used.

## Set the templates

1. Go to **Statute SEO > Settings > Titles & Meta**.
2. Scroll to the **Archive pages** and **Special pages** cards.
3. Fill in the templates you want. The grey text in each field is an example you can copy.
4. Click **Save changes**.

![The Archive pages card](../_media/titles-meta-and-schema--archive-and-special-pages--01-archive-pages.png)

| Setting | Card | Example | Used on |
|---|---|---|---|
| **Author archive title** | Archive pages | `%user_name% - %sitename%` | `/author/username/` |
| **Author archive description** | Archive pages | `Posts by %user_name%.` | Author pages whose author has no SEO description of their own |
| **Date archive title** | Archive pages | `%date% - %sitename%` | `/2026/11/` and other date archives |
| **404 title** | Special pages | `Page Not Found - %sitename%` | Any address that does not exist |
| **Search title** | Special pages | `Search: %search_query% - %sitename%` | Search results (`/?s=…`) |

![The Special pages card](../_media/titles-meta-and-schema--archive-and-special-pages--02-special-pages.png)

All variables in the title examples, including `%user_name%`, `%date%` and `%search_query%`, are filled in on the front end. For example, on our test site the date archive `/2026/` got the title "2026 - Example Site". See [Template variables reference](02-template-variables.md).

Variables in the **Author archive description** are filled in too, so `Posts by %user_name%.` becomes "Posts by Jane Doe." on Jane's author page. The same goes for an author's own SEO description and for the share tags (Open Graph and X) built from them.

An author's own SEO title and description (set in the SEO drawer from the Users screen) win over these templates. See [SEO for categories, tags and author pages](../editor/10-seo-for-terms-and-authors.md).

## What you see on the front end

With **Search title** set to `Search results for %searchquery% %sep% %sitename%`, a search for "garden" on our test site printed (site name replaced by "Example Site"):

```html
<title>Search results for garden - Example Site</title>
```

Search results are also set to `noindex` by default. See [Robots meta and noindex rules](04-robots-meta-and-noindex.md).

## Other archive settings

The **Archive pages** card also has two switches:

- **Disable author archives**: author pages (`/author/username/`) redirect to your homepage with a permanent (301) redirect. Use it on a single-author site, where the author page only repeats your blog.
- **Disable date archives**: date archives such as `/2026/` and `/2026/11/` redirect to your homepage with a permanent (301) redirect.

Both are off by default.

## Tips

- On a single-author blog, the author archive repeats your blog's main page. Consider setting the author page to noindex in the SEO drawer (Users > SEO chip > Advanced).
- A friendly 404 title such as "Page not found - Example Site" helps visitors who land on a broken link.

## Related

- [Template variables reference](02-template-variables.md)
- [Robots meta and noindex rules](04-robots-meta-and-noindex.md)
- [Track 404 errors](../redirects/06-404-monitor.md)
