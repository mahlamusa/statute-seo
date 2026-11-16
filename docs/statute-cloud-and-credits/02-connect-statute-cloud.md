---
title: Connect your site to Statute Cloud
slug: connect-statute-cloud
category: statute-cloud-and-credits
category_title: Statute Cloud and credits
tags: [setup, ai, credits]
order: 2
excerpt: Connect your WordPress site to Statute Cloud to use AI tools, rank tracking and Search Console data. New accounts get 100 free credits.
plan: statute-cloud
screenshots: [statute-cloud-and-credits--connect-statute-cloud--01-connected.png, statute-cloud-and-credits--connect-statute-cloud--02-not-connected.png]
updated: 2026-11-14
---

Connecting links your site to a Statute Cloud account so the AI buttons, rank tracking and Search Console data work. It takes a minute, and new accounts get **100 free credits** once.

You need to be a WordPress **administrator** to connect. Other users see "Ask a site administrator to connect Statute Cloud."

## Before you start

- Your site must be reachable from the internet. Statute Cloud checks that you own the site during connection and sends AI results back to your site's REST API. A site on `localhost` or behind a login wall cannot connect.
- Use the address your site will keep. If you later change domain, switch to `https`, or add or drop `www`, you will need to reconnect (see ["This site's address changed"](07-site-moved.md)).

## Connect

1. Go to **Statute SEO > AI**. While the site is not connected, the page shows **Connect Statute Cloud for free**, a list of what you can do with AI, the 100 free credits new accounts get and a **See pricing** link. Statute SEO asks Statute Cloud for nothing until you connect, so credit prices show once the site is connected.

   ![The AI page before connecting: Connect Statute Cloud for free, what you can do with AI, and the free credits for new accounts](../_media/statute-cloud-and-credits--connect-statute-cloud--02-not-connected.png)

2. Click **Connect Statute Cloud**.
3. Statute Cloud opens. Sign in to your Hub account, or create one.
4. Approve access for your site.
5. You return to WordPress. The AI page now shows your **Credits** and your **Statute Cloud account**.

![The AI page after connecting: credits and account card](../_media/statute-cloud-and-credits--connect-statute-cloud--01-connected.png)

You can start the same connection from other places too:

- **Statute SEO > Dashboard**, the **AI** card ("Connect Statute Cloud for free").
- The last step of the setup wizard (the optional Statute Cloud block).
- Any AI button in the SEO drawer or Posts list: when the site is not connected, the button opens a **Connect Statute Cloud** dialog instead of running.

## If connecting fails

You are sent back to WordPress with a message:

| Message | What to do |
|---|---|
| Statute Cloud did not connect: the connection request expired or was already used. Connect again. | Start again from the AI page. Don't reuse an old tab or the browser Back button. |
| Statute Cloud did not connect: this site could not reach Statute Cloud to finish connecting. Try again in a few minutes. | Your server could not reach Statute Cloud. Wait and retry; if it keeps happening, ask your host whether outgoing HTTPS requests are blocked. |
| Statute Cloud did not connect: Statute Cloud did not accept the connection. Connect again. | Start again. If it repeats, check that a security plugin or firewall is not blocking the REST API (`/wp-json/statute-seo/v1/`). |
| Statute Cloud is unreachable right now. Try again in a few minutes. | Statute Cloud is temporarily unavailable. Try again later. |

## Tips

- The connection is stored encrypted in your WordPress database. If your WordPress security keys (salts) are changed, the site is disconnected and you need to connect again.
- One Hub account can hold several sites. Credits belong to the account, not the site.

## Related

- [What is Statute Cloud?](01-what-is-statute-cloud.md)
- [Credits and plans](03-credits-and-plans.md)
- [Disconnect or reconnect Statute Cloud](06-disconnect-or-reconnect.md)
- [Connect Google Search Console](../search-console/01-connect-search-console.md)
