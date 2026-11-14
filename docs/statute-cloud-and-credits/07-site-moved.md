---
title: "\"This site's address changed\": reconnect after a move"
slug: site-moved
category: statute-cloud-and-credits
category_title: Statute Cloud and credits
tags: [troubleshooting, ai]
order: 7
excerpt: Why AI tools stop after a domain change, an https or www switch, a cloned database or a permalink change, and how to fix it by reconnecting.
plan: statute-cloud
screenshots: []
updated: 2026-11-14
---

After some changes to your site, AI buttons stop and show:

> This site's address or permalink settings changed since it was connected to Statute Cloud. Reconnect to keep using AI.

## Why it happens

Statute Cloud sends AI results back to the address your site had when it connected. If that address changes, results would go to the old address and the credits spent on them would be lost. So Statute SEO stops sending new jobs until you reconnect.

Any of these counts as a move:

- You moved the site to a new domain.
- You switched from `http` to `https`.
- You added or removed `www`.
- You copied the database to another site (for example a staging copy).
- You set **Settings > Permalinks** to **Plain**, or something renamed the REST API prefix (`/wp-json/`). Results are delivered through the REST API, so its address must stay the same.

## Fix it

1. Go to **Statute SEO > AI**.
2. Click **Reconnect** in the **Statute Cloud account** card.
3. Sign in to the Hub and approve.

The site is registered again at its current address and AI tools work again.

If you set Permalinks to Plain, switch them back to any other option, or reconnect so Statute Cloud learns the new callback address.

## Staging copies

A staging copy of a connected site will show this message because its address differs. Either reconnect the staging copy to its own place in your Hub account, or use AI tools on the live site only.

## Related

- [Disconnect or reconnect Statute Cloud](06-disconnect-or-reconnect.md)
- [AI error messages and what to do](../troubleshooting/05-ai-error-messages.md)
