---
title: Write the SEO title and meta description
slug: seo-title-and-description
category: editor
category_title: The SEO editor
tags: [editor, titles, meta-description]
order: 2
excerpt: Set the title and description search engines show for a post or page, use variables such as the site name, and check the result in your page source.
plan: free
screenshots: [editor--seo-title-and-description--01-title-and-description.png, editor--seo-title-and-description--02-variable-picker.png]
updated: 2026-11-17
---

The SEO title is the blue headline in search results and the text in the browser tab. The meta description is the short text under it. You set both in the **General** tab of the SEO drawer.

## Set the title and description

1. Open the post or page and click the score chip to open the SEO drawer (see [Open the SEO drawer](01-open-the-seo-drawer.md)).
2. On the **General** tab, check the **Search preview** card. It shows how the page could look on Google.
3. In **SEO title**, type the title.
4. In **Meta description**, type one or two sentences that make people want to click.
5. Watch the counters and bars. They turn green when the length is in the ideal range.
6. Click **Save changes**.

![SEO title and meta description fields with their counters](../_media/editor--seo-title-and-description--01-title-and-description.png)

### Ideal lengths

| Field | Counter | The SEO check passes at | Warning at |
|---|---|---|---|
| SEO title | out of 60 | 50–60 characters | 30–49 or 61–70 characters |
| Meta description | out of 160 | 120–160 characters | 50–119 or 161–200 characters |

The counter counts the title as it will appear, with variables filled in. In the example above the site name is long, so the title goes over 60 characters.

The hint under the title field gives the same 50–60 character range as the check.

## Insert variables

Variables are placeholders that Statute SEO fills in when the page loads, so the title stays correct if you rename your site or change the separator.

1. Click in the field where you want the variable.
2. Type **@**. A list of variables opens.
3. Keep typing to filter the list (for example `@site`), then press **Enter** or click the variable.

![The variable list opened by typing @ in the SEO title field](../_media/editor--seo-title-and-description--02-variable-picker.png)

The variable appears as a chip, such as **Separator** or **Site Name**. Click the **×** on a chip to remove it.

| Chip | Variable | Becomes |
|---|---|---|
| Post Title | `%title%` | The post or page title |
| Post Excerpt | `%excerpt%` | The excerpt, or the first 30 words of the content when there is no excerpt |
| Site Name | `%sitename%` | Your site title (Settings > General) |
| Tagline | `%sitedesc%` | Your site tagline |
| Separator | `%sep%` | The title separator from Statute SEO > Settings > Titles & Meta |
| Term Name | `%term_title%` | The category or tag name |
| Primary Category | `%primary_category%` | The post's primary category, or its first category when none is chosen |

For every variable, see [Template variables reference](../titles-meta-and-schema/02-template-variables.md).

## What if I leave them empty?

If the SEO title is empty, Statute SEO builds one from the post or page title template in **Statute SEO > Settings > Titles & Meta** (by default `%title% %sep% %sitename%`). If the meta description is empty, it uses the description template (by default the excerpt). The empty field shows the template in grey as a placeholder. See [Title and meta description templates](../titles-meta-and-schema/01-title-and-meta-templates.md).

## What you see on the front end

After you save, open the page and view its source (right-click > View Page Source). Statute SEO writes the title and description into the page head. This is the demo post from our test site, with the address replaced by `example.com` and the site name by "Example Site":

```html
<meta name="description" content="Plan a small vegetable garden in one weekend: pick a sunny spot, size your beds, choose easy crops and prepare the soil. A simple guide for beginners." />
<link rel="canonical" href="https://example.com/docs-demo-vegetable-garden/" />
...
<title>Plan a Small Vegetable Garden: 7 Easy Steps - Example Site</title>
```

The SEO title in the drawer was `Plan a Small Vegetable Garden: 7 Easy Steps` followed by the **Separator** and **Site Name** chips. On the page, the variables are filled in.

The same title and description are also used for the Facebook and X previews unless you set separate ones in the [Social tab](07-social-tab.md).

## Tips

- Put the focus keyword near the start of the title. The SEO checks look for it in the first 20 characters.
- Write a different description for every page. Search engines may ignore a description that repeats across many pages.
- If Statute Cloud is connected, the **Generate with AI** button next to each field suggests a title or description. See [Generate a title and description with AI](../ai-tools/04-ai-titles-and-descriptions.md).

## Troubleshooting

- **The title on the site has not changed.** Check that **Rewrite title** is on in **Statute SEO > Settings > Titles & Meta > Site identity & title formatting**, and clear any page cache. See [My SEO title doesn't show on the site](../troubleshooting/02-title-not-changing.md).

## Related

- [Set focus keywords](03-focus-keywords.md)
- [Title and meta description templates](../titles-meta-and-schema/01-title-and-meta-templates.md)
- [Control how posts look when shared](07-social-tab.md)
