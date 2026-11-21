---
title: Structured data Statute SEO adds
slug: structured-data-overview
category: titles-meta-and-schema
category_title: Titles, meta and schema
tags: [schema, settings]
order: 8
excerpt: Statute SEO adds JSON-LD structured data to every page so search engines understand your site, your pages and your articles. See what it outputs and how to test it.
plan: free
screenshots: []
updated: 2026-11-17
---

Structured data is machine-readable information about a page, written in a format called JSON-LD. Search engines use it to understand who publishes a site, what a page is about and how it fits into the site, and to show rich results. Statute SEO adds it automatically to every page, as one block in the page head.

## What is included

| Item | Where | Built from |
|---|---|---|
| **WebSite** | every page | Your site name and address. |
| **Organization** or **Person** | every page | **Knowledge graph type** and **Website name** in Settings > Titles & Meta. An Organization uses your site icon as its logo, and lists your Facebook page and X profile from Settings > Social as `sameAs`. |
| **WebPage** | posts, pages and other single items | The SEO title, meta description, canonical URL and dates. |
| **Article** (or BlogPosting, NewsArticle, TechArticle) | posts | The SEO title as headline, description, dates, author, featured image and publisher. Always added to posts; the **Rich Snippet** module adds the **Default article type** setting (BlogPosting, NewsArticle or TechArticle) and other schema types per post. |
| **BreadcrumbList** | every page except the homepage, while **Breadcrumbs** is on in Settings > General | The breadcrumb trail (Home > Category > Post). See [Add breadcrumbs to your theme](11-breadcrumbs.md). |
| **FAQPage** | posts with a FAQ section | The questions and answers in the FAQ section. See [FAQ sections and FAQPage schema](10-faq-schema.md). |
| Other types (HowTo, Recipe, Event and more) | chosen per post | The **Schema** tab. See [Choose a schema type for a post](09-schema-types-per-post.md). |
| **LocalBusiness** | every page | With the Local SEO module. See [Local business details and schema](../integrations/02-local-seo.md). |
| **Product** | WooCommerce products | With the WooCommerce module. See [WooCommerce SEO](../integrations/01-woocommerce-seo.md). |

The **Rich Snippet** module is on by default on new installs. With it off, your site still gets WebSite, Organization or Person, WebPage, Article (on posts), BreadcrumbList (while breadcrumbs are on) and FAQPage. Switch it on in **Statute SEO > Modules** to choose another schema type per post (HowTo, Recipe, Event and the others) and to set the default article type.

## Choose Organization or Person

1. Go to **Statute SEO > Settings > Titles & Meta**.
2. In **Site identity & title formatting**, set **Knowledge graph type** to **Organization** (a business, club or publication) or **Person** (a personal site).
3. Set **Website name** if your brand name differs from the WordPress site title.
4. Click **Save changes**.

## What you see on the front end

View the source of a post and look for the `<!-- Statute SEO: JSON-LD Schema -->` comment. This is based on the demo post on our test site with the Rich Snippet module on (address replaced by `example.com`, site name by "Example Site", some items shortened).

```json
{
  "@context": "https://schema.org",
  "@graph": [
    {
      "@type": "WebSite",
      "@id": "https://example.com/#website",
      "name": "Example Site",
      "url": "https://example.com/"
    },
    {
      "@type": "Organization",
      "@id": "https://example.com/#organization",
      "name": "Example Site",
      "url": "https://example.com/"
    },
    {
      "@type": "WebPage",
      "@id": "https://example.com/docs-demo-vegetable-garden/#webpage",
      "name": "Plan a Small Vegetable Garden: 7 Easy Steps - Example Site",
      "description": "Plan a small vegetable garden in one weekend: pick a sunny spot, size your beds, choose easy crops and prepare the soil. A simple guide for beginners.",
      "url": "https://example.com/docs-demo-vegetable-garden/",
      "datePublished": "2026-11-14T13:53:57+00:00",
      "dateModified": "2026-11-14T13:54:51+00:00",
      "isPartOf": { "@id": "https://example.com/#website" }
    },
    {
      "@type": "Article",
      "@id": "https://example.com/docs-demo-vegetable-garden/#article",
      "headline": "Plan a Small Vegetable Garden: 7 Easy Steps - Example Site",
      "description": "Plan a small vegetable garden in one weekend: …",
      "datePublished": "2026-11-14T13:53:57+00:00",
      "dateModified": "2026-11-14T13:54:51+00:00",
      "isPartOf": { "@id": "https://example.com/docs-demo-vegetable-garden/#webpage" },
      "author": {
        "@type": "Person",
        "name": "admin",
        "url": "https://example.com/author/admin/"
      },
      "image": {
        "@type": "ImageObject",
        "url": "https://example.com/wp-content/uploads/2026/11/docs-demo-vegetable-garden-beds.png",
        "width": 1200,
        "height": 630
      },
      "publisher": { "@id": "https://example.com/#organization" }
    },
    {
      "@type": "BreadcrumbList",
      "@id": "https://example.com/docs-demo-vegetable-garden/#breadcrumb",
      "itemListElement": [
        { "@type": "ListItem", "position": 1, "name": "Home", "item": "https://example.com/" },
        { "@type": "ListItem", "position": 2, "name": "Uncategorized", "item": "https://example.com/category/uncategorized/" },
        { "@type": "ListItem", "position": 3, "name": "Docs demo: Plan a small vegetable garden", "item": "https://example.com/docs-demo-vegetable-garden/" }
      ]
    },
    {
      "@type": "FAQPage",
      "@id": "https://example.com/docs-demo-vegetable-garden/#faq",
      "mainEntity": [ "…" ]
    }
  ]
}
```

The `@id` values link the items together: the Article is part of the WebPage, the WebPage is part of the WebSite, and the publisher is your Organization.

## Test your structured data

1. Publish or update the page.
2. Open Google's Rich Results Test (search for "Rich Results Test") or the Schema Markup Validator.
3. Paste the page address and run the test.

The SEO score's **Valid JSON-LD** check also loads the page and confirms the JSON-LD parses. The drawer's Schema tab shows the result as a pill.

## Tips

- Use only one SEO plugin. Two plugins print two sets of structured data that can contradict each other.
- Set a featured image on posts. Article rich results need an image.

## Related

- [Choose a schema type for a post](09-schema-types-per-post.md)
- [FAQ sections and FAQPage schema](10-faq-schema.md)
- [Change or extend the JSON-LD graph](../developers/03-schema-graph-filter.md)
