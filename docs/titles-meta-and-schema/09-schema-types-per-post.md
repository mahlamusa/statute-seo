---
title: Choose a schema type for a post
slug: schema-types-per-post
category: titles-meta-and-schema
category_title: Titles, meta and schema
tags: [schema, editor]
order: 9
excerpt: Set the default article type for your posts and choose a different schema type for a single post in the drawer's Schema tab.
plan: free
screenshots: [titles-meta-and-schema--schema-types-per-post--01-default-article-type.png, titles-meta-and-schema--schema-types-per-post--02-schema-tab.png]
updated: 2026-11-22
---

Statute SEO marks every post as an **Article** in its structured data. You can change the article type for the whole site, or pick a different type for one post.

## Before you start: the Rich Snippet module

Posts always get Article schema. The default article type and the per-post schema types come from the **Rich Snippet** module, which is on by default on new installs. If you switched it off, go to **Statute SEO > Modules** and switch **Rich Snippet** on. While it is off, every post is a plain **Article**, pages get no Article schema, and the drawer's **Schema type** is greyed out and shows that default.

## Set the default article type

1. Go to **Statute SEO > Settings** and click **Rich Snippet** in the sidebar.
2. Choose the **Default article type**:
   - **Article**: a general article (the default).
   - **BlogPosting**: a blog post.
   - **NewsArticle**: a news story.
   - **TechArticle**: technical or how-to documentation.
3. Click **Save changes**.

![The Default article type setting](../_media/titles-meta-and-schema--schema-types-per-post--01-default-article-type.png)

Every post and page without its own schema type uses this type. Knowledge base articles use the type set under **Licensio Knowledge Base** instead (TechArticle unless you change it).

## Choose a type for one post

1. Open the post's SEO drawer (see [Open the SEO drawer](../editor/01-open-the-seo-drawer.md)) and click the **Schema** tab.
2. Choose a **Schema type**. Leave it at **Default (...)** to keep the type named in brackets, which is the type the post gets without one of its own, such as **Default (TechArticle)** for a knowledge base article.
3. Click **Save changes**.

![The Schema tab in the SEO drawer](../_media/titles-meta-and-schema--schema-types-per-post--02-schema-tab.png)

The **JSON-LD preview** card below shows a simplified preview. For a post with a type such as **Recipe** or **Course**, it shows both items the post prints: the Article and the item of that type. To see the full output, view the page source after saving. The **Valid** pill shows the result of the page's last JSON-LD check, and the **Copy** button copies the preview.

## What each type outputs

| Type in the drawer | What appears in the page's structured data |
|---|---|
| **Default (...)** | The type named in brackets: the default article type from Settings > Rich Snippet, or the knowledge base article type for knowledge base articles. |
| **Article**, **BlogPosting**, **NewsArticle**, **TechArticle** | That article type, with headline, description, dates, author, image and publisher taken from the post. Works on pages too. |
| **FAQ** | A FAQPage from FAQ data imported from another SEO plugin. You do not need this type for a FAQ section in your content: that outputs FAQPage whatever type you choose. See [FAQ sections and FAQPage schema](10-faq-schema.md). |
| **HowTo**, **Recipe**, **Event** | An item of that type named after the post, next to the Article. Steps, ingredients, dates and other details are only filled in when they were imported from another SEO plugin. The drawer has no fields for them. |
| **LocalBusiness** | A LocalBusiness item named after the post, next to the Article. Address and phone are only filled in when they were imported from another SEO plugin. For your business's full details across the whole site, use the Local SEO module. See [Local business details and schema](../integrations/02-local-seo.md). |

Posts imported from Rank Math or SureRank may also carry Course, Review, Person or SoftwareApplication schema data. Statute SEO outputs those too.

Details that are empty are left out rather than printed blank: a LocalBusiness without a phone number has no `telephone`, a Review without a rating has no `reviewRating`, and an Event or SoftwareApplication without a price has no `offers`. A price of 0 (a free event or app) is kept.

There is no Product type in the drawer: WooCommerce products get Product schema from the WooCommerce module. See [WooCommerce SEO](../integrations/01-woocommerce-seo.md).

## Tips

- Most blogs should leave every post on the default type. Only change it when the content really is a different kind of thing.
- Rich results are never guaranteed. Valid structured data makes a page eligible, and Google decides whether to show them.
- Test after saving with Google's Rich Results Test.

## Related

- [Structured data Statute SEO adds](08-structured-data-overview.md)
- [FAQ sections and FAQPage schema](10-faq-schema.md)
- [Turn modules on and off](../modules/01-manage-modules.md)
