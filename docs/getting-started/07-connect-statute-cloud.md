---
title: Connect Statute Cloud and get free credits
slug: connect-statute-cloud-first-steps
category: getting-started
category_title: Getting started
tags: [setup, ai, credits]
order: 7
excerpt: Connect Statute SEO to Statute Cloud to use the AI tools, rank tracking and Search Console data. New accounts get free credits, and it takes about a minute.
plan: statute-cloud
screenshots: [getting-started--connect-statute-cloud--01-connected-ai-page.png, getting-started--connect-statute-cloud--02-dashboard-ai-card.png]
updated: 2026-11-24
---

Statute SEO works on its own: titles, descriptions, the SEO score, sitemaps, schema, redirects and the site audit are all free and run on your site. **Statute Cloud** is the optional service behind the extras:

- the AI tools (fix failing checks, write titles and descriptions, alt text, FAQs, content briefs, internal link suggestions and more),
- rank tracking for your keywords,
- Google Search Console data inside WordPress.

Statute Cloud runs on credits. Each AI button shows its cost in credits before it runs, and new Statute Cloud accounts get free bonus credits once, so you can try the tools before paying anything. Your account, credits and plan are managed in the **Hub**, the Statute Cloud dashboard.

This is the short version. For every detail, including error messages, read [Connect your site to Statute Cloud](../statute-cloud-and-credits/02-connect-statute-cloud.md) in the Statute Cloud section.

## Before you start

- You must be a WordPress administrator. Other users see "Ask a site administrator to connect Statute Cloud."
- Use the site's real, public address. If you later move the site to a new domain, switch to https or clone it, you will need to reconnect.
- Keep pretty permalinks on (**Settings > Permalinks**, anything except **Plain**). Statute Cloud sends results back to your site through the WordPress REST API.

## Connect

1. Go to **Statute SEO > AI**. A site that is not connected shows **Connect Statute Cloud for free**, a list of what you can do with AI, the 100 free credits new accounts get and a **See pricing** link. Credit prices show once the site is connected: Statute SEO asks Statute Cloud for nothing before that.
2. Click **Connect Statute Cloud**. Your browser goes to Statute Cloud.
3. Log in to the Hub, or create an account if you don't have one.
4. Statute Cloud asks you to approve the connection. It shows the site being connected, so check the address is right.
5. Under **Connect this site to:**, choose the organisation the site belongs to. If this is your first site, Statute Cloud creates an organisation for you; you can change the suggested **Organization name**.
6. Click **Connect site**.
7. While you approve, Statute Cloud checks with your site that the request really came from it, so nobody else can connect your address to their account. Then you return to the WordPress screen you started from, with the message "Connected to Statute Cloud."

To stop at any point, click **Cancel** on the Statute Cloud screen, or close the tab. Nothing is connected and nothing is charged.

You can start the same flow from other places too: the **Connect Statute Cloud** card on the last step of the setup wizard, the AI card on the Dashboard, and the **Connect Statute Cloud** dialog that opens when you click any AI button on a site that isn't connected yet.

## What you see once connected

**Statute SEO > AI** shows two cards at the top:

- **Credits**: your balance, your monthly allowance if you have a plan, when monthly credits renew, and **Top up** and **Upgrade plan** (or **Subscribe**) buttons that open the Hub.
- **Statute Cloud account**: the account email and plan, with **Reconnect** and **Disconnect**.

Below them are the AI tools, the cost of each action and your AI settings.

![The AI page on a connected site, with the Credits and Statute Cloud account cards](../_media/getting-started--connect-statute-cloud--01-connected-ai-page.png)

The Dashboard also changes: a **Credits** card shows your balance, and the **Fix it with AI** card offers one-click jobs such as **Write missing descriptions** and **Optimize low-score posts**, each with its cost.

![The Credits and Fix it with AI cards on the Dashboard of a connected site](../_media/getting-started--connect-statute-cloud--02-dashboard-ai-card.png)

The **Sync** button in the top bar now works too. Your site sends a short daily summary (versions, overall score, posts missing meta, low-score posts, broken links, never content) to the Hub, and **Sync** sends it straight away. The Connect button says this before you connect. To stop it, switch off **Send daily site stats to the Hub** on the AI page; see [Sync your site with the Hub](../statute-cloud-and-credits/08-sync-with-the-hub.md).

## If connecting fails

You return to WordPress with a message instead of "Connected to Statute Cloud.":

| Message | What to do |
|---|---|
| Statute Cloud did not connect: the connection request expired or was already used. Connect again. | You took longer than an hour, or used the browser's back button. Click **Connect Statute Cloud** again. |
| Statute Cloud did not connect: this site could not reach Statute Cloud to finish connecting. Try again in a few minutes. | Your server could not reach Statute Cloud. Wait and try again; if it keeps happening, ask your host whether outgoing HTTPS requests are blocked. |
| Statute Cloud did not connect: Statute Cloud did not accept the connection. Connect again. | Start again from **Connect Statute Cloud**. |
| Could not start the Statute Cloud connection. | The first step failed inside WordPress. Reload the page and try again. |

If a security plugin blocks the WordPress REST API for visitors who are not logged in, allow Statute SEO's `statute-seo/v1/cloud-callback` route. Statute Cloud uses it to check the connection and to deliver AI results.

## Related

- [What is Statute Cloud?](../statute-cloud-and-credits/01-what-is-statute-cloud.md)
- [Credits and plans](../statute-cloud-and-credits/03-credits-and-plans.md)
- [What each AI action costs](../statute-cloud-and-credits/04-what-each-action-costs.md)
- [Disconnect or reconnect Statute Cloud](../statute-cloud-and-credits/06-disconnect-or-reconnect.md)
- [Connect Google Search Console](../search-console/01-connect-search-console.md)
