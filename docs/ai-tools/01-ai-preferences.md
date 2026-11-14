---
title: Set your AI voice and settings
slug: ai-preferences
category: ai-tools
category_title: AI tools
tags: [ai, settings, voice]
order: 1
excerpt: Create voice profiles that tell the AI how to write for your site, pick the default one, and choose how bulk titles and descriptions are applied.
plan: statute-cloud
updated: 2026-11-14
---

Your AI tools write in the voice of your **default voice profile**. A voice profile is a named set of instructions: the tone, who you write for, your style notes, words to use and words to avoid. Title and description suggestions, keyword suggestions, readability analysis, FAQs, content briefs, image alt text and internal link suggestions all read the default profile, so their results sound like your site.

A site that has no voice profile yet gets a professional tone, with the language detected from the post.

## Voice profiles

Create up to 20 profiles, for example one for the brand and one for a casual blog. Exactly one is the default; the first profile you create becomes the default, and if you delete the default, the first profile left takes its place.

| Field | Limit | What it does |
|---|---|---|
| **Name** | 80 characters | How the profile appears in the voice picker. |
| **Tone** | 32 characters | The tone of the writing, for example Professional, Conversational, Casual, Academic, or your own such as "Dry-witted but warm". Letters, digits, spaces, hyphens and underscores only. |
| **Audience** | 300 characters | Who the content is for, for example "small-business owners researching invoicing tools". |
| **Style notes** | 500 characters | Style guidance, for example "Direct and technical. Lead with the benefit, never with adjectives." |
| **Words to use** | Up to 10, each up to 100 characters | Terms the AI should use when relevant, such as brand or product names. |
| **Words to avoid** | Up to 20, each up to 100 characters | Terms the AI must never use, such as competitor names. |
| **Reading level** | Simple, General, Expert | Lower levels use shorter sentences and simpler words. |
| **Writing sample** | Up to 1,500 words | A piece of your own writing for the AI to match. |

Voice profiles are managed on **Statute SEO > AI**, on the **Voices** tab. Administrators can manage them by default. To let another role do it, give that role the **Manage AI templates** permission in [Role Manager](../settings-and-tools/05-role-manager.md).

### Which tools use which voice

- The AI tools that already existed (titles and descriptions, keyword suggestions, readability, FAQ, content brief, image alt text, internal links) always use the default profile. They send the tone, audience, style notes and the words to use and avoid. They do not send the reading level or the writing sample.
- The writing features let you pick a profile for each run. The picker starts on the default profile, and the profile you pick sends its reading level and writing sample too.

Language is not part of a voice profile. The older tools detect the language of the post. Writing features use the post language and let you change it for a run.

## AI settings

The card on **Statute SEO > AI** holds the settings that are not about voice.

1. Go to **Statute SEO > AI**.
2. Scroll to **AI settings**.
3. Change the settings you want.
4. Click **Save settings**. You see "AI settings saved."

| Setting | Options | Default | What it does |
|---|---|---|---|
| **Creativity** | Conservative, Balanced, Creative, Experimental | Balanced | How varied the output is. Conservative stays close to your content; Experimental takes more chances. |
| **Suggestions per request** | 3 to 10 | 3 | How many title and description options each request returns. |
| **Output length** | Concise, Balanced, Detailed | Balanced | Short and punchy, a mix, or fuller copy. |
| **Allow emoji** | On / off | Off | Lets the AI use emoji in titles and descriptions. Most SEO advice avoids them. |
| **Apply bulk titles and descriptions without review** | On / off | Off | Empty fields are filled straight away by bulk runs and by publishing. Fields that already have a value always wait for your review. See [Write titles and descriptions in bulk](05-bulk-titles-and-descriptions.md). |
| **Generate a missing title and description on publish** | On / off | Off | Publishing a post without an SEO title or meta description asks Statute Cloud for them. See [Fill missing meta automatically on publish](06-generate-meta-on-publish.md). |

## Tips

- Start with **Tone**, **Audience** and **Style notes**. They make the biggest difference.
- Put your brand and product names in **Words to use** so suggestions use the correct spelling.
- Changes apply to new requests only. Results you already have don't change.

## Related

- [Generate a title and description with AI](04-ai-titles-and-descriptions.md)
- [The AI page](../statute-cloud-and-credits/10-ai-tools-page.md)
