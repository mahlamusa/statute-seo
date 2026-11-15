---
title: Improve selected text with inline commands
slug: content-ai-inline-commands
category: content-ai
category_title: Content AI
tags: [content-ai, editor, ai]
order: 2
excerpt: Select text in the block or classic editor and ask Content AI to improve, rewrite, shorten, expand, translate or continue it. Preview the result before it changes your post.
plan: statute-cloud
screenshots: [content-ai--content-ai-inline-commands--01-toolbar-menu.png, content-ai--content-ai-inline-commands--02-preview.png]
updated: 2026-11-15
---

Inline commands work on the text you are editing. Select a sentence or a paragraph, pick a command, and the new text streams into a preview next to it. Your post changes only when you click **Replace** or **Insert below**.

## Run a command in the block editor

1. Open a post or page in the editor.
2. Select the text to work on in a paragraph, heading, list, list item, quote or table. You can also select several blocks.
3. In the block toolbar, click **Content AI** (the sparkle icon).
4. Pick a command. Most commands start straight away.

Each command in the menu shows what it may cost on your selection, such as "1 to 3 credits". The top of the menu names the quality the estimate is for (**Standard (fast)** or **Premium (best quality)**): the quality you used last on this screen. To run in the other quality, change **Quality** in the panel after the command starts and click **Try again**. If the price list is not available yet, the commands show without an estimate.

![The Content AI menu in the block toolbar](../_media/content-ai--content-ai-inline-commands--01-toolbar-menu.png)

The commands are:

| Command | What it does |
|---|---|
| **Improve** | Makes the text clearer and stronger. |
| **Rewrite in a tone** | Rewrites it in the tone you pick: Professional, Friendly, Casual, Formal, Confident, Persuasive, Empathetic, Playful or Informative. |
| **Shorten** | Says the same in fewer words. |
| **Expand** | Adds detail. |
| **Simplify** | Uses plainer words and shorter sentences. |
| **Continue writing** | Carries on from the cursor. |
| **Fix grammar and spelling** | Corrects grammar and spelling mistakes. |
| **Summarize** | Writes a short summary. |
| **Turn into a list** | Turns the text into a list. |
| **Explain with an analogy** | Explains the point with a comparison. |
| **Translate** | Translates into the language you pick, from 30 languages. The post language is selected first. |

**Rewrite in a tone** and **Translate** first ask for the tone or language. Pick one, check the estimate and click **Run**.

**Translate** starts in the language of the post: the post's language when a multilingual plugin such as WPML, Polylang or Bogo sets one, otherwise the site language (**Settings > General > Site Language**). If Content AI does not write in that language, English is selected. You can pick another language each time; your choice is kept for the next Translate on the same screen.

Statute Cloud can add commands and tones without a plugin update, so your menu may list more.

## Use the result

The text streams into the panel under the selection. The panel shows the quality (**Standard** or **Premium**), the expected cost while it writes, and the credits used when it finishes.

![The preview with Replace, Insert below, Try again and Discard](../_media/content-ai--content-ai-inline-commands--02-preview.png)

- **Replace** puts the new text in place of your selection. It is one undo step, so **Undo** (Ctrl+Z, or Cmd+Z on a Mac) brings the old text back.
- **Insert below** adds the new text under the selection and keeps the original. For **Continue writing** this is the main button.
- **Try again** runs the command again from the start. Change **Quality**, **Voice** or the tone first if you want a different result.
- **Discard** stops the run, throws the text away and closes the panel. **Esc** does the same.

Above the result you can change **Quality** (**Standard (fast)** or **Premium (best quality)**) and **Voice**. Your choices are remembered for the next command on the same screen.

## With nothing selected

- Put the cursor in a paragraph and pick a command: it works on the whole text of that block.
- **Continue writing** reads the text before the cursor (up to 1,500 words) and writes up to 300 words more.

A selection can be up to 30,000 characters. A longer one asks you to "Select a shorter part and try again."

## Run a command in the classic editor

1. Select text in the **Visual** tab.
2. Click **Content AI** in the editor toolbar.
3. Check **Quality** at the top of the list. Each command shows what it may cost on your selection in that quality; change **Quality** and the estimates follow.
4. Pick a command from the list (the arrow keys and Enter work too).
5. Use the result as described above.

With nothing selected, a command works on the paragraph, heading or list item the cursor is in.

## Keyboard

- In the block editor, press **Alt+F10** (Option+F10 on a Mac) to move to the block toolbar, then use the arrow keys to reach **Content AI** and press Enter.
- **Esc** closes the panel and returns you to the text.

## Good to know

- If you edit or delete the selected text while the AI is writing, Statute SEO refuses to replace it so your edit is not lost: "The text could not be put into the post. The part you selected may have been removed." Run the command again.
- If the site is not connected, the Connect dialog opens. If you are out of credits or your plan does not include Premium, the credits dialog opens.
- Every run that wrote something is saved to your [history](09-content-ai-history.md), also when you discard the text.
- Inline commands load on the post edit screens for users with the **Content Optimizer** permission, when the **Content AI writer** module is on.

## Related

- [Content AI overview](01-content-ai-overview.md)
- [Use the writing tools](03-content-ai-writing-tools.md)
- [Write with Content AI in Elementor](11-elementor.md)
