---
title: Create custom templates
slug: content-ai-custom-templates
category: content-ai
category_title: Content AI
tags: [content-ai, ai, permissions]
order: 4
excerpt: Make writing tools of your own, with a short form and your instructions for the AI, that everyone who writes on your site can use.
plan: statute-cloud
screenshots: [content-ai--content-ai-custom-templates--01-new-template.png]
updated: 2026-11-15
---

A custom template is a writing tool you design: a short form for the writer to fill in, and the instructions the AI follows. Templates are site-wide. Everyone who can write with Content AI sees them in the writing tools library, marked **Custom**.

## Who can create templates

Templates are on **Statute SEO > AI**, on the **Templates** tab. You need the **Manage AI templates** permission for the tab (administrators by default), a site connected to Statute Cloud and the **Content AI writer** module switched on. To open the AI page you also need the **Settings** permission or the **Content Optimizer** permission, so an editor or author you give **Manage AI templates** can manage templates too. See [Control who can use Statute SEO](../settings-and-tools/05-role-manager.md).

## Create a template

1. Go to **Statute SEO > AI** and open the **Templates** tab.
2. Click **New template**.
3. Fill in the form:
   - **Name** (required, up to 100 characters) and **Category** (the categories of the built-in tools, or **Other**).
   - **Description** (up to 300 characters): shown under the name in the library.
   - **Form fields**: click **Add field** for each thing the writer fills in. Give it a **Label**, a **Placeholder name** (lower-case letters, digits and underscores, starting with a letter; it fills in from the label), a **Type** (**Short text**, **Long text** or **Choice**), optional **Help text**, and tick **Required** if it must be filled in. For **Choice**, list the choices separated by commas; write `value|label` to show a different label. Up to 10 fields.
   - **Instructions for the AI** (required, up to 4,000 characters): what to write. Use a field's placeholder name in curly brackets, for example `{event}`, where its value should go. The **Placeholders** line lists the ones you can use.
   - **Voice** and **Default quality**: the voice profile and quality the template starts with.
4. Click **Save template**. You see "Template saved."

![A new template with one field and instructions that use it](../_media/content-ai--content-ai-custom-templates--01-new-template.png)

The template now shows in the library under its category. Writers fill in your fields, can change the quality, length and voice, and click **Write**, as with any tool. See [Use the writing tools](03-content-ai-writing-tools.md).

## Edit or delete a template

The **Templates** tab lists your templates with their category and number of fields. Click **Edit** to change one, or **Delete** and then **Delete for good** to remove it. A site can have up to 100 templates.

## Rules the instructions follow

- Every `{placeholder}` in the instructions must be one of the fields. Otherwise you see "The instructions use {name}, which is not one of the fields."
- Statute Cloud keeps its own safety and formatting rules; your instructions cannot change them.
- Writers never see the instructions, only the form. They are sent to Statute Cloud from your site when the template runs.

## Move templates to another site

Templates are part of the settings export, in the **AI templates** group: go to **Statute SEO > Status & Tools > Import / Export**. Importing the file on another site adds the templates, or updates the ones it already has from an earlier import instead of making copies. A default voice the other site does not have is dropped. Exporting and importing templates needs the **Manage AI templates** permission. See [Back up and move your settings](../settings-and-tools/06-import-export-settings.md).

Templates stay when you switch off the **Content AI writer** module. They are deleted when you remove Statute SEO with **Delete all data on uninstall** turned on (see [Uninstall Statute SEO and your data](../settings-and-tools/08-remove-statute-seo.md)).

## Related

- [Use the writing tools](03-content-ai-writing-tools.md)
- [Set up voice profiles](07-content-ai-voice-profiles.md)
- [Content AI overview](01-content-ai-overview.md)
