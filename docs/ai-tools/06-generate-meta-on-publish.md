---
title: Fill missing meta automatically on publish
slug: generate-meta-on-publish
category: ai-tools
category_title: AI tools
tags: [ai, titles, meta-description]
order: 6
excerpt: Have Statute Cloud write an SEO title and meta description whenever a post is published without them.
plan: statute-cloud
screenshots: [ai-tools--generate-meta-on-publish--01-preference.png]
updated: 2026-11-17
---

If you or your writers often publish without filling in the SEO title or meta description, Statute SEO can ask Statute Cloud for them automatically.

## Turn it on

1. Go to **Statute SEO > AI**.
2. In **AI settings**, switch on **Generate a missing title and description on publish**.
3. Click **Save settings**.

![The Generate a missing title and description on publish setting](../_media/ai-tools--generate-meta-on-publish--01-preference.png)

It is off by default.

## When it runs

- When a post is **published**, including scheduled posts when their time comes. Updating a post that is already published does not run it.
- Only for post types you optimise (**Statute SEO > Settings > Optimization**).
- Only while the site is connected to Statute Cloud.
- Only for fields that are still empty. A title or description you saved with the post is kept.

It runs in the background, as the user who published the post (for scheduled posts, the post's author).

## Cost

Each post uses the same credits as title and description suggestions: **1 credit per post**.

## Review or auto-apply

What happens to the suggestions depends on **Apply bulk titles and descriptions without review** (also in AI settings):

- **Off** (default): suggestions wait for you in **Statute SEO > AI > Bulk titles and descriptions**, under **Waiting for review**.
- **On**: the empty fields are filled straight away.

## Related

- [Choose your AI settings](01-ai-settings.md)
- [Write titles and descriptions in bulk](05-bulk-titles-and-descriptions.md)
- [Choose which post types to optimise](../settings-and-tools/02-choose-post-types.md)
