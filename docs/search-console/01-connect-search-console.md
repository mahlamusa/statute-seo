---
title: Connect Google Search Console
slug: connect-search-console
category: search-console
category_title: Search Console
tags: [search-console, setup]
order: 1
excerpt: Link your Google Search Console property to Statute SEO to see clicks, impressions, top queries and index coverage inside WordPress. Needs a Statute Cloud connection, but no credits.
plan: statute-cloud
screenshots: [search-console--connect-search-console--01-not-connected.png, search-console--connect-search-console--02-choose-property.png]
updated: 2026-11-16
---

Google Search Console shows how your site performs in Google Search: which searches show your pages, how often people click, and which pages Google has indexed. Statute SEO can show this data on its **Search Console** page, so you do not have to switch between tools.

## Before you start

- **Your site must be connected to Statute Cloud.** Search Console data goes through Statute Cloud, which holds the Google connection on your behalf. Any Statute Cloud plan works, including the free one, and viewing Search Console data costs no credits. See [Connect your site to Statute Cloud](../statute-cloud-and-credits/02-connect-statute-cloud.md).
- **You need a Search Console property for this site**, and the Google account you connect must have access to it. A Domain property (`example.com`) or a URL-prefix property (`https://example.com/`) both work. If you do not have one yet, connect anyway: the page walks you through adding your site, see [Add this site to Search Console](#add-this-site-to-search-console).
- You need to be a WordPress administrator.

## Connect

1. Go to **Statute SEO > Search Console**.
2. Click **Connect Google Search Console**.

   ![The Search Console page before Google is connected](../_media/search-console--connect-search-console--01-not-connected.png)

3. Google opens. Choose the Google account that has access to your Search Console property, and allow the access Statute SEO asks for:
   - **View Search Console data for your verified sites.** This is read-only: Statute SEO can view your Search Console data but cannot change your property.
   - **Your email address**, so the page can show which Google account is connected.
4. You return to the **Search Console** page, which now shows a green **Connected** label and the Google account's email address.
5. If one of your properties covers this site, Statute SEO selects the first one Google lists and your data appears. If not, the page asks you to **Choose a property to monitor**:
   1. Open the list and pick the property for this site. You can type to search. Each property shows its address, whether it is a **Domain property** or a **URL prefix**, your permission and, on the right, **Covers this site** or **Another site**. A property for another site cannot be chosen.
   2. Click **Confirm**.

   ![Choose a property to monitor, with the property list, Refresh list and the steps to add this site to Search Console](../_media/search-console--connect-search-console--02-choose-property.png)

The first load can take a few seconds while Statute Cloud fetches your data from Google. After that, data is cached on your site and refreshed every day in the background.

If your site is not connected to Statute Cloud yet, the page shows **Statute Cloud connection required** and **Connect Statute Cloud first** instead. Click **Connect Statute Cloud**, finish connecting, then come back to this page.

## Add this site to Search Console

If none of your properties covers this site, the page opens **None of your properties covers this site. Add it to Search Console**. When your site is in the list, the same steps are under **Not in the list? Add this site to Search Console**.

1. Click **Copy address**, then **Open Search Console**. Add a **URL prefix** property and paste the address.
2. Under **Other verification methods**, choose **HTML tag**. Copy the tag Google shows, paste it into the box on the Statute SEO page and click **Save code**. Statute SEO keeps only the code and adds the tag to your homepage. The same code is under **Statute SEO > Settings > General > Google verification**.
3. Click **Verify** in Search Console, then **Refresh list** in Statute SEO. The new property appears, and you can choose it.

**Refresh list** asks Google for your properties again at any time, for example after you add a property or are given access to one.

Google has to reach your site to verify it, so a local or test address such as `localhost`, `.local` or `.test` cannot be added. On such a site the panel says "Google cannot reach this address, so it cannot be added to Search Console." Connect Search Console from the live site instead.

## Change the property

The page shows **Showing data for** with the property in use. There is no button to switch it yet:

- If Statute Cloud no longer has a property for this site, for example because you lost access to it in Search Console, the page shows the property list again with "Statute Cloud has no Search Console property for this site, so the dashboard is paused until you choose one." Pick the right property and click **Confirm**.
- To use another property while one is set, click **Disconnect**, then **Connect Google Search Console** again. If the list has more than one property for this site, Statute SEO chooses the first one Google lists again. To control which one is used, remove your access to the others in Search Console, or connect with a Google account that has only the property you want.

## Disconnect

1. Go to **Statute SEO > Search Console**.
2. Click **Disconnect** at the top of the page.
3. Confirm "Disconnect Google Search Console? All cached data will be cleared."

Statute Cloud removes its access to your Google account, and the Search Console data cached on your site is deleted. Your site stays connected to Statute Cloud. You can also remove the access from your Google account settings at any time.

## Troubleshooting

- **"This property does not cover this site's address."** The property you chose is for a different domain, or for `http://` when your site uses `https://` (or `www` when your site does not). Choose a property that matches your site address, or add a Domain property in Search Console, which covers every version of the address.
- **"Statute Cloud cannot use that property for this site. Check that your Google account has access to it."** The Google account you connected is not an owner or user of that property. Add it in Search Console under **Settings > Users and permissions**, or disconnect and connect with the right account.
- **The property list is empty.** The Google account you connected has no Search Console properties. Add this site with the steps in [Add this site to Search Console](#add-this-site-to-search-console), or disconnect and connect again with the account that owns your property.
- **"Google Search Console did not connect. Connect again."** The connection did not finish for a reason Statute SEO cannot name, for example Google did not share the account email. Click **Connect Google Search Console** again and allow both permissions. If it keeps happening, contact support.
- **Clicking Connect Google Search Console shows "Statute Cloud returned an error."** Statute Cloud cannot start the Google sign-in at the moment. Try again later, and contact support if it keeps happening. Nothing on your site needs changing.
- **"Google Search Console did not connect: Google took too long to answer."** Google was slow while Statute Cloud listed your properties. Click **Connect Google Search Console** again.
- **You are back on the page and it still says Connect Google Search Console.** The connection did not finish, for example because you closed the Google window or declined access. A "Something went wrong" box at the top of the page says why, such as "Google Search Console did not connect: access was not allowed on the Google screen. Connect again and allow access." Click **Connect Google Search Console** again.
- **"Google Search Console did not connect: permission to view your Search Console data was not given on the Google screen."** Google lets you untick each permission it asks for. Statute SEO cannot work without viewing your Search Console data. Click **Connect Google Search Console** again and leave that permission ticked.
- **"Something went wrong" with a Statute Cloud message.** Statute Cloud may be unreachable for a moment. Click **Retry**. If your site address changed since you connected Statute Cloud, see [Your site moved or changed address](../statute-cloud-and-credits/07-site-moved.md).

## Related

- [Read your Search Console data](02-search-console-reports.md)
- [Check which pages Google has indexed](03-index-coverage.md)
- [What is Statute Cloud?](../statute-cloud-and-credits/01-what-is-statute-cloud.md)
- [Submit your sitemap to search engines](../sitemaps-and-indexing/03-submit-sitemap.md)
