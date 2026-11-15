---
title: Write with Content AI in Elementor
slug: elementor
category: content-ai
category_title: Content AI
tags: [content-ai, editor, ai]
order: 11
excerpt: Use Content AI commands on Elementor's Text Editor and Heading widgets, write a whole article with the wizard, and open the SEO drawer and its Write tab from the Elementor page settings.
plan: statute-cloud
screenshots: []
updated: 2026-11-15
---

If you build pages with Elementor, you can use Content AI without leaving the Elementor editor. The **Text Editor** and **Heading** widgets get a **Content AI** control, and the page settings get a **Statute SEO** section that opens the SEO drawer, with its Write and Chat tabs and the article wizard.

Elementor landing pages are treated like pages: they get the same Content AI controls, the article wizard, the FAQ and the SEO drawer, and their SEO title and meta are output like a page's. Headers, footers and other Elementor templates do not. Landing pages are also in [the post types Statute SEO optimises](../settings-and-tools/02-choose-post-types.md) by default, so they are scored, audited and listed in your sitemap. Remove **Landing Pages** there to leave them out.

Everything here was tested with Elementor 4.3 and 4.4, with containers and with sections. You need:

- Elementor 3.20 or newer. With an older version the Content AI controls do not show; the rest of Statute SEO works as usual;
- the **Content AI writer** module switched on in **Statute SEO > Modules** (it is on unless you switched it off);
- the **Content Optimizer** permission (administrators have it). See [Control who can use Statute SEO](../settings-and-tools/05-role-manager.md);
- a site connected to Statute Cloud, with credits. Writing is paid for in credits by the words the AI writes.

If Elementor is not active, is older than 3.20, or a future Elementor version changes the parts of its editor that Statute SEO uses, the controls simply do not show. Nothing else on your site is affected.

## Improve the text of a widget

1. Open the page with **Edit with Elementor**.
2. Click a **Text Editor** or **Heading** widget.
3. To work on part of the text, select it on the page, or, for a Text Editor, in the **Visual** tab of the panel's text box. To work on the whole widget, select nothing.
4. In the panel's **Content** tab, scroll to **Content AI** and click **AI commands**.
5. Pick a command: Improve, Rewrite in a tone, Shorten, Expand, Simplify, Continue writing, Fix grammar and spelling, Summarize, Turn into a list, Explain with an analogy or Translate. Each command shows what it may cost in the **Quality** chosen at the top of the list. **Translate** starts in the page's language.
6. Pick the quality and voice if you want to change them, and check the credit estimate.
7. The text streams into the panel. Nothing changes on your page yet. Then choose:
   - **Replace** puts the new text in place of what you selected (or the whole widget's text).
   - **Insert below** adds a new Text Editor widget with the text, just after the widget.
   - **Try again** writes it again.
   - **Discard** throws it away.
8. Click **Update** (or **Publish**) in Elementor to save the page as usual.

A few things to know:

- Each change is one step in Elementor's history, so **Undo** (Ctrl+Z, or Cmd+Z on a Mac) takes it back.
- A Heading takes plain text: the AI's text goes in on one line, without formatting.
- If you edit the widget while the AI is writing, **Replace** is refused so your edit is not lost. Run the command again on the new text.
- If you selected text both on the page and in the panel, the selection you made last is used.
- A selection across table cells is refused; select text inside one cell.
- Press **Esc** to close the panel.

## Open the SEO drawer and the Write tab

1. In the Elementor editor, open **Page Settings** (the page icon in the top bar).
2. Open the **Statute SEO** section.
3. Click **Open** next to **SEO settings** to edit the SEO title, meta description, focus keywords and the rest, exactly as on the WordPress edit screen. See [Open the SEO drawer](../editor/01-open-the-seo-drawer.md).
4. Or click **Write with AI** to open the drawer on its **Write** tab. Pick a writing tool, fill in its form and click **Write**. See [Use the writing tools](03-content-ai-writing-tools.md). The **Chat** tab is there too; see [Chat with AI about your post](06-content-ai-chat.md).

Where the text goes in Elementor:

- **Replace selection** (in a chat reply) swaps the text of the widget you are editing in the Elementor panel, or the part of it you selected.
- **Insert at cursor** (on the Write tab or in a chat reply) adds a new Text Editor widget after the widget you are editing. When the panel shows no widget (for example, while Page Settings is open), the text goes into a new section at the end of the page.

The Write tab also lists what Content AI wrote for this page before. See [Find what the AI wrote in your history](09-content-ai-history.md).

Changes to the SEO fields are saved with **Save changes** in the drawer. Text put into the page is saved when you update the page in Elementor.

## Write an article with the wizard

1. Open **Page Settings** > **Statute SEO** and click **Write with AI**.
2. On the **Write** tab, click **Write an article**.
3. Follow the wizard: the brief, the research, the title, the outline, the writing, then the extras. See [Write an article with the article wizard](05-content-ai-article-wizard.md).

The wizard and the FAQ work on Elementor posts, pages and landing pages, not on headers, footers or other Elementor templates: "The article wizard writes into posts, pages and landing pages, not into headers, footers or other templates."

In Elementor:

- The article goes into a new section (or container) at the end of the page, in one Text Editor widget, section by section as each one is written.
- The wizard sets the page title, and saves the page as a draft with Elementor's **Save as draft**. It never publishes. A page that is already published can only get the article in a new draft.
- **SEO set-up** saves the SEO title, description, keywords and the slug.
- **AI images** puts each section image after its heading in the article's Text Editor widget and sets the featured image in the page settings; it is saved when the page is saved.
- **FAQ** adds the questions in their own Text Editor widget at the end of the page (or replaces the FAQ a widget already holds), and the page gets FAQ schema.
- **Internal links** is not offered in Elementor, and the brief says why: the links are added to the saved post content, which Elementor rebuilds from its widgets when it saves, so they would be lost. Add links to your text in the Text Editor widget instead.

## Good to know

- Content AI works on the Text Editor and Heading widgets only. It does not build layouts, columns or other widgets.
- On sites that use Elementor's containers, new text goes into a new container; on sites that use sections, into a new section with one column.
- Every finished run is saved to your Content AI history, also when you discard the text.
