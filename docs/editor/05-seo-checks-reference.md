---
title: Every SEO check explained
slug: seo-checks-reference
category: editor
category_title: The SEO editor
tags: [seo-score, editor, readability]
order: 5
excerpt: All 42 checks behind the SEO score, grouped as in the drawer, with their weight, what passes, what warns and fails, and how to fix each one.
plan: free
screenshots: [editor--seo-checks-reference--01-checklist-sections.png]
updated: 2026-11-21
---

This is the full list of checks in the drawer's **What needs work** checklist. The number in brackets is the check's weight in the score (see [How the SEO score works](04-seo-score.md)). "Keyword" always means the **primary** (first) focus keyword.

![Checklist sections in the drawer](../_media/editor--seo-checks-reference--01-checklist-sections.png)

If no focus keyword is set, the keyword checks show **Info** ("Set a Focus Keyword…") and do not count towards the score.

## Basic SEO

| Check | Passes when | Warning / fail | How to fix |
|---|---|---|---|
| Keyword in SEO title (10) | The SEO title contains the keyword. | Fail if missing. | Add the keyword to the SEO title. |
| Keyword in meta description (8) | The description contains the keyword. | Fail if missing. | Mention the keyword once in the description. |
| Keyword in URL (7) | The post slug contains the keyword. Always passes on the front page. | Fail if missing. | Edit the slug in the post settings. Add a redirect if the post is already live. |
| Keyword at the start of the content (6) | The keyword appears in the first 10% of the text (at least the first 300 characters). | Fail if not. | Use the keyword in your first paragraph. |
| Keyword in the content (8) | The content contains the keyword. | Fail if not. | Use the keyword naturally in the text. |
| Content length (6) | 600 words or more. | Warning at 300–599 words, fail below 300. | Cover the topic in more depth. |
| SEO title length (7) | 50–60 characters. | Warning at 30–49 or 61–70, fail otherwise. | Shorten or extend the title. |
| Meta description length (7) | 120–160 characters. | Warning at 50–119 or 161–200, fail otherwise or when empty. | Rewrite the description. |

## Additional

| Check | Passes when | Warning / fail | How to fix |
|---|---|---|---|
| Keyword in subheadings (5) | An H2, H3 or H4 contains the keyword. | Fail if none does. | Use the keyword in at least one subheading. |
| Image alt with keyword (4) | An image in the content has the keyword in its alt text. | Warning if images have alt text without the keyword, fail if no image has alt text. | Add the keyword to a relevant image's alt text. |
| Keyword density (6) | The keyword makes up 0.8–1.5% of the words. | Warning if it is used but outside that range, fail if it is not used at all. | Use the keyword a little more or less often. |
| URL length (4) | The post slug is 60 characters or fewer. | Warning if longer. | Use a shorter slug. |
| External link (4) | The content links to another site. | Fail if not. | Link to a useful outside source. |
| DoFollow external link (3) | At least one external link is not `nofollow`. | Fail if all are nofollow or there are none. | Keep at least one normal external link. |
| Internal link (5) | The content links to another page on your site. | Fail if not. | Link to related posts or pages. |
| Focus keyword set (5) | A focus keyword is set. | Fail if not. | Add a focus keyword. See [Set focus keywords](03-focus-keywords.md). |

## Title readability

| Check | Passes when | Warning / fail | How to fix |
|---|---|---|---|
| Keyword near the start of the title (6) | The keyword starts within the first 20 characters of the SEO title. | Fail if later. | Move the keyword to the front. |
| Sentiment word (2) | The title has a positive or negative word (for example "easy", "mistakes"). | Fail if not. | Add a word with some feeling. |
| Power word (2) | The title has at least one power word (for example "proven", "simple"). | Fail if not. | Add a power word. |
| Number (2) | The SEO title contains a number. | Fail if not. | Use a number, such as "7 easy steps". |

## Content readability

| Check | Passes when | Warning / fail | How to fix |
|---|---|---|---|
| Short paragraphs (4) | Paragraphs average 50 words or fewer. | Warning if they are longer on average. | Split long paragraphs. |
| Rich media (4) | The content has images or videos. | Fail if not. | Add an image, video or embed. |
| Table of contents (3) | A table of contents is found (a TOC plugin, or a heading such as "Table of contents" or "In this article"). | Warning if not. | Add a table of contents to long posts. |
| Transition words (3) | 30% or more of sentences contain a transition word. | Warning at 20–29%, fail below 20%. | Use words such as "however", "because", "for example". |
| Reading ease (4) | Flesch reading ease is 60 or more. | Warning at 30–59, fail below 30. Info if the content is too short. | Use shorter sentences and simpler words. |
| Passive voice (3) | 10% or fewer of sentences are passive. | Warning at 11–25%, fail above 25%. | Rewrite sentences so the subject acts. |
| Sentence start variety (2) | No run of three sentences starts with the same word. | Warning for one run of three, fail for a run of four or more, or several runs of three. | Vary your sentence openings. |
| Sentence length (3) | 25% or fewer of sentences are longer than 20 words. | Warning at 26–35%, fail above 35%. | Break up long sentences. |
| Subheading distribution (3) | No section runs more than 300 words without a subheading (short content passes). | Warning for one section of 300–500 words, fail for sections over 500 words or long content with no subheadings. | Add H2 or H3 headings. |

Readability depends on your site language. See [Readability checks and supported languages](06-readability-and-languages.md).

## Technical

The JSON-LD, canonical and hreflang checks load the **published** page from your site. The Open Graph, Twitter and image size checks load the image itself, but only for images on your own site. Images hosted on other sites are checked only once you turn on **Check links and images on other sites** in **Statute SEO > Settings > Broken Link Detection**; until then those checks show **Info** (not checked) and do not count towards the score. The other checks read the saved post and its SEO settings.

| Check | Passes when | Warning / fail | How to fix |
|---|---|---|---|
| Valid JSON-LD (7) | The page has structured data and it parses. | Warning if a block is malformed, fail if there is none. | Check for another plugin or theme printing broken JSON-LD. |
| Self-referencing canonical (6) | The canonical URL points to the page itself. | Warning if it points to another page on your site, fail if it points to another site or is missing. | Clear or correct the canonical in the [Advanced tab](08-advanced-tab.md). |
| Not noindex (9) | The page can be indexed. | Fail if it is set to noindex. | Untick **noindex** in the Advanced tab, unless you mean to hide the page. |
| Hreflang (4) | There are no hreflang tags, or they use valid language codes. | Fail on an invalid code. | Fix the language settings in your translation plugin. |
| Open Graph image (5) | An Open Graph image is set and loads. | Warning if it is larger than 2 MB, fail if it is missing or broken. Info if the image is on another site and checking images on other sites is off. | Set a featured image or an OG image in the [Social tab](07-social-tab.md). |
| Twitter image (3) | A Twitter card image is set and loads. | Warning if it is larger than 2 MB, fail if it is missing or broken. Info if the image is on another site and checking images on other sites is off. | Set a Twitter image, an OG image or a featured image. The Twitter image falls back to the post's OG image, then its featured image, but not to the default OG image from Settings > Social. |
| No H1 in content (6) | The content has no H1 (the post title is the H1). | Fail if the content contains H1 headings. | Change those headings to H2. |
| Heading hierarchy (4) | No heading levels are skipped. | Warning for one skipped level, fail for more. | Do not jump from H2 straight to H4. |

## Media

| Check | Passes when | Warning / fail | How to fix |
|---|---|---|---|
| Image size (4) | All images in the content are under 500 KB. | Warning for images of 500 KB to 1 MB, fail above 1 MB. Info if there are no images, or if images on other sites were not checked and none on your site is too large. | Compress or resize images. |
| Image alt text (6) | All images in the content have alt text. | Warning if one image has none, fail if several do. Info if there are no images. | Add alt text in the image block settings. |
| Featured image (4) | A featured image is set. | Warning if the post type does not support featured images, fail if none is set. | Set a featured image. |

An empty alt text (`alt=""`) on its own counts as missing. To mark an image as decorative so it does not fail the check, give it an empty alt and also `role="presentation"` (or `role="none"`) or `aria-hidden="true"`. The easy way, from WordPress 7.1, is the Image block's **Mark as decorative** checkbox in the block settings: it saves an empty alt with `role="none"`. Without the checkbox, add the attributes in the block's **Edit as HTML** view. The Site Auditor counts images the same way, and copying AI alt text into your posts leaves decorative images alone.

## Links

| Check | Passes when | Warning / fail | How to fix |
|---|---|---|---|
| No broken links (8) | No link in the post returned an error when last checked. | Fail if any link returns a 4xx or 5xx error. Info if broken link detection is off. | Fix or remove the links listed in the [Links tab](09-links-tab.md). |
| Not orphaned (5) | Another published post links to this page. | Warning if none does. Info for posts less than 30 days old. | Link to this page from related content. |

## Related

- [How the SEO score works](04-seo-score.md)
- [Fix failing checks with AI Optimize](../ai-tools/02-optimize-a-post.md)
- [Customise SEO checks](../developers/06-audit-hooks.md)
