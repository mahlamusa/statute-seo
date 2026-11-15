---
title: Notify search engines instantly with IndexNow
slug: instant-indexing
category: sitemaps-and-indexing
category_title: Sitemaps and indexing
tags: [indexnow, modules]
order: 6
excerpt: Tell Bing and other IndexNow search engines the moment you publish, update or remove a page, and submit any list of URLs by hand.
plan: free
screenshots: [sitemaps-and-indexing--instant-indexing--01-submit-urls.png, sitemaps-and-indexing--instant-indexing--02-settings.png, sitemaps-and-indexing--instant-indexing--03-history.png]
updated: 2026-11-15
---

IndexNow is a free protocol that lets your site tell search engines a page has changed, instead of waiting for them to crawl it. Bing, Yandex and other IndexNow search engines share submissions with each other. Google does not use IndexNow; for Google, rely on your [sitemap](03-submit-sitemap.md) and Search Console.

Statute SEO's **Instant Indexing** module submits your pages automatically and lets you submit URLs by hand.

## Turn on Instant Indexing

Instant Indexing is opt-in: the module is off on new installs, and nothing is sent to IndexNow until you turn it on. Go to **Statute SEO > Modules** and switch on **Instant Indexing**. The **Instant Indexing** tab then appears under **Statute SEO > Status & Tools**.

When you switch it on, Statute SEO creates your IndexNow key and its key file for you. Nothing else is needed.

## How automatic submission works

While the module is on, Statute SEO submits a page's URL when you:

- publish it,
- update it while it is published,
- unpublish it (move it to draft, private or the trash), so search engines learn it is gone.

Only post types ticked in **Auto-Submit Post Types** are submitted (posts, pages and Elementor landing pages by default). This list is separate from the post types Statute SEO optimises, so removing a type there does not change it. Nothing is submitted automatically while the module is off, even if **Enable Instant Indexing** is still on in Settings, because search engines could not read your key file then. Changes are collected and sent together about 30 seconds later, so editing a post several times in a row sends one request.

## Choose what is submitted automatically

1. Go to **Statute SEO > Status & Tools > Instant Indexing** and click **Settings**.
2. Under **Auto-Submit Post Types**, choose the post types to submit (**Select All** or **Deselect All** helps with long lists).
3. Click **Save Changes**. **Reset Options** throws away changes you have not saved.

![The Instant Indexing Settings tab](../_media/sitemaps-and-indexing--instant-indexing--02-settings.png)

To pause automatic submission without turning the module off, go to **Statute SEO > Settings > Instant Indexing**, turn off **Enable Instant Indexing**, and save.

## Check your key

Search engines check that you own the site by reading a key file at `https://your-site.com/<your-key>.txt`.

1. On the **Settings** tab, find **API Key Location**.
2. Click **Check Key**. "Key is accessible" means search engines can read it.

If you see "Key is not accessible", save your permalinks once (**Settings > Permalinks > Save Changes**), clear any cache, and check again. Your firewall or host must allow `.txt` files at the site root.

**Change Key** creates a new key and replaces the key file. You only need it if your key was exposed or rejected.

## Submit URLs by hand

Use this after a big update, such as new prices across many pages.

1. Go to **Statute SEO > Status & Tools > Instant Indexing**. The **Submit URLs** tab opens. You can also click **Submit URLs** in the top bar of any Statute SEO page.
2. Paste the URLs in **URLs to submit**, one per line, up to 10,000 at a time. Only URLs on your own domain are sent.
3. Click **Submit URLs**. The **Submission Results** show what was sent and the response.

![The Submit URLs tab](../_media/sitemaps-and-indexing--instant-indexing--01-submit-urls.png)

## See what was submitted

Click the **History** tab. Each row shows the **Time**, **URL** and **Response** code. Filter by **All**, **Manual** or **Auto**. The last 1,000 submissions are kept. **Clear History** removes them.

![The Instant Indexing History tab with the Response Code Help list open](../_media/sitemaps-and-indexing--instant-indexing--03-history.png)

## What the response codes mean

Click **Response Code Help** on the **History** tab to see what each code means:

| Code | Message | Meaning |
|---|---|---|
| 200 | OK | The URL was submitted. |
| 202 | Accepted | The URL was submitted; the key will be checked later. |
| 400 | Bad Request | The request was invalid. |
| 403 | Forbidden | The key was not valid: the key file was not found, or does not contain the key. Use **Check Key**. |
| 422 | Unprocessable Entity | The URLs don't belong to your site, or the key does not match. |
| 429 | Too Many Requests | Too many submissions; the search engine treats them as possible spam. Submit less often. |

A 200 or 202 means the search engine received the URL. It does not promise the page will be indexed or ranked.

## Related

- [Submit your sitemap to Google and Bing](03-submit-sitemap.md)
- [Set up XML sitemaps](01-xml-sitemaps.md)
- [Manage modules](../modules/01-manage-modules.md)
