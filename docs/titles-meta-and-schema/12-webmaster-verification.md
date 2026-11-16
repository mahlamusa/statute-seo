---
title: Verify your site with Google and Bing
slug: webmaster-verification
category: titles-meta-and-schema
category_title: Titles, meta and schema
tags: [settings, search-console]
order: 12
excerpt: Prove you own your site to Google Search Console and Bing Webmaster Tools by pasting their verification code into Statute SEO.
plan: free
screenshots: [titles-meta-and-schema--webmaster-verification--01-google-and-bing.png]
updated: 2026-11-16
---

Google Search Console and Bing Webmaster Tools need proof that you own a site before they show you its data. One way is a verification meta tag on your homepage. Statute SEO adds the tag for you. You only paste the code.

## Get the code

**Google Search Console**

1. In Search Console, add a property using the **URL prefix** option and your site address.
2. Under **Other verification methods**, choose **HTML tag**.
3. Google shows a tag like `<meta name="google-site-verification" content="AbC123…" />`. Copy only the value inside `content="…"`.

**Bing Webmaster Tools**

1. Add your site, and choose the **HTML Meta Tag** option.
2. Bing shows `<meta name="msvalidate.01" content="1234ABCD…" />`. Copy only the `content` value.

If Google Search Console is connected in Statute SEO, the **Search Console** page can walk you through the same steps: see [Add this site to Search Console](../search-console/01-connect-search-console.md#add-this-site-to-search-console). Its **Save code** box fills in the same **Google verification** setting.

## Paste it into Statute SEO

1. Go to **Statute SEO > Settings > General**.
2. Paste the value into **Google verification** or **Bing verification**.
3. Click **Save changes**.
4. Go back to Search Console or Bing Webmaster Tools and click **Verify**.

![Google and Bing verification fields](../_media/titles-meta-and-schema--webmaster-verification--01-google-and-bing.png)

Keep the code in place after verification. Google and Bing check it again from time to time.

## What you see on the front end

The tags are added to your **homepage** only. With test values on our test site, the homepage source showed:

```html
<meta name="google-site-verification" content="docs-demo-google-code" />
<meta name="msvalidate.01" content="docs-demo-bing-code" />
```

## Other search engines

The General settings also have **Yandex verification**, **Baidu verification** and **Pinterest verification**. They work the same way: paste only the code from Yandex Webmaster, Baidu Webmaster Tools or Pinterest's "claim website" page (the HTML tag option). Statute SEO adds the matching tag to your homepage:

```html
<meta name="yandex-verification" content="…" />
<meta name="baidu-site-verification" content="…" />
<meta name="p:domain_verify" content="…" />
```

## Tips

- Paste only the code, not the whole `<meta>` tag.
- If verification fails, clear your page cache and check the homepage source for the tag.
- Statute SEO can show Search Console data in WordPress through Statute Cloud. That uses a separate Google sign-in, not this tag. See [Connect Google Search Console](../search-console/01-connect-search-console.md).

## Related

- [Submit your sitemap to Google and Bing](../sitemaps-and-indexing/03-submit-sitemap.md)
- [Homepage title, description and robots](03-homepage-seo.md)
