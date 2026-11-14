---
title: Add a FAQ section with AI
slug: faq-generator
category: ai-tools
category_title: AI tools
tags: [ai, schema, editor]
order: 11
excerpt: Generate questions and answers from a post, edit them, insert them as a FAQ section, and get FAQPage structured data on the page automatically.
plan: statute-cloud
screenshots: [ai-tools--faq-generator--01-generated.png, ai-tools--faq-generator--02-inserted-notice.png, ai-tools--faq-generator--04-front-end-1280.png, ai-tools--faq-generator--05-front-end-390.png]
updated: 2026-11-14
---

The FAQ generator writes questions and answers from your post. You edit them, insert them into the post, and Statute SEO adds FAQPage structured data to the page. It costs **2 credits**.

The FAQ generator works in the block editor and the classic editor, but not from the SEO drawer on a list screen. From **Statute SEO > AI**, the **FAQ generator** card's **Open** button takes you to your Posts list; open a post from there.

## Generate and insert a FAQ

1. Save the post. The FAQ is written from the saved version.
2. Open the SEO drawer and the **AI** tab.
3. Find **FAQ — Generate a FAQ section** and click **Generate FAQ**.
4. The questions and answers appear as editable fields (**Question 1**, **Answer**…). Edit the wording, or click **Remove** to drop a question.

   ![Generated questions and answers ready to edit](../_media/ai-tools--faq-generator--01-generated.png)

5. Click **Insert FAQ**. You see "FAQ added at the end of the post. Save the post to keep it."

   ![The FAQ added notice](../_media/ai-tools--faq-generator--02-inserted-notice.png)

6. Close the drawer and **save the post** (Save or Update in the editor).

## What gets added to the post

A **Group** block with the heading **Frequently asked questions**, containing one **Details** block per question (the question is the summary, the answer is inside). The group has the CSS class `statute-seo-faq`. You can edit, reorder or delete the questions in the editor like any other block.

In the classic editor the same section is added as HTML (a `<div class="statute-seo-faq">` with a heading and one `<details>` element per question), so it works the same way on the front end.

If the post already has a FAQ section, inserting a new one replaces it ("FAQ replaced the one already in the post. Save the post to keep it.").

## What visitors see

Each question shows as an expandable item. Visitors click a question to read the answer.

![The FAQ section on the front end at desktop width](../_media/ai-tools--faq-generator--04-front-end-1280.png)

![The FAQ section on a phone](../_media/ai-tools--faq-generator--05-front-end-390.png)

How it looks depends on your theme's styles for the Details block.

## FAQPage structured data

Statute SEO reads the questions from the `statute-seo-faq` section and adds a `FAQPage` item to the page's JSON-LD:

```json
{
  "@type": "FAQPage",
  "mainEntity": [
    {
      "@type": "Question",
      "name": "When is the best time to visit Monument Valley?",
      "acceptedAnswer": { "@type": "Answer", "text": "Spring and autumn are the most comfortable seasons to visit…" }
    }
  ]
}
```

This works without the Rich Snippet module. If the post's schema type is already set to FAQ in the drawer's **Schema** tab, only one FAQPage is output. Check the result with Google's Rich Results Test.

## If it doesn't work

| Message | Meaning |
|---|---|
| Open this post in the post editor to generate and insert a FAQ. | You opened the drawer from a list screen. Edit the post instead. |
| The FAQ is still being generated. Check back in a few minutes. | The job is still running. |
| The FAQ could not be generated. | Nothing was charged. Try again. |

## Related

- [FAQ rich results](../titles-meta-and-schema/10-faq-schema.md)
- [Get related and question keywords](07-keyword-suggestions.md)
- [Structured data Statute SEO adds](../titles-meta-and-schema/08-structured-data-overview.md)
