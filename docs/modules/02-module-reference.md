---
title: Every module at a glance
slug: module-reference
category: modules
category_title: Modules
tags: [modules, settings]
order: 2
excerpt: A reference table of all 18 Statute SEO modules, what each one does, the plugin it needs, where its settings live and where to read more.
plan: free
screenshots: []
updated: 2026-11-20
---

All modules are free and are switched on and off in **Statute SEO > Modules**. See [Turn modules on and off](01-manage-modules.md) for how.

## Built-in modules

| Module | What it does | Settings | Read more |
|---|---|---|---|
| **404 Monitor** | Logs requests for pages that don't exist, so you can redirect them. Adds the **404 Monitor** tab to Status & Tools. | **Settings > 404 Monitor** | [Track 404 errors](../redirects/06-404-monitor.md) |
| **AI Agent Access** | Lets AI agents read and improve your SEO through the WordPress Abilities API and the MCP Adapter, with the permissions of the user they sign in as, a credit limit per call and the **AI agent** log in Status & Tools > Logs. On by default. | **Max credits per agent call** on its module card | [Connect an AI agent](../ai-tools/17-connect-an-ai-agent.md) |
| **Content AI writer** | Content AI: inline commands, the writing tools, the article wizard, chat, AI images, product copy and Elementor controls, with the AI page **Write**, **History** and **Templates** tabs. On by default. Voice profiles, custom templates and the history are kept when it is off. | **Statute SEO > AI** | [Content AI overview](../content-ai/01-content-ai-overview.md) |
| **Image SEO** | Adds alt and title text to images that have none, built from a format such as the post title. | **Settings > Image SEO** | [Add missing image alt and title text automatically](03-image-seo.md) |
| **Instant Indexing** | Tells IndexNow search engines (such as Bing and Yandex) when you publish, update or unpublish content. Adds the **Instant Indexing** tab and the top bar **Submit URLs** button. | **Status & Tools > Instant Indexing** | [Notify search engines instantly with IndexNow](../sitemaps-and-indexing/06-instant-indexing.md) |
| **Link Counter** | Counts the internal and external links in each post when you save it and shows them in the **Links** column of the posts list. | None | [Count internal and external links](04-link-counter.md) |
| **Local SEO** | Adds your business details to your site's structured data as a LocalBusiness (or a more specific type). | **Settings > Local SEO** | [Local business details and schema](../integrations/02-local-seo.md) |
| **Rich Snippet** | Lets you choose a schema type (Article variants, Recipe, HowTo, FAQ, Event and more) for each post on the drawer's **Schema** tab. | **Settings > Rich Snippet** | [Choose a schema type for a post](../titles-meta-and-schema/09-schema-types-per-post.md) |
| **Redirections** | Adds the **Redirections** screen for redirect rules, and redirects posts automatically when their slug changes. | **Settings > Redirections** | [Create a redirect](../redirects/01-create-a-redirect.md) |
| **Role Manager** | Lets you choose which user roles can use each part of Statute SEO. Adds **Settings > Permissions**. | **Settings > Permissions** | [Control who can use Statute SEO](../settings-and-tools/05-role-manager.md) |
| **Site Auditor** | Adds the **Site Auditor**, which audits every page at once. | **Status & Tools** | [Audit your whole site](../dashboard/04-site-auditor.md) |
| **Sitemap** | Publishes XML sitemaps at `/sitemap_index.xml` and replaces the WordPress built-in sitemap. | **Settings > Sitemap** | [Set up XML sitemaps](../sitemaps-and-indexing/01-xml-sitemaps.md) |

Posts get Article structured data whether or not Rich Snippet is on. With Rich Snippet off, every post uses the default Article type; with it on, you can set the default article type and pick another type for each post.

## Integration modules

Each one needs its partner plugin installed and active. Without it, the card shows **Missing: plugin name**.

| Module | Needs | What it does | Settings | Read more |
|---|---|---|---|---|
| **ACF** | Advanced Custom Fields | Includes text from the ACF fields you choose in the SEO score's content analysis and the Site Auditor (not in AI optimisation). | **Settings > ACF Integration** | [AMP and ACF compatibility](../integrations/07-amp-and-acf.md) |
| **AMP** | AMP | Adds Statute SEO's head tags to AMP pages in the classic Reader mode, with a single canonical link. | None | [AMP and ACF compatibility](../integrations/07-amp-and-acf.md) |
| **bbPress** | bbPress | Forum SEO: noindex options for forums and QAPage structured data for topics. | **Settings > bbPress SEO** | [bbPress forum SEO](../integrations/04-bbpress-seo.md) |
| **BuddyPress** | BuddyPress | Titles, descriptions, noindex options and structured data for member profiles and groups. | **Settings > BuddyPress SEO** | [BuddyPress SEO](../integrations/05-buddypress-seo.md) |
| **Licensio Knowledge Base** | Licensio Knowledge Base | Knowledge base articles get the Open Graph type `article`, the section from the article's primary category, one tag per knowledge base tag, and the published and modified times. When an article has no featured image, its Open Graph and Twitter image is the first image in the article (when its address can be made a full http or https URL), then the image of its primary category, then your default image. TechArticle and breadcrumb structured data for articles. SEO for knowledge base category, tag, archive and search pages. | **Settings > Licensio Knowledge Base**: **Enable article OG tags**, **Enable article schema** and **Default article type** (TechArticle by default). Both switches are on by default. Knowledge base search results are always noindex, follow. | None yet |
| **WooCommerce** | WooCommerce | Product, category and shop title formats, product Open Graph tags and Product structured data, and noindex for cart, checkout and account pages. | **Settings > WooCommerce SEO** | [WooCommerce SEO](../integrations/01-woocommerce-seo.md) |
| **Web Stories** | Web Stories | Titles, descriptions and structured data for stories. | **Settings > Web Stories SEO** | [Web Stories SEO](../integrations/06-web-stories-seo.md) |

## Features that are not modules

These work without switching anything on:

- The SEO drawer, focus keywords and the SEO score in the editor
- Titles, meta descriptions, canonical URLs, robots meta and Open Graph and Twitter tags
- Website, organisation, breadcrumb and web page structured data, and FAQ structured data for FAQ blocks
- llms.txt and llms-full.txt
- The robots.txt editor
- Breadcrumbs (shortcode and template tag)
- Broken link detection
- Email summary reports
- Crawl optimisation (removing clutter from the page head)
- All Statute Cloud features (AI, rank tracking, Search Console), except Content AI writing, which has its own module

## Default state

On new installs, Sitemap, Rich Snippet, Redirections, 404 Monitor, Site Auditor, Link Counter, Content AI writer and AI Agent Access are switched on. Instant Indexing, Local SEO, Image SEO and Role Manager stay off until you switch them on. Integration modules are on while their partner plugin is active, unless you switch them off; Statute SEO remembers that choice. Sites that already saved their module choices keep them.

## Related

- [Turn modules on and off](01-manage-modules.md)
- [Turn on the modules you need](../getting-started/04-turn-on-core-modules.md)
