---
title: Which redirect type to use
slug: redirect-types
category: redirects
category_title: Redirects and 404s
tags: [redirects, settings]
order: 2
excerpt: Statute SEO offers 301, 302, 307, 410 and 451 redirects. Here is what each one tells browsers and search engines, and when to use it.
plan: free
screenshots: [redirects--redirect-types--01-type-chips.png]
updated: 2026-11-21
---

When you add a redirect in **Statute SEO > Redirections**, you choose a **Redirect type**. The type is the HTTP status code your site sends, and it tells search engines what happened to the old address.

![The Redirect type choices in the Add redirect window](../_media/redirects--redirect-types--01-type-chips.png)

## The five types

| Code | Label | What it means | Use it when |
|---|---|---|---|
| **301** | Permanent | "Permanent move — search engines update their index to the new URL." | A page has moved or been renamed for good, or two pages were merged. This is the right choice almost every time. |
| **302** | Temporary | "Temporary move — search engines keep the original URL indexed." | The old page is coming back, for example during maintenance or a short campaign. |
| **307** | Temp · keep method | "Same as 302, but the original HTTP method (POST, PUT) is preserved." | A temporary move for a form or API address that receives posted data. Rarely needed on content sites. |
| **410** | Gone | "Returns 410 Gone. Tells crawlers the page is permanently removed — no target needed." | You deleted a page on purpose and there is no replacement. Choose it because it says the page is gone on purpose; Google treats a 410 the same as a 404, so it does not remove the page any faster. |
| **451** | Legal | "Returns 451 Unavailable for Legal Reasons — no target needed." | You had to remove a page for a legal reason, such as a court order or takedown notice. |

301, 302 and 307 send the visitor to the **Target URL**. 410 and 451 show an error page instead, so the target field is hidden.

## Choosing quickly

- Moved for good? **301**.
- Coming back soon? **302**.
- Gone with no replacement? **410**.
- Removed for legal reasons? **451**.

Redirects created automatically by Statute SEO (slug changes and deleted posts) are always 301.

## About matching

Every type matches the source address exactly, ignoring upper and lower case, a trailing slash and the query string. There is no regex or wildcard matching: each old address needs its own redirect.

## Related

- [Create a redirect](01-create-a-redirect.md)
- [Automatic redirects for changed and deleted posts](03-automatic-redirects.md)
