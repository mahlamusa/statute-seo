---
title: Control who can use Statute SEO
slug: role-manager
category: settings-and-tools
category_title: Settings and tools
tags: [permissions, modules, settings]
order: 5
excerpt: Use the Role Manager module to choose which WordPress roles can use the content optimiser and AI tools, Status & Tools and other parts of Statute SEO.
plan: free
screenshots: [settings-and-tools--role-manager--01-permissions.png]
updated: 2026-11-23
---

On a site with several people, you may want writers to optimise their own posts with AI while only administrators change settings. Statute SEO gives each part of the plugin its own permission, and the **Role Manager** module lets you choose which WordPress roles have each one.

## Switch on Role Manager

1. Go to **Statute SEO > Modules** and switch on **Role Manager**.
2. Go to **Statute SEO > Settings** and click **Permissions** in the sidebar.

Without the module, the permissions still apply with their default values; you just can't change them.

## Set permissions per role

The **Permissions** section shows a table with one row per WordPress role and one column per permission.

![The Role Manager permissions table, with the Manage AI templates column](../_media/settings-and-tools--role-manager--01-permissions.png)

1. Tick or untick the boxes. Use **Filter roles…** to find a role on a site with many.
2. Click **Save**. You see "Capabilities updated".

Administrators always keep the **Role Manager** permission, so you can't lock yourself out.

## What each permission allows

| Permission | Lets the role… | Default roles |
|---|---|---|
| **Dashboard** | Open **Statute SEO > Dashboard** and see its data. | Administrator, Editor, Author |
| **Content Optimizer** | Use the AI features for posts they can edit: the SEO drawer's **AI** tab, **Optimize with AI**, the **Optimize SEO** and **Generate SEO titles and descriptions** bulk actions, keyword research, content briefs and rank tracking, and Content AI: inline commands, the **Write** and **Chat** tabs, the article wizard, product copy and their own Content AI history, also on the **History** tab of **Statute SEO > AI**. AI images also need the WordPress permission to upload files. AI actions spend the site's Statute Cloud credits. | Administrator, Editor, Author |
| **Site Auditor** | Open **Statute SEO > Site Auditor** to run and view site audits. | Administrator, Editor |
| **Status & Tools** | Open **Status & Tools**: logs, scheduled actions, the robots.txt editor and the 404 Monitor. | Administrator, Editor |
| **Role Manager** | Change these permissions. | Administrator |
| **Manage AI templates** | Create and change voice profiles and custom templates, and import or export templates. The **Voices** and **Templates** tabs are on the AI page, which also needs the Settings permission or Content Optimizer. **Learn from my posts** also needs Content Optimizer. See [Set up voice profiles](../content-ai/07-content-ai-voice-profiles.md) and [Create custom templates](../content-ai/04-content-ai-custom-templates.md). | Administrator |
| **Settings** | Change Statute SEO settings, modules and migrations, manage broken links, Instant Indexing, Search Console and settings import/export, and open the **AI** page. | Administrator |

Editing a post's SEO title, description and other fields in the SEO drawer follows WordPress's own rules: anyone who can edit the post can edit its SEO fields.

### Screens that stay administrator-only

**Dashboard** and **Site Auditor** follow the permissions above: a role with the Dashboard permission sees **Statute SEO > Dashboard**, and a role with the Site Auditor permission sees **Statute SEO > Site Auditor**. Administrators always see both pages, even if you untick their boxes.

The other screens open only for administrators (users who can manage the site's options), whatever you tick here: **Modules**, **Search Console**, **Redirections** and **Settings**.

What non-administrators can reach in practice:

- the SEO drawer and score chips on content they can edit,
- the AI features listed under Content Optimizer, including Content AI in the editor,
- **Dashboard**, with the Dashboard permission (editors and authors by default). The **Pages, by score** table also needs the Content Optimizer permission; without it, the rest of the Dashboard shows and the table is hidden.
- **Site Auditor**, with the Site Auditor permission (editors by default),
- **Status & Tools**, with the Status & Tools permission (editors by default),
- **Statute SEO > AI**, with the Settings permission. Content Optimizer also opens it, whether the Content AI writer module is on or off, without the **Overview** tab. Users see **Tools** (the AI tools they may use) first. While the writer module is on, they also see **Write** and **History** (their own runs). With Manage AI templates they also see **Voices**, even with the writer module off, and **Templates** while it is on.

## Reset to the defaults

Click **Reset to defaults** and confirm **Reset**. Every role goes back to the defaults in the table above. This can't be undone, so note any custom permissions first.

## Tips

- Give **Content Optimizer** only to people you trust to spend credits. Each AI button shows its cost before it runs, and all users share the site's Statute Cloud balance.
- Custom roles from other plugins (for example WooCommerce's **Shop manager**) appear in the table with no Statute SEO permissions until you tick them.
- Statute SEO adds its permissions to the roles when it is activated, so the defaults work from day one.

## Related

- [Turn modules on and off](../modules/01-manage-modules.md)
- [What each AI action costs](../statute-cloud-and-credits/04-what-each-action-costs.md)
- [A quick tour of the Statute SEO menu](../getting-started/03-tour-of-statute-seo.md)
