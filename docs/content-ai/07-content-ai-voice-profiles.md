---
title: Set up voice profiles
slug: content-ai-voice-profiles
category: content-ai
category_title: Content AI
tags: [content-ai, ai, settings]
order: 7
excerpt: Create voice profiles that tell the AI how to write for your site, draft one from your own posts with Learn from my posts, and pick the default.
plan: statute-cloud
screenshots: [content-ai--content-ai-voice-profiles--01-profile-form.png, content-ai--content-ai-voice-profiles--02-learn-from-my-posts.png]
updated: 2026-11-23
---

A voice profile is a named set of instructions for the AI: the tone, who you write for, your style notes, words to use and words to avoid. Content AI and the other AI tools read it, so what they write sounds like your site.

Until you create a profile, the AI writes in a professional tone.

## Who can manage voice profiles

Voice profiles are on **Statute SEO > AI**, on the **Voices** tab. Administrators can manage them. Other users need the **Manage AI templates** permission to see the Voices tab, and to open the AI page they need the **Settings** permission or the **Content Optimizer** permission. The Voices tab shows whether the **Content AI writer** module is on or off. See [Control who can use Statute SEO](../settings-and-tools/05-role-manager.md).

The Voices tab also shows when the site is not connected to Statute Cloud, because profiles are stored on your site. **Learn from my posts** needs a connection.

## Create a profile

1. Go to **Statute SEO > AI** and open the **Voices** tab.
2. Click **Add profile**.
3. Fill in the fields. Separate **Words to use** and **Words to avoid** with commas.
4. Turn on **Default profile** if this profile should be the default.
5. Click **Save profile**. You see "Voice profile saved."

![The voice profile form with a name, tone, audience, style notes and words to use and avoid](../_media/content-ai--content-ai-voice-profiles--01-profile-form.png)

| Field | Limit | What it does |
|---|---|---|
| **Name** | 80 characters | How the profile appears in the voice picker. |
| **Tone** | 32 characters | No tone, Professional, Conversational, Casual or Academic, or pick **Custom…** and type your own, such as "Dry-witted but warm". Letters, digits, spaces, hyphens and underscores only. |
| **Audience** | 300 characters | Who the content is for, for example "small-business owners researching invoicing tools". |
| **Style notes** | 500 characters | Style guidance, for example "Direct and technical. Lead with the benefit, never with adjectives." |
| **Words to use** | Up to 10, each up to 100 characters | Terms the AI should use when relevant, such as brand or product names. |
| **Words to avoid** | Up to 20, each up to 100 characters | Terms the AI must not use, such as competitor names. |
| **Reading level** | Simple, General, Expert | Lower levels use shorter sentences and simpler words. |
| **Writing sample** | Up to 1,500 words | A piece of your own writing for the AI to match. The word count under the box shows how much you used. |

You can have up to 20 profiles, for example one for the brand and one for a casual blog. The tab shows how many you have used; **Add profile** and **Learn from my posts** are greyed out at 20.

## Edit, delete or change the default

- **Edit** next to a profile opens it in the form.
- **Make default** makes it the default profile.
- **Delete** asks you to confirm first.

Exactly one profile is the default. The first profile you create becomes the default, and if you delete the default, the first profile left takes its place.

## Learn from my posts

Let Statute Cloud draft a profile from posts you already published.

1. On the **Voices** tab, click **Learn from my posts**.
2. Pick 3 to 5 published posts that sound like you. Search to find older posts. **Remove** takes a post off the list.
3. Click **Draft a profile**. The panel says "Reading your posts and drafting a profile…" while it works; **Stop** cancels.
4. The draft opens in the profile form with the tone, audience, style notes, words to use, words to avoid and reading level filled in. Check every field, give the profile a name and click **Save profile**. Nothing is saved until you do.

![Learn from my posts with three posts picked](../_media/content-ai--content-ai-voice-profiles--02-learn-from-my-posts.png)

Good to know:

- Learning costs a fixed number of credits (3 when this page was written); the panel shows the current price.
- It needs the **Content AI writer** module (on unless you switched it off in **Statute SEO > Modules**). A role other than administrator needs both the **Manage AI templates** and **Content Optimizer** permissions.
- Only published posts that are not password protected can be picked. Statute Cloud reads at most the first 1,500 words of each and keeps nothing from them after the run.
- If you have a profile open in the form, Statute SEO asks before it replaces it with the draft.
- If the site is not connected, the button opens the Connect dialog.

## Which tools use which voice

- **Content AI** (inline commands, writing tools, custom templates, the article wizard and chat) has a **Voice** picker on every run. It starts on the default profile. The profile you pick sends all its fields, including the reading level and the writing sample, up to 4,000 characters in all, so a long writing sample is shortened. Product copy on the WooCommerce product screen always uses the default profile.
- **The other AI tools** (AI optimize, titles and descriptions, keyword suggestions, readability, FAQ, content brief, keyword research, image alt text and internal links) always use the default profile. They send its tone, audience, style notes and words to use and avoid, but not the writing sample. Titles and descriptions for a single post, keyword suggestions and readability analysis also send its reading level; the other tools do not.

Language is not part of a voice profile. See [Content AI overview](01-content-ai-overview.md) for how the language is chosen.

## Tips

- Start with **Tone**, **Audience** and **Style notes**. They make the biggest difference.
- Put your brand and product names in **Words to use** so the AI spells them correctly.
- Changes apply to new runs only. Text the AI already wrote doesn't change.

## Related

- [Content AI overview](01-content-ai-overview.md)
- [Choose your AI settings](../ai-tools/01-ai-settings.md)
- [Create custom templates](04-content-ai-custom-templates.md)
