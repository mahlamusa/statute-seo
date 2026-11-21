---
title: FAQ sections and FAQPage schema
slug: faq-schema
category: titles-meta-and-schema
category_title: Titles, meta and schema
tags: [schema, editor]
order: 10
excerpt: Add a FAQ section to a post, by hand or with the AI FAQ generator, and Statute SEO turns it into FAQPage structured data automatically.
plan: free
screenshots: [titles-meta-and-schema--faq-schema--01-faq-front-end.png]
updated: 2026-11-21
---

A FAQ section answers common questions at the end of a post. Statute SEO reads the FAQ section from your content and adds **FAQPage** structured data for it, so search engines can see each question and answer. No setting or module is needed.

## How Statute SEO finds a FAQ section

A FAQ section is any block (or HTML element) with the CSS class `statute-seo-faq` that contains one or more **Details** blocks:

- the Details block's summary (the line you click to open it) is the **question**,
- the text inside the Details block is the **answer**.

Pairs with an empty question or answer are skipped.

## Add a FAQ section with AI

If your site is connected to Statute Cloud, the AI tab's **FAQ** card writes questions and answers for you, lets you edit them, and inserts a ready-made FAQ section with the heading "Frequently asked questions". It costs 2 credits. See [Add a FAQ section with AI](../ai-tools/11-faq-generator.md).

## Add a FAQ section by hand (block editor)

1. In the post, add a **Group** block where the FAQ should go.
2. With the Group selected, open **Block settings > Advanced** and type `statute-seo-faq` in **Additional CSS class(es)**.
3. Inside the group, add a **Heading**, for example "Frequently asked questions".
4. Add a **Details** block for each question. Type the question in the summary line, and the answer in the paragraph inside it.
5. Update the post.

## Add a FAQ section by hand (classic editor)

Switch to the **Text** tab and paste this markup, then change the questions and answers:

```html
<div class="statute-seo-faq">
  <h2>Frequently asked questions</h2>
  <details>
    <summary>How big should a first vegetable garden be?</summary>
    <p>Two beds of about one metre by two metres are enough for a first season.</p>
  </details>
  <details>
    <summary>How much sun do vegetables need?</summary>
    <p>Most vegetables need at least six hours of direct sun a day.</p>
  </details>
</div>
```

## What you see on the front end

Visitors see the questions as a list they can open and close:

![The FAQ section on the front end, with one question open](../_media/titles-meta-and-schema--faq-schema--01-faq-front-end.png)

In the page source, Statute SEO adds a FAQPage item to the JSON-LD block. From the demo post on our test site (address replaced by `example.com`):

```json
{
  "@type": "FAQPage",
  "@id": "https://example.com/docs-demo-vegetable-garden/#faq",
  "mainEntity": [
    {
      "@type": "Question",
      "name": "How big should a first vegetable garden be?",
      "acceptedAnswer": {
        "@type": "Answer",
        "text": "Two beds of about one metre by two metres are enough for a first season and are easy to look after."
      }
    },
    {
      "@type": "Question",
      "name": "How much sun do vegetables need?",
      "acceptedAnswer": {
        "@type": "Answer",
        "text": "Most vegetables need at least six hours of direct sun a day. Leafy crops cope with a little less."
      }
    }
  ]
}
```

## Tips

- Only mark up questions and answers that visitors can see on the page. Hidden FAQ content can be treated as spam.
- Google stopped showing FAQ rich results in search in May 2026. Statute SEO still adds FAQPage structured data, and using structured data is good general SEO practice, but write the FAQ section for your readers, not for a search feature.
- One FAQ section per post is enough. If a post has FAQ data imported from another plugin (schema type **FAQ**), that is used instead and the section is not read twice.

## Related

- [Add a FAQ section with AI](../ai-tools/11-faq-generator.md)
- [Structured data Statute SEO adds](08-structured-data-overview.md)
- [Choose a schema type for a post](09-schema-types-per-post.md)
