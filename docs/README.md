# Statute SEO user documentation

The user docs for Statute SEO, written in Markdown and published on statuteseo.com/docs through the Licensio Knowledge Base plugin.

There are 134 articles in 17 categories, with 199 screenshots.

## How the docs are organised

```
docs/
  README.md                 this file
  _categories.json          the categories: slug, title, description, order, icon
  _media/                   every screenshot, shared by all articles
  _plan/                    planning notes (not published)
  bin/load-into-kb.php      loads the docs into the Knowledge Base
  <category>/NN-<name>.md   the articles, one folder per category
```

- **One folder per category.** The folder name is the category slug in the Knowledge Base.
- **One task per article.** The file name starts with a two-digit number that gives the article's position in its category (`01-install-statute-seo.md`). The front matter `order` holds the same number.
- **Screenshots** live in `_media/` and are named `<category>--<article-slug>--<nn>-<what>.png`, for example `getting-started--setup-wizard--01-welcome.png`.
- **`_plan/`** holds the feature inventory, the information architecture (categories, controlled tags, writing rules) and the blog candidates. It is not published.

## Categories

| Order | Folder (slug) | Title | Description |
|---|---|---|---|
| 1 | `getting-started` | Getting started | Install, first settings and the setup wizard. |
| 2 | `dashboard` | Dashboard and site audit | Your site's SEO health, action items and full-site audits. |
| 3 | `editor` | The SEO editor | The SEO drawer, focus keywords, the SEO score and its checks. |
| 4 | `titles-meta-and-schema` | Titles, meta and schema | Templates, overrides and structured data. |
| 5 | `sitemaps-and-indexing` | Sitemaps and indexing | Sitemaps, robots rules, IndexNow and llms.txt. |
| 6 | `redirects` | Redirects and 404s | Redirect rules, automatic redirects and the 404 monitor. |
| 7 | `modules` | Modules | Turn features on and off. |
| 8 | `settings-and-tools` | Settings and tools | General settings, broken links, email reports, permissions, logs and backups. |
| 9 | `statute-cloud-and-credits` | Statute Cloud and credits | Connecting, plans, packs and what each action costs. |
| 10 | `ai-tools` | AI tools | Optimize, bulk meta, alt text, FAQ, briefs and links. |
| 11 | `content-ai` | Content AI | Write articles, product copy and posts with AI, in your own voice. |
| 12 | `rank-tracking` | Rank tracking | Track Google positions for your keywords. |
| 13 | `search-console` | Search Console | Clicks, impressions, queries and index coverage from Google. |
| 14 | `integrations` | Integrations | WooCommerce, local business, multilingual and other plugins. |
| 15 | `switching-plugins` | Switching plugins | Import from Yoast, Rank Math, AIOSEO and others. |
| 16 | `troubleshooting` | Troubleshooting | Fixes for common problems and error messages. |
| 17 | `developers` | Developers | Hooks, filters, template tags and data reference. |

`_categories.json` is the source the loader reads. Keep it and this table in step. The `icon` value is an icon key from the Statute SEO theme (`sst_icon()`); the loader sets it only on categories that have no icon yet.

## Add an article

1. Pick the category folder and the next free number, then create `<category>/NN-<name>.md`.
2. Start the file with this front matter. Every field is required.

   ```yaml
   ---
   title: Connect your site to Statute Cloud
   slug: connect-statute-cloud
   category: getting-started
   category_title: Getting started
   tags: [setup, credits]
   order: 7
   excerpt: One or two sentences for the docs card and search results.
   plan: free
   screenshots: [getting-started--connect-statute-cloud--01-connected-ai-page.png]
   updated: 2026-11-14
   ---
   ```

   - `slug` must be unique across all the docs; it becomes the article's address (`/docs/<slug>/`).
   - `category` is the folder name; `category_title` is the title from the table above.
   - `tags`: two to four slugs from the controlled list in `_plan/information-architecture.md` (section 3). Do not invent new tags.
   - `plan`: `free` when the article works without Statute Cloud, `statute-cloud` when it needs a connected Statute Cloud account. If a tool needs a minimum Statute Cloud plan, say so in the body.
   - `screenshots`: every image the article uses, by file name.
   - `updated`: the date you last checked the article against the plugin.
3. Write the body: a short intro, then numbered steps with the exact menu path in bold (**Statute SEO > Settings > Titles & Meta**), screenshots, what you see on the front end, tips, troubleshooting and a "Related" list.
4. Images: save them in `_media/` (PNG, admin screens at 1440x900, cropped to the panel, under about 300 KB, no emails, keys or personal data) and reference them as `![Alt text](../_media/<file>.png)`.
5. Links to other articles are relative paths to the `.md` file, for example `[Turn on modules](../modules/01-manage-modules.md)`. The loader turns them into Knowledge Base links.
6. Writing rules: plain UK English, one task per article. Use "Statute SEO" for the plugin, "Statute Cloud" for the paid credits service and "Hub" for its dashboard. Quote interface labels exactly as they appear, including US spellings such as "Optimize". Never quote money prices; costs are in credits.

HTML comments (`<!-- ... -->`) are notes for writers and are removed when the docs are loaded.

## Load the docs into the Knowledge Base

`bin/load-into-kb.php` is a WP-CLI `eval-file` script. Run it on the site that has the Licensio Knowledge Base plugin active and can read this folder:

```bash
wp eval-file /path/to/statute-seo/docs/bin/load-into-kb.php
```

Options (positional):

- a docs folder path, if the script is not inside the docs folder it should load;
- `dry-run`, to report what would change without writing anything.

```bash
wp eval-file docs/bin/load-into-kb.php /path/to/docs dry-run
```

What it does:

- Creates or updates the 17 categories from `_categories.json` (title, description, order) and sets an icon on categories that have none.
- Creates the tags it needs from the controlled list.
- Creates or updates one article per Markdown file, matched by `slug`: title, excerpt, content, category, tags and position in the category.
- Converts the Markdown to block-editor markup. No Composer packages are needed.
- Uploads each screenshot once, matched by file name. If a screenshot changes, the stored file is replaced and keeps its address.
- Rewrites image paths and links between articles to their Knowledge Base addresses.
- Reports created, updated and skipped counts, and warns about broken links, missing images or tags outside the controlled list.

It is safe to run again: unchanged articles and images are skipped. It never deletes anything; remove an article from the Knowledge Base by hand if you delete its file.
