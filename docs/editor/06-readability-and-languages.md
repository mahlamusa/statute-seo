---
title: Readability checks and supported languages
slug: readability-and-languages
category: editor
category_title: The SEO editor
tags: [readability, seo-score]
order: 6
excerpt: Which readability checks Statute SEO runs, which languages each one supports, and what happens on sites in other languages.
plan: free
screenshots: [editor--readability-and-languages--01-content-readability.png]
updated: 2026-11-17
---

The **Content readability** and **Title readability** groups in the SEO checklist look at how easy your writing is to read. Some of these checks need word lists for your language, so they depend on your site language.

![The Content readability group of the checklist](../_media/editor--readability-and-languages--01-content-readability.png)

## Which language is used

Statute SEO reads the language from your **site language** (Settings > General > Site Language in WordPress). It uses the first two letters, so English (UK) and English (US) both count as `en`.

## What each check supports

| Check | Group | English | Spanish | French | German | Italian | Portuguese | Other languages |
|---|---|---|---|---|---|---|---|---|
| Transition words | Content readability | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | N/A |
| Passive voice | Content readability | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | N/A |
| Reading ease (Flesch) | Content readability | ✓ | ✓ | ✓ | ✓ | N/A | N/A | N/A |
| Table of contents (heading text) | Content readability | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | TOC plugins and English headings still detected |
| Sentiment word | Title readability | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | N/A |
| Power word | Title readability | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | N/A |
| Short paragraphs, rich media, sentence length, sentence start variety, subheading distribution | Content readability | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ | ✓ |

When a check is not available for your language, it shows **N/A** ("Heuristic not available for …") and is left out of the score. It does not lower the score.

## What the readability checks look for

- **Short paragraphs**: paragraphs average 50 words or fewer.
- **Rich media**: the content includes an image or video.
- **Table of contents**: a TOC plugin's markup or shortcode, or a heading such as "Table of contents", "In this article" or "Jump to" (or the same phrase in your language).
- **Transition words**: at least 30% of sentences use words such as "however", "therefore", "for example".
- **Reading ease**: a Flesch reading ease score of 60 or more. The formula is adjusted for Spanish, French and German.
- **Passive voice**: 10% or fewer of sentences are passive.
- **Sentence start variety**: no three sentences in a row start with the same word.
- **Sentence length**: no more than a quarter of sentences have over 20 words.
- **Subheading distribution**: no section runs more than 300 words without a subheading.

For exact pass, warning and fail thresholds, see [Every SEO check explained](05-seo-checks-reference.md#content-readability).

## Tips

- Very short posts show **Info** for reading ease and passive voice ("content may be too short"). That is expected.
- Readability is about your visitors as much as search engines. Short sentences and clear headings help both.
- With Statute Cloud, AI readability analysis points to the exact paragraphs to improve. See [Improve readability with AI](../ai-tools/10-readability-analysis.md).

## Related

- [How the SEO score works](04-seo-score.md)
- [Customise SEO checks](../developers/06-audit-hooks.md) (word-list filters for developers)
