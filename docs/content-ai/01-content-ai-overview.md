---
title: Content AI overview
slug: content-ai-overview
category: content-ai
category_title: Content AI
tags: [content-ai, ai, credits]
order: 1
excerpt: What Content AI writes, where you find it in WordPress, what you need to use it, and how quality, voice, language and credits work.
plan: statute-cloud
screenshots: [content-ai--content-ai-writing-tools--01-write-tab.png]
updated: 2026-11-24
---

Content AI writes new text for you inside WordPress: a sentence rewritten, a product description, a social post, or a whole researched article. Text streams in as it is written, and nothing changes in your post until you choose to use it.

![The Write tab on the AI page, with the writing tools by category](../_media/content-ai--content-ai-writing-tools--01-write-tab.png)

## What you can do

| Feature | What it does | Where you find it |
|---|---|---|
| [Inline commands](02-content-ai-inline-commands.md) | Improve, shorten, expand, translate and more, on text you select | The **Content AI** button in the block editor toolbar and the classic editor toolbar |
| [Writing tools](03-content-ai-writing-tools.md) | 45 single-purpose tools: introductions, product descriptions, social posts, emails and more | **Statute SEO > AI > Write**; the SEO drawer's **Write** tab |
| [Custom templates](04-content-ai-custom-templates.md) | Your own writing tools, with your form and instructions | **Statute SEO > AI > Templates** |
| [Article wizard](05-content-ai-article-wizard.md) | From a keyword to a researched, SEO-ready draft | **Posts > Add new with AI**; the **Write** tab; **Statute SEO > AI** |
| [Chat](06-content-ai-chat.md) | Ask about the post you are editing and use the replies | The SEO drawer's **Chat** tab |
| [Voice profiles](07-content-ai-voice-profiles.md) | Tell the AI how to write for your site | **Statute SEO > AI > Voices** |
| [AI images](08-content-ai-images.md) | Featured and section images, added to the Media Library | The media window's **Generate with AI** tab; the **Write** tab; the article wizard |
| [History](09-content-ai-history.md) | Everything the AI wrote, kept on your site | **Statute SEO > AI > History**; the **Write** tab |
| [WooCommerce product copy](10-content-ai-woocommerce.md) | Write, improve and shorten product descriptions | The product edit screen |
| [Elementor](11-elementor.md) | Commands on Text Editor and Heading widgets, and the wizard | The Elementor editor |

## What you need

- **A site connected to Statute Cloud**, with credits. See [Connect your site to Statute Cloud](../statute-cloud-and-credits/02-connect-statute-cloud.md).
- **The Content AI writer module.** It is on unless you switched it off in **Statute SEO > Modules**. With it off, the Write and Chat tabs, the editor buttons and the product bars are gone; your history, voice profiles and custom templates are kept.
- **The Content Optimizer permission** to write. Administrators, editors and authors have it by default. Voice profiles and custom templates need **Manage AI templates** (administrators by default). See [Control who can use Statute SEO](../settings-and-tools/05-role-manager.md).

## Quality, voice and language

Each run has a few choices:

- **Quality**: **Standard (fast)** is quick and cheap and is the default. **Premium (best quality)** uses a stronger model and costs more per word. Premium needs the Solo plan or higher.
- **Voice**: the voice profile to write in. It starts on your default profile. See [Set up voice profiles](07-content-ai-voice-profiles.md).
- **Language**: Content AI writes in the language of your post or site. The article wizard lets you pick another of 30 languages for the run, and the Translate command has its own language picker.

## What it costs

Writing is paid for in credits by the words the AI writes, so a short rewrite costs less than a long article. Before a run you see an estimate, such as "Estimated cost: 1 credit"; afterwards you see the credits it used, such as "1 credit used". Statute Cloud charges only for the words it actually wrote.

| Item | Credits (when this page was written) | Needs plan |
|---|---|---|
| Standard quality | 1 per 1,000 words written, plus 1 per 20,000 words sent; at least 1 per run | |
| Premium quality | 1 per 250 words written, plus 1 per 8,000 words sent; at least 1 per run | Solo |
| Live search research (article wizard) | 1 per article | Solo |
| AI image | 2 per image generated | |
| Learn from my posts | 3 | |

See [What each AI action costs](../statute-cloud-and-credits/04-what-each-action-costs.md) for the full price list.

## If the live stream does not work

Text normally streams straight from Statute Cloud into your browser. If that connection fails, Content AI tries once more, then offers **Run in the background** in the writing tools, inline commands and product bars: "The live stream did not work. You can run this in the background instead; the result will be in your history." The result shows in the panel when it arrives and is saved to your history. If the stream breaks after some text, you keep the text written so far and pay only for those words.

## Your content stays on your site

What you asked and what the AI wrote are saved in your own WordPress database, in the [history](09-content-ai-history.md). Statute Cloud keeps no copy of your prompts or the text it wrote after the run.

## Related

- [AI tools at a glance](../ai-tools/16-ai-tools-overview.md)
- [What each AI action costs](../statute-cloud-and-credits/04-what-each-action-costs.md)
- [AI error messages and what to do](../troubleshooting/05-ai-error-messages.md)
