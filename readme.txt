=== Statute SEO ===
Contributors: mahlamusa
Tags: seo, schema, sitemap, redirects, ai
Requires at least: 6.9
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

SEO for WordPress: titles, meta, schema, sitemaps, redirects and site audits, with optional AI tools from Statute Cloud.

== Description ==

Statute SEO controls how every post, page, term and author appears in search and on social networks, scores content against 42 SEO and readability checks, and audits the whole site so you know what to fix next.

Everything works without an account except the optional AI tools, Content AI writing, rank tracking and Search Console reports, which need a free Statute Cloud connection (see External services).

Most features are modules in **Statute SEO > Modules**. New installs start with Sitemap, Redirections, 404 Monitor, Rich Snippet, Site Auditor, Link Counter and Content AI writer on and Instant Indexing off. Integrations such as WooCommerce turn on while their plugin is active.

= The SEO editor =

* One SEO drawer for posts, pages, custom post types, terms and users, in the block and classic editors, list screens and the dashboard.
* SEO title and meta description with a live search preview and template variables.
* Up to five focus keywords per post.
* An SEO score from 0 to 100 from 42 checks: basic SEO, title and content readability, live page technical checks, media and links. Readability in English, Spanish, French, German, Italian and Portuguese.
* Social tab (Open Graph and X titles, descriptions and images, with a preview), Advanced tab (canonical URL, noindex, nofollow, pillar content), Schema tab (per-post type and JSON-LD preview) and Links tab (broken links in the post).
* SEO columns, score chips and filters on the posts, terms and users lists, and a Run SEO Audit bulk action.

= Titles, meta and schema =

* Title and description templates for posts, pages, archives, search, 404 and the homepage.
* Robots meta: site-wide defaults, automatic noindex for search results, empty terms and paginated pages, per-item overrides.
* Open Graph and X (Twitter) card tags, with site-wide social defaults.
* One JSON-LD graph per page: WebSite, Organization or Person, WebPage, BreadcrumbList and Article types.
* Per-post schema types (Rich Snippet module): Recipe, HowTo, FAQ, Course, Event, Review, Person and SoftwareApplication.
* FAQPage schema from FAQ sections in your content.
* Breadcrumbs with the `[statute_seo_breadcrumbs]` shortcode or `statute_seo_breadcrumbs()`.
* Google and Bing site verification tags.
* Nofollow external and image links, and open external links in a new tab.
* Text before and after RSS feed content.

= Sitemaps and indexing =

* XML sitemaps for post types, taxonomies, authors and images, with per-item exclusions.
* robots.txt editor that adds your sitemap and llms.txt lines.
* llms.txt and llms-full.txt for AI crawlers.
* Instant Indexing with IndexNow: automatic submission on publish, update or unpublish, manual submission of up to 10,000 URLs, and a history.
* Crawl optimisation: remove shortlinks, RSD, WLW manifest, generator, emoji, REST API, oEmbed, adjacent post and feed links and more from the head.

= Redirects and 404s =

* Redirections: 301, 302, 307, 410 and 451 rules, ordering, active toggle, hit logs and JSON import and export.
* Automatic redirects when a slug changes, and optionally when a post is deleted.
* 404 Monitor: log 404s, see the top missing URLs, and redirect a log row or promote it to a rule.

= Dashboard and site audit =

* Dashboard: Authority Score, prioritised actions, score and traffic trends, pages ranked by score.
* Site Auditor: audits every post in the background, grouping issues as Critical, Warning and Info.
* Broken link detection on save and in a daily scan.
* Weekly or monthly email summary reports.

= Settings and tools =

* Role Manager to choose which roles can use each part of the plugin.
* Logs, Scheduled Actions, and settings import and export.
* Setup wizard for first-time configuration.

= Switching from another SEO plugin =

Import posts, terms and settings from Yoast SEO, Rank Math, All in One SEO, SEOPress and SureRank. These names are trademarks of their owners; Statute SEO is not affiliated with them.

= Integrations =

* WooCommerce: product titles, Open Graph product tags, and Product, Offer and review schema.
* Local SEO: site-wide LocalBusiness schema with address, opening hours and profiles.
* Multilingual hreflang for WPML, Polylang, MultilingualPress, qTranslate-XT, Bogo, TranslatePress, Weglot, GTranslate and Linguise.
* bbPress, BuddyPress, Web Stories and AMP.
* Elementor 3.20 or newer: Content AI on Text Editor and Heading widgets and the SEO drawer in page settings, on posts, pages and landing pages, which are scored, audited and in the sitemap by default.

= AI tools with Statute Cloud (optional) =

Connect to Statute Cloud to use the AI tools. Every AI action shows its credit cost before it runs.

* Optimize one or many posts: fix failing checks in the title, description, keywords, content, links and alt text, with one-click revert.
* SEO title and description suggestions, in the editor or in bulk, and optionally on publish.
* Keyword suggestions, keyword research and content briefs.
* Readability analysis.
* FAQ generator.
* Social image generator: a free branded 1200 × 630 image over the featured image, an AI background or your brand colours, previewed first and updated when the title or featured image changes.
* Internal link suggestions.
* AI image alt text in bulk from the Media Library.
* Cloud audit with authority and backlink data.
* Rank tracking for your focus keywords.
* Google Search Console clicks, impressions, queries, pages and index coverage.

= Content AI with Statute Cloud (optional) =

Write inside WordPress. Text streams in as it is written, and your post changes only when you use it. Writing costs credits by the words written, at Standard or Premium quality.

* Inline commands in both editors: Improve, Rewrite in a tone, Shorten, Expand, Simplify, Continue writing, Fix grammar and spelling, Summarize, Turn into a list, Explain with an analogy and Translate.
* 45 writing tools for blog posts, products, marketing, social posts, emails, business pages and video scripts, plus your own custom templates.
* Article wizard: from a focus keyword to a researched, SEO-ready draft with live research, title, editable outline, SEO set-up, FAQ, AI images and internal links. It saves drafts and never publishes.
* Chat about the post, with replies you can insert or use as the SEO title or description.
* Voice profiles, including Learn from my posts, so the AI writes like you.
* AI images from the post or your description, as a scene or title poster, with an editable prompt, a house style and alt text in the post language, added to the Media Library.
* WooCommerce product descriptions and Elementor widgets.
* A history of everything the AI wrote, stored on your site, with a retention setting and WordPress personal data export and erasure.

= For developers =

Filters and actions for the head output, titles, robots, schema graph, breadcrumbs, sitemaps, hreflang, audit checks, AI tools and email reports. Developer docs: https://statuteseo.com/docs/.

== Installation ==

1. In your WordPress admin, go to **Plugins > Add New Plugin**, search for "Statute SEO", then click **Install Now** and **Activate**. Or upload the plugin zip from **Plugins > Add New Plugin > Upload Plugin**.
2. Follow the setup wizard: choose the post types to optimise and, if you used another SEO plugin, import its data.
3. Go to **Statute SEO > Modules** and check which modules are on. Turn on extras such as Local SEO or Image SEO, and turn off any you do not need.
4. Review **Statute SEO > Settings**, starting with Titles & Meta.
5. Optional: to use the AI tools, go to **Statute SEO > AI** and click Connect.

== Frequently Asked Questions ==

= Do I need a Statute Cloud account? =

No. The SEO editor, scores, schema, sitemaps, redirects, site audit and every other non-AI feature work without an account. Statute Cloud is only needed for the AI tools, rank tracking and Google Search Console reports.

= Why do I not see a feature after installing? =

Some modules start off, such as Local SEO, Image SEO and Role Manager. Turn them on in **Statute SEO > Modules**. If you saved the module list before, only the modules you chose are on.

= Can I move from Yoast SEO, Rank Math or All in One SEO? =

Yes. Go to **Statute SEO > Status & Tools > Migrations**, or use the migration step of the setup wizard. Statute SEO also imports from SEOPress and SureRank.

= Does Content AI publish anything on its own? =

No. Inline commands, writing tools and chat only change your post when you click Replace, Insert or a similar button. The article wizard saves drafts and never publishes.

= Where is the Content AI history stored? =

On your own site, in your WordPress database: what was asked, what the AI wrote, and the chats. You choose how long it is kept in the AI settings on **Statute SEO > AI**, and it is included in **Tools > Export Personal Data** and **Tools > Erase Personal Data**. Statute Cloud keeps no copy of your prompts or of what it wrote after the run. A run that finishes in the background is the exception: its input waits on Statute Cloud for at most 30 minutes, and what it wrote is kept only until your site has received it, or for at most about 7 hours if your site cannot be reached.

= Does it work with WooCommerce? =

Yes. The WooCommerce module turns on by itself while WooCommerce is active and adds product titles, Open Graph product tags and Product schema. Statute SEO replaces WooCommerce's own structured data so products are not marked up twice.

= What data does Statute SEO send to other services? =

Instant Indexing is off by default. Once you turn it on in **Statute SEO > Modules**, it submits the address of each post, page or other item of a chosen post type that you publish, update or unpublish to IndexNow; turn the module off to stop it. Nothing is sent to Statute Cloud until you connect the site. Everything else that leaves your site, such as the AI tools, runs only after you connect Statute Cloud. See External services below for every remote request, what it sends and when.

= What happens to my data when I delete the plugin? =

By default your SEO data is kept, so you can reinstall without losing work. To remove all of it, turn on **Delete all data on uninstall** in **Statute SEO > Settings > General** (Danger zone) before deleting the plugin. With that setting on, deleting the plugin also stops rank tracking for the site and asks Statute Cloud to revoke the site's access token.

= Which third-party libraries does it bundle? =

* Action Scheduler 4.2.0 (GPL-3.0-or-later): https://github.com/woocommerce/action-scheduler
* Compiled into `assets/dist/`, with dependencies pinned in `package-lock.json`: Vue 3.5.45 (MIT) https://github.com/vuejs/core, Pinia 2.3.1 (MIT) https://github.com/vuejs/pinia, Ant Design Vue 4.2.6 and its icons 6.1.0 (MIT) https://github.com/vueComponent/ant-design-vue, axios 1.21.1 (MIT) https://github.com/axios/axios, DOMPurify 3.4.18 (MPL-2.0 or Apache-2.0) https://github.com/cure53/DOMPurify
* Inter, JetBrains Mono and Playfair Display fonts, Fontsource 5.2.8 (SIL OFL 1.1) https://fontsource.org, in `assets/fonts/` with their licence texts.

= Where is the documentation? =

The user guide is at https://statuteseo.com/docs/.

== External services ==

Each service below says what is sent and when.

= Statute Cloud (statuteseo.com) =

Operated by Statute SEO; runs the AI tools, Content AI, rank tracking and Search Console. Terms of service: https://statuteseo.com/terms/. Privacy policy: https://statuteseo.com/privacy/.

* **Connecting** (connect.statuteseo.com): when an administrator clicks Connect, the browser goes to Statute Cloud to sign in or register with the site address, the return and results addresses and a one-time code, which the site exchanges for an access token it refreshes when it expires. On disconnect, or on deleting the plugin with **Delete all data on uninstall** on, the site stops rank tracking and asks Statute Cloud to revoke the token.
* **AI tools** (api.statuteseo.com): when a user runs a tool; on publishing a post without a title and description, if **Generate a missing title and description on publish** is on (off by default); and, free, when a published post's generated social image needs a new title, background or design. Depending on the tool: the post ID, type, address, title, content, excerpt, SEO title and description, focus keywords and default voice profile; your other published posts' titles and addresses (internal links); the image file or address (alt text); the post ID, title, site name, colours, logo address and background image address (social image); the title, focus keyword, excerpt and post type (AI social image background); a seed keyword, country and language (keyword research and content briefs); or the site address (cloud audit). Results return to the site's REST API. A social image preview is shown from Statute Cloud and saved to the Media Library only if you use it.
* **Content AI writing** (api.statuteseo.com): when a user runs an inline command, writing tool, custom template, the article wizard, chat, Learn from my posts or product copy. The site gets a single-use ticket, sending the action, quality, language, word limit, voice profile, the origins (scheme, host, port) of the home and WordPress addresses, to allow the browser stream, a hash of the user ID keyed with a site secret (never the ID itself) and the input: the selected text or text before the cursor, the tool's fields, a custom template's instructions, the keyword, brief and outline (article wizard), the post title, content, focus keyword, failing SEO checks, site name, tagline and last 20 messages (chat), the product name, attributes, categories, price and descriptions (product copy), or the title and text of 3 to 5 posts you pick (Learn from my posts). The browser then streams the text. If that fails and the user chooses Run in the background, the site sends the same request as a job with the post ID and gets the result on its REST API. Statute Cloud keeps only billing and usage records (word counts, credits, timing), except that a background run's input waits at most 30 minutes and its result until the site receives it, at most about 7 hours.
* **AI images** (api.statuteseo.com): when a user generates images: the description, style, shape, number of options, look (scene or title poster), the Use my words exactly choice, post language, house style notes and brand colours and, unless Use my words exactly is on, the post context: the title, first focus keyword, excerpt or start of the content and post type, an article wizard section's heading and text, or a WooCommerce product's name, categories and short description. Links expire after 15 minutes; only the picked option is downloaded into the Media Library.
* **Account** (api.statuteseo.com): the plan and credit balance, shown in the admin.
* **Rank tracking** (api.statuteseo.com): the keywords you track, with the country and language.
* **Hub sync** (hub.statuteseo.com): while connected, daily and when you click Sync: the WordPress and plugin versions, edition, average SEO score and counts of posts missing meta, low-score posts, audited posts and broken links. The first sync registers the site with its name. No content or personal data, unless an add-on adds fields through the `statute_seo_hub_telemetry` filter.

= Google Search Console, through Statute Cloud =

To connect, an administrator grants access at Google and Statute Cloud stores the token. The plugin asks Statute Cloud, never Google, for the property's clicks, impressions, queries, pages and index coverage when the Search Console page opens and in a daily sync. Google terms of service: https://policies.google.com/terms. Google privacy policy: https://policies.google.com/privacy.

= AI providers, through Statute Cloud =

Statute Cloud, never the plugin, sends the requests above to these providers.

* **AI tools** (titles and descriptions, keywords, readability, internal links, optimize, FAQs, image alt text, keyword research, content briefs and the cloud audit) go to Google Gemini, to OpenAI only if Gemini fails, and to Anthropic Claude only if both fail. Post content is stripped of HTML and of anything that looks like an email address, phone number or card number first.
* **Content AI writing** goes to Gemini at Standard quality or to Claude at Premium quality, never to another provider.
* **AI images** use only Gemini: it writes the prompt from the description, post context, house style and language, makes the images from the prompt, style and shape, and reads back a title poster's text. Statute Cloud keeps the images 24 to 26 hours.

Terms and privacy: Gemini https://ai.google.dev/gemini-api/terms and https://policies.google.com/privacy; OpenAI https://openai.com/policies/terms-of-use and https://openai.com/policies/privacy-policy; Anthropic https://www.anthropic.com/legal/commercial-terms and https://www.anthropic.com/legal/privacy.

= Search research, through Statute Cloud =

For article wizard research and live keyword data in keyword research and content briefs, Statute Cloud sends the keyword, country and language to DataForSEO for search results and related questions. For the article wizard it then reads up to 10 ranking public pages as "StatuteBot/1.0", respecting robots.txt, and keeps their text for 24 hours. The plugin contacts neither. DataForSEO terms: https://dataforseo.com/terms-of-service. DataForSEO privacy policy: https://dataforseo.com/privacy-policy.

= IndexNow (api.indexnow.org) =

Nothing is sent until you turn on Instant Indexing in **Statute SEO > Modules**, which creates the site's IndexNow key and key file. While it and automatic submission are on, the plugin sends the host name, key, key file address and URLs about 30 seconds after an item of a chosen post type (posts, pages and Elementor landing pages by default) is published, updated or unpublished, and when you submit URLs by hand. IndexNow shares them with participating search engines. Turn the module off, or change its post types, to stop. Terms: https://www.indexnow.org/terms. Privacy policy (Microsoft, which operates api.indexnow.org): https://privacy.microsoft.com/privacystatement.

= Requests to your own site and to linked pages =

* Broken link detection (on by default, in **Statute SEO > Settings**) sends a plain HEAD or GET request, with the user agent "Statute SEO Broken Link Checker", to each link in your content when a post is saved and in a daily scan, including other websites unless external link checking is off.
* The SEO audit and Site Auditor load your pages, sitemap and images, including images hosted elsewhere.

== Development and source code ==

The complete, human-readable source code for Statute SEO is in the public WordPress.org SVN repository for this plugin:

* **Browse source:** https://plugins.trac.wordpress.org/browser/statute-seo/trunk/
* **SVN checkout:** `svn checkout https://plugins.svn.wordpress.org/statute-seo/trunk/ statute-seo`

The `trunk/` directory contains:

* `src/PHP/`: the PHP code (PSR-4 autoloaded, plain readable PHP).
* `assets/js/` and `assets/css/`: the Vue 3 and JavaScript sources for the admin screens, the SEO drawer and the writing tools, compiled into the minified files under `assets/dist/`.
* `package.json`, `package-lock.json`, `vite.config.js` and `composer.json`: the build configuration needed to reproduce the `assets/dist/` files.
* The current `assets/dist/` build, with a source map (`*.js.map`) beside every script.

To rebuild `assets/dist/` from a `trunk/` checkout:

1. Run `composer install --no-dev` to install the PHP dependencies (the autoloader and Action Scheduler).
2. Run `npm ci` to install the JavaScript build dependencies pinned in `package-lock.json`.
3. Run `npm run build` to regenerate `assets/dist/` from `assets/js/` and `assets/css/`. Run `npm run dev` for the Vite development server.

= How files under `assets/dist/` map to readable source =

Each minified script has a source map beside it (for example `assets/dist/js/dashboard.min.js` with `assets/dist/js/dashboard.min.js.map`), which browser developer tools use to show the original source line by line. The entry points are listed in `vite.config.js`:

* `assets/dist/js/<entry>.min.js`: one admin screen or editor integration. Source: `assets/js/entries/<entry>.js` (for example `dashboard.min.js` comes from `assets/js/entries/dashboard.js`). Entries: `dashboard`, `site-auditor`, `status-tools`, `modules`, `ai`, `settings`, `onboarding`, `search-console`, `redirections`, `list-table-scores`, `media-alt-text`, `writing-block-editor`, `writing-classic`, `writing-elementor`, `writing-product`.
* `assets/dist/js/statute-seo-drawer.min.js`: the SEO drawer. Source: `assets/js/seo-drawer/main.js`.
* `assets/dist/js/writing-tinymce.min.js`: the Content AI button of the classic editor. Source: `assets/js/writing/classic/tinymcePlugin.js`.
* `assets/dist/js/<name>-<hash>.min.js`: shared chunks that Vite splits out when two or more entry points import the same module. They hold only code from `assets/js/` and the bundled libraries listed in the FAQ (from `node_modules/`).
* `assets/dist/css/<name>.min.css`: CSS compiled from `assets/css/design-system.css` and the styles in the Vue single-file components under `assets/js/`.

== Screenshots ==

1. The SEO drawer in the block editor: SEO score, search preview and SEO title.
2. The SEO score checks: what passes and what still needs work.
3. The dashboard: Authority Score, credits and what to fix first.
4. The Site Auditor: site health and issues grouped by severity.
5. The AI page: credits, your Statute Cloud account and the AI tools.
6. Keyword research in the SEO drawer: volume, difficulty and intent, added to focus keywords in one click.
7. Title and description templates with a live search preview.
8. XML sitemap settings.
9. Add a redirect: 301, 302, 307, 410 or 451.
10. Structured data in the Schema tab, with a live JSON-LD preview.

== Changelog ==

= 1.0.0 =
Initial release.

* SEO editor: one SEO drawer for posts, pages, terms and users, with search preview, SEO title and description, up to five focus keywords, and Social, Advanced, Schema and Links tabs.
* SEO score: 42 SEO and readability checks with a live checklist, readability word lists in six languages, and SEO columns, filters and bulk audits on the list screens.
* Titles and meta: templates, homepage settings, robots meta, Open Graph and X cards, breadcrumbs, site verification and link options.
* Schema: one JSON-LD graph per page, per-post schema types and FAQPage schema from FAQ sections.
* Sitemaps and indexing: XML sitemaps, robots.txt editor, llms.txt, crawl optimisation and IndexNow instant indexing.
* Redirects and 404s: redirect rules with hit logs, automatic redirects on slug change and optionally on deletion, and a 404 Monitor.
* Dashboard and site audit: Authority Score, action items, trends, a full site audit, broken link detection and email reports.
* Tools: modules, setup wizard, Role Manager, logs, scheduled actions, and settings import and export.
* Importers for Yoast SEO, Rank Math, All in One SEO, SEOPress and SureRank.
* Integrations: WooCommerce, Local SEO, multilingual hreflang, bbPress, BuddyPress, Web Stories and AMP.
* Statute Cloud (optional): AI optimize, title and description suggestions, keyword research, content briefs, readability analysis, FAQ generator, social images, internal link suggestions, image alt text, cloud audit, rank tracking and Google Search Console reports.
* Content AI (optional, with Statute Cloud): inline commands, 45 writing tools and custom templates, an article wizard with live search research, chat, voice profiles, AI images, WooCommerce product copy, Elementor support and a history stored on your site.
* Developer hooks for head output, schema, breadcrumbs, sitemaps, audits and AI tools.

== Upgrade Notice ==

= 1.0.0 =
Initial release.
