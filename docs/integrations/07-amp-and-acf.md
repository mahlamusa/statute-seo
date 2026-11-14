---
title: AMP and ACF compatibility
slug: amp-and-acf
category: integrations
category_title: Integrations
tags: [modules, seo-score]
order: 7
excerpt: How Statute SEO works with the official AMP plugin and with Advanced Custom Fields, and what the AMP and ACF modules do.
plan: free
screenshots: [integrations--amp-and-acf--01-modules-cards.png]
updated: 2026-11-14
---

Statute SEO works with two popular plugins that change how your content is built or served: the official **AMP** plugin, which serves fast mobile versions of your pages, and **Advanced Custom Fields** (ACF), which adds custom fields to your posts. Each has a module under **Statute SEO > Modules > Integrations**.

![The ACF and AMP module cards, here showing that neither plugin is installed](../_media/integrations--amp-and-acf--01-modules-cards.png)

A card that says **Missing: Advanced Custom Fields** or **Missing: AMP** means that plugin is not installed and active. Install it first; the module only works while its plugin is active.

## AMP

### Switch it on

Statute SEO switches the AMP module on by itself when the AMP plugin is active. If you switched it off earlier, go to **Statute SEO > Modules**, scroll to **Integrations** and switch on **AMP**. The module has no settings.

### What it does

With the module on, AMP versions of your pages carry the same Statute SEO output as the normal pages:

- your SEO title, meta description and robots meta tag;
- the same JSON-LD structured data, breadcrumbs included;
- Open Graph and Twitter tags.

On the AMP version of a post or page, the canonical link points at the normal, non-AMP address, and each AMP page carries a single canonical link.

This works in all three AMP template modes: Standard, Transitional and Reader, including Reader mode with the AMP plugin's classic templates, where Statute SEO replaces the template's own canonical link with its own.

### Check it

1. Open a post's AMP address (in Transitional and Reader modes, add `?amp=1` to the URL by default).
2. View the page source and look for the Statute SEO comments, such as `<!-- Statute SEO: JSON-LD Schema -->`, and the canonical link.

## Advanced Custom Fields (ACF)

### What works without the module

Post types and taxonomies you create with ACF are treated like any other:

- Tick an ACF post type in **Statute SEO > Settings > Optimization** and its posts join the XML sitemap, the audit, the list columns and the bulk actions. Public ACF taxonomies are listed in the sitemap automatically.
- Posts of any post type have the SEO drawer (**Edit SEO**) for their title, description, focus keywords and canonical URL.
- Open Graph and Twitter tags are printed on their pages.

### What the ACF module adds

Many sites keep part of a page's text in custom fields rather than in the main editor. With the ACF module on, Statute SEO includes the text of your ACF fields when it scores a post, so the keyword, length and readability checks in the SEO score and the audit see the whole page. The AI tools, such as **Optimize with AI**, work on the main post content only.

Statute SEO switches the ACF module on by itself when ACF or ACF PRO is active. To change which fields count:

1. Go to **Statute SEO > Settings** and choose **ACF Integration** under **Integrations** in the sidebar.
2. In **Fields to analyze**, keep **All fields**, or choose the specific fields to include. The list shows the ACF fields on your site by label and field name.
3. Click **Save changes**, then re-run the audit on a post (**Run SEO Audit** in its list's **Bulk actions**) to see the new score.

Text-based fields count, such as text, text area, WYSIWYG editor, email, URL, number and link fields, including those inside group, repeater and flexible content fields (repeater and flexible content need ACF PRO).

## Related

- [Manage modules](../modules/01-manage-modules.md)
- [Choose which post types to optimise](../settings-and-tools/02-choose-post-types.md)
- [The SEO score](../editor/04-seo-score.md)
- [Run an SEO audit on many posts](../editor/12-bulk-seo-audit.md)
