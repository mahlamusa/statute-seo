---
title: AI error messages and what to do
slug: ai-error-messages
category: troubleshooting
category_title: Troubleshooting
tags: [ai, credits, troubleshooting]
order: 5
excerpt: Every message Statute SEO shows when an AI tool or Statute Cloud cannot run, what it means and how to fix it.
plan: statute-cloud
screenshots: []
updated: 2026-11-14
---

Every AI feature in Statute SEO runs on Statute Cloud. When a request cannot run, Statute SEO shows one of the messages below. Find the message you see and follow the fix.

## Connection messages

**"Connect this site to Statute Cloud to use AI features."**
The site is not connected, or its connection has lapsed and could not be renewed. An administrator connects it from **Statute SEO > AI** (or the button in the message). Other users see "Ask a site administrator to connect Statute Cloud."

**"This site's address or permalink settings changed since it was connected to Statute Cloud. Reconnect to keep using AI."**
Statute Cloud only talks to the address the site had when it connected. This shows after a domain change, a switch from http to https or between www and non-www, a copy of the database on another site (staging or a clone), switching to **Plain** permalinks, or a renamed REST API prefix. Fix the setting if it was a mistake (for example, choose a permalink structure other than Plain under **Settings > Permalinks**); otherwise go to **Statute SEO > AI** and click **Reconnect**.

**"This site was removed from or paused in Statute Cloud. Reconnect it from the settings page."**
Someone removed or paused this site in the Hub. Reconnect it from **Statute SEO > AI**, or restore it in the Hub.

**"Your Statute Cloud organization is suspended…", "…was deleted…" or "…is locked…"**
AI features are paused on every site in your Statute Cloud organisation. Contact Statute Cloud support; the message shows the support email address when one is available.

### Messages while connecting

- **"Statute Cloud did not connect: the connection request expired or was already used. Connect again."** You took too long, or used the back button. Click Connect again.
- **"Statute Cloud did not connect: this site could not reach Statute Cloud to finish connecting. Try again in a few minutes."** Your server could not reach Statute Cloud. Try later; if it keeps happening, ask your host whether outgoing HTTPS requests are blocked.
- **"Statute Cloud did not connect: Statute Cloud did not accept the connection. Connect again."** Start the connection again from the beginning.

## Credit and plan messages

**"You do not have enough Statute Cloud credits for this. Top up or subscribe to continue."**
Your balance does not cover the action. Each AI button shows its cost in credits before you run it. Top up with a credit pack or subscribe from the dialog, or from **Statute SEO > AI > Credits**. The action was not charged.

**"Your Statute Cloud plan does not include this. Upgrade your plan to use it."**
Some tools need the Solo plan or higher: content brief, internal link suggestions, cloud audit, social image, live keyword data and rank tracking. Upgrade from the dialog or the Hub.

## Availability messages

**"Statute Cloud is unreachable right now. Try again in a few minutes."** or **"Statute Cloud unreachable — retry in 5 min. Check status at status.statuteseo.com."**
Your site could not reach Statute Cloud. Wait a few minutes and try again, and check the status page. If only your site is affected, ask your host whether outgoing HTTPS requests from the server are blocked.

**"Statute Cloud is taking longer than usual. Try again in a few minutes."**
The request timed out. Try again later. See [An AI result is taking a long time](06-ai-results-slow.md).

**"Please update Statute SEO to use the latest Statute Cloud features."**
Your copy of Statute SEO is too old for Statute Cloud. Update the plugin under **Dashboard > Updates**.

## Tool-specific messages

These say whether credits were used, so you can safely try again:

- "Keyword research failed on Statute Cloud. No credits were charged for this search. Try again in a few minutes."
- "Live keyword data is not available right now. No credits were charged for this search. Try the AI estimates instead."
- "The content brief failed on Statute Cloud. No credits were charged for this brief. Try again in a few minutes."
- "Live search results are not available right now. No credits were charged for this brief. Try again in a few minutes."
- "No search results came back for this keyword in this country. No credits were charged for this brief. Try a broader keyword or another country."
- "Authority data is not available right now. No credits were used. Try again later."

## Related

- [Connect your site to Statute Cloud](../statute-cloud-and-credits/02-connect-statute-cloud.md)
- [Top up or upgrade](../statute-cloud-and-credits/05-top-up-or-upgrade.md)
- [My site moved](../statute-cloud-and-credits/07-site-moved.md)
- [An AI result is taking a long time](06-ai-results-slow.md)
- [Rank tracking credits and keyword limits](../rank-tracking/03-rank-tracking-credits.md)
