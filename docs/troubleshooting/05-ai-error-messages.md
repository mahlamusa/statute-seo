---
title: AI error messages and what to do
slug: ai-error-messages
category: troubleshooting
category_title: Troubleshooting
tags: [ai, credits, troubleshooting]
order: 5
excerpt: Every message Statute SEO shows when an AI tool, Content AI or Statute Cloud cannot run, what it means and how to fix it.
plan: statute-cloud
screenshots: []
updated: 2026-11-16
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
Some tools need the Solo plan or higher: content brief, internal link suggestions, cloud audit, live keyword data, rank tracking, and Content AI's Premium quality and live search research. Upgrade from the dialog or the Hub.

**"The Premium tier needs the Solo plan or higher."**
Shown under a Content AI quality picker when you pick **Premium (best quality)** on a lower plan. Switch to **Standard (fast)**, or upgrade.

## Availability messages

**"Statute Cloud is unreachable right now. Try again in a few minutes."** or **"Statute Cloud unreachable — retry … Check status at status.statuteseo.com."**
Your site could not reach Statute Cloud, so it holds back AI requests for a short while before trying again. Wait a little, try again, and check the status page. If only your site is affected, ask your host whether outgoing HTTPS requests from the server are blocked.

When you click an AI button while Statute Cloud is marked unreachable, the button checks Statute Cloud again first. After a short outage the action runs, without reloading the page. If Statute Cloud is still unreachable, the **Statute Cloud is unavailable** dialog opens. Click **Try again** to check again: the dialog closes once Statute Cloud is back, and you can click the AI button again. If Statute Cloud answers but the site is not connected, or its address changed since it connected, the dialog shows how to connect instead. **Not now** closes the dialog.

**"The site stopped the request before it finished. Try again."**
Your own site ended the request before it could answer, for example because the host stops requests that run too long, or because a PHP error stopped it with a critical error. Try again. If it keeps happening, check the PHP error log or ask your host.

**"Statute Cloud is taking longer than usual. Try again in a few minutes."**
The request timed out. Try again later. See [An AI result is taking a long time](06-ai-results-slow.md).

**"Please update Statute SEO to use the latest Statute Cloud features."**
Your copy of Statute SEO is too old for Statute Cloud. Update the plugin under **Dashboard > Updates**.

## Content AI messages

**"… is not available on Statute Cloud yet."**
Your Statute Cloud does not offer that Content AI feature yet. You may see, for example:

- "Inline commands are not available on Statute Cloud yet. Try again later."
- "The built-in writing tools are not available yet. Your custom templates still work."
- "Learn from my posts is not available on Statute Cloud yet. Fill in the profile yourself for now."
- "AI images are not available on Statute Cloud yet."
- "The cost of writing is not available yet." The run still works; only the estimate is missing.

Nothing was charged. Try again later.

**"Live search research … You can write the article from your brief without it."**
The article wizard could not research the keyword, so it skips research and carries on from your brief. The first part of the message says why: research is not available on Statute Cloud yet, it needs the Solo plan or higher, the search found no pages for the keyword, or it could not be finished. When it failed, **Try the research again** runs it again.

**"The live stream did not work. You can run this in the background instead; the result will be in your history."**
Content AI streams text straight from Statute Cloud to your browser. Something between them (a firewall, a proxy, a browser extension or a network drop) stopped the stream, even after one automatic retry. Click **Run in the background**: Statute Cloud writes the text as a background job, the result shows in the panel when it arrives ("Writing in the background. This can take a minute.") and is saved to your history. If it keeps happening on one network, ask whoever runs it to allow connections to api.statuteseo.com. The chat has no background option; send the message again.

**"Could not reach Statute Cloud.", "The connection to Statute Cloud broke." or "The stream ended early."**
The stream stopped. If some text was written, you keep it and pay only for those words. Use **Try again**, or **Run in the background** when it is offered.

**"Statute Cloud took too long to answer. Try again in a moment."**
Starting the run timed out. Try again; **Run in the background** is offered too.

**"… Try again in N seconds." or "… Try again in N minutes."**
Too many runs were started on your site in a short time. Wait as long as it says.

**"The text could not be put into the post. The part you selected may have been removed."**
You edited or deleted the selected text while the AI was writing, so it was not replaced. Run the command again on the new text.

**"This post is not a draft, so the wizard does not save it."** or **"Someone else is editing this post, so the draft was not saved."**
The article wizard only writes into drafts, and not while another user holds the post. Choose **Open in a new draft**, or wait until the other user has finished.

### Image messages

- **"The image took too long to make. Try again. No credits were charged."** The image model did not finish in time. Try again.
- **"Statute Cloud took too long to answer. Try again in a moment."** Statute Cloud did not answer the image request in time. Try again.
- **"The site stopped the request before the image was ready. Try again."** Your site ended the request while it was waiting for the image, usually because the host stops requests that run too long. Try again; if it keeps happening, ask your host to let requests run for at least two minutes.

For the other image messages, see [Create images with AI](../content-ai/08-content-ai-images.md).

## Social image messages

Social images are free, so none of these cost credits. Only **Make a background image** is charged, and its errors that say "No credits were charged." were not.

**"Social images cannot show this title yet: right-to-left scripts such as Arabic and Hebrew, and Chinese, Japanese, Korean, Indic and Thai text are not supported. …"**
The title is in a script social images cannot set yet. Use the featured image or an image of your own as the Facebook and Twitter image instead, in the drawer's **Social** tab.

**"The title has only emoji or symbols, which a social image cannot show. Add words to the title and try again."**
Emoji are left out of social images, so a title with nothing else is empty. Add words to the title, save the post and create the image again.

**"Statute Cloud is still making other social images for your sites. Try again in a minute."**
Your organisation has too many social images waiting to be made at once. Wait a minute and try again.

**"Your sites made the most social images allowed in a day. Try again tomorrow."**
Social images are free but limited per day for each Statute Cloud organisation. Try again the next day.

**"Statute Cloud could not fetch the background image or the logo. They must be publicly reachable from the internet, which a local or private site is not. Choose the plain background or try again later."**
Statute Cloud downloads the background image and the logo from your site. A site on your own computer, behind a login or on a private network cannot be reached, and Statute Cloud refuses addresses it considers unsafe. Choose **Plain branded background**, set **Logo** to **No logo**, or try again once the site is public.

**"Statute Cloud could not read the background image or the logo. Use a JPEG, PNG, WebP or GIF image."**
The file is not an image Statute Cloud can read. Choose another image.

**"The background image is too large for a social image. Use an image of at most 2560 pixels and 10 MB."**
Statute SEO sends a smaller size of the image when WordPress has one. Upload a smaller image, or choose the plain background.

**"Statute Cloud could not make the social image. Try again in a moment."** or **"No social image arrived from Statute Cloud. Create it again."**
The render failed or its result never arrived. Click **Create social image** again.

**"The preview could not be saved into the Media Library; it may no longer be available. Create the social image again."**
Previews are kept on Statute Cloud for a limited time. Create the image again, then click **Use this image**.

**"Give the post a title and save it before creating a social image."**
Social images use the saved title. Add a title and save the post first.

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
- [Content AI overview](../content-ai/01-content-ai-overview.md)
