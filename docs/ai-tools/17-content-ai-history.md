---
title: Find what the AI wrote in your history
slug: content-ai-history
category: ai-tools
category_title: AI tools
tags: [ai, history, privacy]
order: 17
excerpt: Every Content AI run is saved on your site. Find, read and copy earlier text on the History tab or in the editor, choose how long it is kept, and export or erase it for a user.
plan: statute-cloud
screenshots: []
updated: 2026-11-14
---

Every time Content AI writes for you, the run is saved to your history: what you asked, the text the AI wrote, the post it was for, the voice, language and quality, the words and credits, and whether it finished, was stopped or failed. Runs that you started in the background are saved when their result arrives.

The history is stored on your own site, in your WordPress database. Statute Cloud keeps no copy of what you asked or what the AI wrote.

## Who sees what

- Each user sees the runs they started.
- Administrators (users who can manage the site's options) see everyone's runs and can filter by user.
- You need the **Content Optimizer** permission to use the history, the same permission that lets you write with AI. See [Control who can use Statute SEO](../settings-and-tools/05-role-manager.md).

## The History tab

1. Go to **Statute SEO > AI**.
2. Click the **History** tab. The tabs show once the site is connected to Statute Cloud.

The tab lists runs newest first, 20 a page, with the date, the tool, the start of the text, the post, the user (administrators only) and the credits. Use **Previous** and **Next** to move between pages.

To narrow the list:

| Filter | What it does |
|---|---|
| **Search** | Finds runs whose text contains the words you type. Press **Search** or Enter. |
| **Type** | Inline command, writing tool, custom template, article, chat, image or voice profile. |
| **Tool** | The writing tools you have used. |
| **User** | Administrators only: one user's runs. |
| **From** and **To** | Runs saved between two dates, both days included. Dates in the history and in these filters use your site's time zone (**Settings > General**). |
| **Post** | Click a post name in the list to see only the runs for that post. Click **Show all posts** to go back. |

Click **Clear filters** to see everything again.

The History tab shows when the **Content AI writer** module is on (see [Turn modules on and off](../modules/01-manage-modules.md)). The AI page itself needs the Statute SEO settings permission, so editors and authors find their history in the editor instead (below).

## Read, copy or open a run

Click **View** on a run to open it. You see:

- when it ran, who ran it, its status, quality, language, words and credits,
- what was asked (the fields you filled in),
- the full text the AI wrote,
- for an article, the sources it was researched from.

Click **Copy text** to copy the text without formatting, or **Open the post** to edit the post it was written for. The post link only shows when you can edit that post.

## History in the editor

In the post editor, the SEO drawer's **Write** tab shows **Written for this post** below the writing area: the runs saved for the post you are editing, newest first. Click **View** to read or copy one, and **Show older runs** to load more. The list refreshes when a new run is saved.

## How long runs are kept

Runs older than the retention setting are deleted once a day. The same setting applies to the chats in the SEO drawer's Chat tab: chat messages older than it are deleted, and a chat with no newer message is deleted with them.

1. Go to **Statute SEO > AI**.
2. On the **Overview** tab, scroll to **AI settings**.
3. Choose **Keep Content AI history**: 30 days, 90 days (the default), 180 days, 1 year or Forever.
4. Click **Save settings**.

A shorter setting deletes the older runs the next time the daily clean-up runs. Deleted runs cannot be brought back.

## Export or erase a user's history

The history is part of WordPress's personal data tools, so you can answer a privacy request for one user:

- **Tools > Export Personal Data** includes the user's Content AI runs (date, type, tool, post, what was asked, the text, status, language, voice, sources, words and credits).
- **Tools > Erase Personal Data** deletes all of the user's runs. It also cancels the user's background runs that are still waiting for their result, so nothing is saved for them afterwards.

## Related

- [Set your AI voice and settings](01-ai-preferences.md)
- [The AI page](../statute-cloud-and-credits/10-ai-tools-page.md)
- [AI tools at a glance](16-ai-tools-overview.md)
