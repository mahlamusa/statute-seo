---
title: Sync your site with the Hub
slug: sync-with-the-hub
category: statute-cloud-and-credits
category_title: Statute Cloud and credits
tags: [dashboard, setup]
order: 8
excerpt: Once you turn on the Hub sync, a connected site sends a short SEO health summary to the Hub once a day. Use the Sync button to send it now.
plan: statute-cloud
screenshots: [statute-cloud-and-credits--sync-with-the-hub--01-top-bar.png]
updated: 2026-11-26
---

When your site is connected to Statute Cloud and the Hub sync is on, the Hub shows a summary of its SEO health next to your other sites. Statute SEO sends that summary once a day in the background, and you can also send it straight away. The Hub sync is off until you turn it on, and the Connect button says so before you connect.

## Sync now

1. Open any Statute SEO page.
2. Click **Sync** in the top bar.

![The Sync button in the Statute SEO top bar](../_media/statute-cloud-and-credits--sync-with-the-hub--01-top-bar.png)

You see "Synced to Statute Cloud." when it worked, or "Sync failed." if it didn't. **Sync** is greyed out until the site is connected.

## What is sent

The daily summary contains only counts, no content:

| Field | Meaning |
|---|---|
| SEO score | Average SEO score of your scored content |
| Missing meta | Number of posts without a meta description |
| Low score | Number of posts with a low SEO score |
| Posts audited | Number of posts with an SEO audit |
| Broken links | Number of broken links found |

It also includes your WordPress and Statute SEO versions. The request is signed so the Hub knows it came from your site.

Developers can add extra fields with the `statute_seo_hub_telemetry` filter (see [Multilingual, Cloud, jobs, email and admin hooks](../developers/07-integration-hooks.md)).

## Turn the Hub sync on or off

The Hub sync is off until you turn it on, even on a connected site.

1. Go to **Statute SEO > AI**. If you see tabs, stay on **Overview**.
2. Scroll to **Hub sync**.
3. Switch on **Send daily site stats to the Hub**, or switch it off to stop the sync.
4. Click **Save settings**. You see "Settings saved."

While it is off, the site sends nothing to the Hub, and **Sync** says "Hub sync is off. Turn on Send daily site stats to the Hub on the AI page to sync."

## The daily job

The daily send runs as a scheduled background job. You can see it in **Statute SEO > Status & Tools > Scheduled Actions**.

## Related

- [What is Statute Cloud?](01-what-is-statute-cloud.md)
- [Check logs and background jobs](../settings-and-tools/07-logs-and-scheduled-actions.md)
