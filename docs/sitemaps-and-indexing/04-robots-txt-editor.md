---
title: Edit robots.txt
slug: robots-txt-editor
category: sitemaps-and-indexing
category_title: Sitemaps and indexing
tags: [robots, sitemap, llms-txt]
order: 4
excerpt: Change your site's robots.txt from WordPress, without FTP. See what Statute SEO adds by default and when your changes cannot apply.
plan: free
screenshots: [sitemaps-and-indexing--robots-txt-editor--01-editor.png, sitemaps-and-indexing--robots-txt-editor--02-front-end.png]
updated: 2026-11-14
---

robots.txt is a small text file at `https://your-site.com/robots.txt` that tells search engine crawlers which parts of your site they may visit, and where your sitemap is. WordPress creates it on the fly. Statute SEO lets you edit it from the admin area.

Be careful: one wrong `Disallow: /` line can stop search engines crawling your whole site.

## What your robots.txt contains by default

Without any changes, your robots.txt has the WordPress rules plus two lines Statute SEO adds:

```
User-agent: *
Disallow: /wp-admin/
Allow: /wp-admin/admin-ajax.php

Sitemap: https://your-site.com/sitemap_index.xml

# LLM
Llms-Txt: https://your-site.com/llms.txt
```

- The `Sitemap:` line is added while the Sitemap module is on.
- The `Llms-Txt:` line is added while llms.txt is on (see [llms.txt](05-llms-txt.md)).
- Other plugins can add their own lines. WooCommerce, for example, adds `Disallow` lines for its log and upload folders and for add-to-cart links.

![robots.txt on the front end](../_media/sitemaps-and-indexing--robots-txt-editor--02-front-end.png)

## Edit robots.txt

1. Go to **Statute SEO > Status & Tools** and click the **Robots.txt Editor** tab.
2. Check the badge at the top:
   - **Virtual**: you can edit. WordPress builds the file and Statute SEO's content is served.
   - **Physical file present**: a real `robots.txt` file is on the server. The editor is read-only. See [My robots.txt changes don't appear](../troubleshooting/03-robots-txt-not-applied.md).
   - **Site is private**: **Settings > Reading** is set to discourage search engines. Your changes are saved but not served until the site is public.
3. Edit the text in **robots.txt content**, one directive per line. The first time you open the editor it is filled with suggested content: your current robots.txt, including the `Sitemap:` and `Llms-Txt:` lines and the lines other plugins add.
4. Click **Save changes**. You see "Robots.txt saved".
5. Open `https://your-site.com/robots.txt` to check the result. The link under the editor opens it for you, and also links to a robots.txt checker.

![The Robots.txt Editor tab with the Virtual badge](../_media/sitemaps-and-indexing--robots-txt-editor--01-editor.png)

## How saving works

- What you save replaces the WordPress default rules (the `User-agent: *`, `Disallow: /wp-admin/` and `Allow` lines).
- The lines that Statute SEO (`Sitemap:`, `Llms-Txt:`) and other plugins (such as WooCommerce) add are still added after your content, so they follow your module and plugin settings. If your content already has one of those lines, it is printed once.
- `User-agent` lines are tidied to the standard spelling, for example `user-agent:*` becomes `User-agent: *`.
- Saving an empty box removes your content, and the default robots.txt comes back.

## Start again

Click **Reset to default** and confirm "Reset to the default robots.txt content?". The box is filled with the suggested content. Click **Save changes** to use it.

## Example: block a folder

To stop crawlers visiting a folder of internal files, add a `Disallow` line under `User-agent: *`:

```
User-agent: *
Disallow: /wp-admin/
Disallow: /internal-files/
Allow: /wp-admin/admin-ajax.php
```

robots.txt stops crawling, not indexing. To keep a page out of search results, mark it **noindex** in the SEO drawer instead, and do not block it in robots.txt (crawlers must be able to visit the page to see the noindex tag).

## Related

- [My robots.txt changes don't appear](../troubleshooting/03-robots-txt-not-applied.md)
- [Submit your sitemap to Google and Bing](03-submit-sitemap.md)
- [Help AI search tools read your site with llms.txt](05-llms-txt.md)
