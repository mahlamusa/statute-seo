---
title: Set your site name, separator and homepage meta
slug: set-site-titles-and-homepage
category: getting-started
category_title: Getting started
tags: [titles, meta-description, settings]
order: 5
excerpt: Give your homepage a search title and description, choose the title separator and site name, then check the result in your page source.
plan: free
screenshots: [getting-started--set-site-titles-and-homepage--01-serp-preview.png, getting-started--set-site-titles-and-homepage--02-homepage-card.png, getting-started--set-site-titles-and-homepage--03-site-identity.png]
updated: 2026-11-14
---

Your homepage is usually the page that appears most in search results, and the one people see when they search for your name. On day one, give it a clear title and description, and set how your site name appears in titles across the site. It takes five minutes.

## Write the homepage title and description

1. Go to **Statute SEO > Settings** and click **Titles & Meta** in the sidebar (under **Core**).
2. In the **Homepage** card, fill in:
   - **Homepage title**: the title search engines show for your front page. Lead with what you do, then your name, or the other way round if your name is well known. Keep it under 60 characters. Leave it blank to use your WordPress site title (**Settings > General > Site Title**).
   - **Homepage description**: one or two sentences that make someone want to click. Aim for 120 to 160 characters.
3. Watch the **SERP preview** at the top of the page. It shows roughly how your homepage will look in Google, with a character count for the title (out of 60) and the description (out of 160). Both counts turn green when the length is in range.
4. Click **Save changes** in the bar that appears at the top of the page ("You have unsaved changes").

![The SERP preview updates as you type the homepage title and description](../_media/getting-started--set-site-titles-and-homepage--01-serp-preview.png)

![The Homepage card on the Titles & Meta screen](../_media/getting-started--set-site-titles-and-homepage--02-homepage-card.png)

The Homepage card also has **Homepage robots** and **Homepage advanced robots** fields, one directive per line. On the front page only, **Homepage robots** replaces the site-wide robots setting when you fill it in, and **Homepage advanced robots** is added to the site-wide advanced robots. Leave them empty unless you have a specific reason to change how search engines treat your homepage; the site-wide robots settings are explained in [Robots meta and noindex rules](../titles-meta-and-schema/04-robots-meta-and-noindex.md).

### Use variables in the title

You can type variables into the homepage title instead of fixed text. For example, `%sitename% %sep% %tagline%` builds the title from your site title, the separator and your WordPress tagline. If your tagline is empty, the title ends with a stray separator, so either set a tagline in **Settings > General** or type the words yourself. See [Template variables reference](../titles-meta-and-schema/02-template-variables.md) for the full list.

### If your homepage is a static page

When **Settings > Reading** shows a static page as your homepage, you can also set an SEO title and description on that page itself, in its SEO drawer. Those take priority over the Homepage card. Use one place or the other so you always know which text is live.

## Set the site name and separator

Still on **Titles & Meta**, scroll to **Site identity & title formatting**:

- **Website name**: the name of your site or business used in structured data (what Google may show as your site name). It defaults to your WordPress site title. Set it if your site title is a slogan or includes extra words.
- **Title separator**: the character between the page title and your site name, as in "My Post - My Site". The default is `-`. Common choices are `-`, `|` and `·`.
- **Rewrite title**: leave this on. It lets Statute SEO set the `<title>` tag on your pages. If you turn it off, your theme's own title is used and your SEO titles are not shown in the browser tab or search results.
- **Capitalize titles**: turns automatically built titles into Title Case. Leave it off if you write titles in sentence case.
- **Knowledge graph type**: choose **Organization** for a business or **Person** for a personal site. This sets who your structured data says publishes the site.

![Site identity and title formatting settings](../_media/getting-started--set-site-titles-and-homepage--03-site-identity.png)

Click **Save changes**.

The **Posts** and **Pages** cards at the top of Titles & Meta hold the templates used for posts and pages that have no SEO title or description of their own. The defaults (`Post title - Site name` and the excerpt) suit most sites. See [Title and meta description templates](../titles-meta-and-schema/01-title-and-meta-templates.md).

## Check the result on your site

1. Open your homepage in a new browser tab.
2. Right-click the page and choose **View Page Source** (or press Ctrl+U, or Cmd+Option+U on a Mac).
3. Search the source (Ctrl+F or Cmd+F) for `<title>`. It should show your homepage title.
4. Search for `name="description"`. Its `content` should be your homepage description.

If your site uses a caching plugin or a host with page caching, clear the cache first, or you may see the old page.

The title and description that Facebook, LinkedIn and X show when someone shares your homepage are set separately, in **Statute SEO > Settings > Social** (**Homepage OG title** and **Homepage OG description**). See [Default social images and profiles](../titles-meta-and-schema/07-social-defaults.md).

## Troubleshooting

- **My homepage title doesn't change.** Check that **Rewrite title** is on, clear any page cache, and check whether your static front page has its own SEO title in the SEO drawer. See [My SEO title doesn't show on the site](../troubleshooting/02-title-not-changing.md).
- **Google still shows the old title.** Search engines update their copy when they next crawl your page, which can take days. Google may also rewrite titles it considers a poor match for the search.

## Related

- [Homepage title, description and robots](../titles-meta-and-schema/03-homepage-seo.md)
- [Optimise your first post](06-optimise-your-first-post.md)
- [Structured data Statute SEO adds](../titles-meta-and-schema/08-structured-data-overview.md)
