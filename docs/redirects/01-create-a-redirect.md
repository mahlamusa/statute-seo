---
title: Create a redirect
slug: create-a-redirect
category: redirects
category_title: Redirects and 404s
tags: [redirects, modules]
order: 1
excerpt: Send visitors and search engines from an old address to a new one. Add, edit, switch off and delete redirects in Statute SEO > Redirections.
plan: free
screenshots: [redirects--create-a-redirect--01-list.png, redirects--create-a-redirect--02-add-modal.png, redirects--create-a-redirect--03-redirect-in-action.png, redirects--create-a-redirect--04-drawer-redirects.png]
updated: 2026-11-14
---

A redirect sends anyone who opens an old address to a new one. Use it when you move or rename a page, merge two posts, or remove something that has a better replacement. Search engines follow a permanent redirect and move the old page's ranking to the new address.

## Check Redirections is on

The **Redirections** module is on by default. If **Redirections** is missing from the **Statute SEO** menu, go to **Statute SEO > Modules** and switch on **Redirections**.

## Add a redirect

1. Go to **Statute SEO > Redirections**.
2. Click **Add Redirect**.
3. In **Source URL**, enter the old address as a path on your site, after the `/`, for example `old-page/`. Don't include your domain.
4. Choose a **Redirect type**. Use **301 Permanent** for a page that has moved for good. See [Which redirect type to use](02-redirect-types.md).
5. In **Target URL**, enter the new address: a path on your site such as `/new-page/`, or a full address such as `https://example.com/page`. 410 and 451 redirects have no target.
6. Leave **Active** on. An inactive redirect is saved but not used.
7. Optional: open **Advanced** and set a **Position**. Lower numbers run first; leave 0 for the default order.
8. Check the summary line at the bottom of the window (for example `301 /old-page/ → /new-page/`) and click **Create redirect**.

![The Add redirect window](../_media/redirects--create-a-redirect--02-add-modal.png)

The redirect works straight away.

## Add a redirect from the post editor

You can also point old addresses at a post while you edit it:

1. Open the SEO drawer for the post, page or product and click the **Advanced** tab.
2. Scroll to **Redirects — Send old URLs to this page**. It lists the redirects that already point to this page, or says "No redirects point to this page yet."
3. In **Old URL**, enter the old path, such as `/old-path/`.
4. Choose the **Redirect type**: **301 — Permanent** or **302 — Temporary**.
5. Click **Add redirect**.

![The Redirects card in the Advanced tab of the SEO drawer](../_media/redirects--create-a-redirect--04-drawer-redirects.png)

The redirect is saved straight away; you don't need to click **Save changes** in the drawer. Click **Delete** next to a redirect in the card to remove it. The card shows while the Redirections module is on, for users who can manage the site's options (administrators).

## How addresses are matched

Statute SEO matches the source exactly, with three relaxations:

- Upper and lower case are treated the same: `/Old-Page/` matches `/old-page/`.
- A trailing slash does not matter: `/old-page` and `/old-page/` match the same rule.
- The query string is ignored: `/old-page/?ref=email` also matches `/old-page/`. The visitor is sent to the target as entered.

There is no pattern or wildcard matching. Each old address needs its own redirect. Each source can only have one redirect; adding a second shows "A redirect with this source URL already exists."

## See the redirect in action

Open the old address in a private window. Your browser lands on the target. Developers can check the response with `curl -I`. Here, `/docs-demo-old/` redirects to the Support page; the `Location` header carries the target exactly as you entered it:

```
$ curl -I https://your-site.com/docs-demo-old/
HTTP/1.1 301 Moved Permanently
Location: /support/
X-Redirect-By: WordPress
```

Each time the redirect is used, its **Hits** count goes up and **Last Accessed** updates. `/Docs-Demo-Old?utm_source=newsletter` and `/docs-demo-old` count too, because case, the trailing slash and the query string are ignored.

![The redirect's row after three visits: code 301, 3 hits, last accessed just now](../_media/redirects--create-a-redirect--03-redirect-in-action.png)

## Manage your redirects

The **Redirections** page shows **Total Redirects**, **Active** and **Total Hits**, and a table with **Source URL**, **Target URL**, **Code**, **Hits**, **Last Accessed** and **Status**.

![The Redirections page](../_media/redirects--create-a-redirect--01-list.png)

- **Find a redirect:** type in **Search by URL…** and press Enter. Filter by status (**Active**, **Inactive**) or by code.
- **Switch one off or on:** use the toggle in the **Status** column.
- **See its hits:** click the **View Hits** (list) icon. See [See how often a redirect is used](04-redirect-hits.md).
- **Edit:** click the **Edit** (wand) icon, change the fields and click **Update redirect**.
- **Delete:** click the **Delete** (bin) icon and confirm "Delete this redirect?". This also deletes its hit log.
- **Many at once:** tick the rows, choose **Activate**, **Deactivate** or **Delete** under **Bulk action…**, and click **Apply**.

## Turn all redirects off for a while

Go to **Statute SEO > Settings > Redirections**, turn off **Enable redirections** and save. Your redirects are kept but not used until you turn it back on.

## Tips

- Redirect to the closest matching page, not to your homepage. Search engines treat many redirects to the homepage like missing pages.
- Avoid chains (A to B to C). Point old redirects straight at the final address.
- Statute SEO creates redirects for you when you change a post's slug. See [Automatic redirects](03-automatic-redirects.md).

## Related

- [Which redirect type to use](02-redirect-types.md)
- [Turn 404s into redirects](07-fix-404s.md)
- [Import and export redirects](05-import-export-redirects.md)
