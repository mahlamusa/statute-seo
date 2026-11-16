=== Statute SEO ===
Contributors: mahlamusa
Tags: seo, schema, sitemap, redirects, ai
Requires at least: 6.4
Tested up to: 7.1
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

SEO for WordPress: titles, meta, schema, sitemaps, redirects and site audits, with optional AI tools from Statute Cloud.

== Description ==

Statute SEO gives every post, page, term and author full control of how it appears in search and on social networks, scores your content against 42 SEO and readability checks, and audits the whole site so you know what to fix next.

Everything below works on its own, with no account. The AI tools, Content AI writing, rank tracking and Google Search Console reports are optional and need a free Statute Cloud connection (see External services).

Most features are modules that you can turn on and off in **Statute SEO > Modules**. A fresh install starts with Sitemap, Redirections, 404 Monitor, Rich Snippet, Site Auditor, Link Counter and Content AI writer on. Instant Indexing is off until you turn it on. Integration modules such as WooCommerce turn on by themselves while their plugin is active.

= The SEO editor =

* One SEO drawer for posts, pages, custom post types, terms and users, opened from the block editor, the classic editor, list screens and the dashboard.
* SEO title and meta description with a live search preview and template variables.
* Up to five focus keywords per post.
* An SEO score from 0 to 100 built from 42 checks: basic SEO, title and content readability, technical checks on the live page, media and links. Readability word lists for English, Spanish, French, German, Italian and Portuguese.
* Social tab for Open Graph and X (Twitter) titles, descriptions and images, with a preview.
* Advanced tab for canonical URL, noindex and nofollow, and pillar content.
* Schema tab with a per-post schema type and a JSON-LD preview.
* Links tab with the broken links found in the post.
* SEO columns, score chips and SEO filters on the posts, terms and users lists, and a Run SEO Audit bulk action.

= Titles, meta and schema =

* Title and description templates for posts, pages, archives, search and 404 pages, and a homepage card.
* Robots meta: site-wide defaults, automatic noindex for search results, empty terms and paginated pages, and per-item overrides.
* Open Graph and X (Twitter) card tags, with site-wide social defaults.
* One JSON-LD graph per page: WebSite, Organization or Person, WebPage, BreadcrumbList, and Article types.
* Per-post schema types (Rich Snippet module): Recipe, HowTo, FAQ, Course, Event, Review, Person and SoftwareApplication.
* FAQPage schema from FAQ sections in your content.
* Breadcrumbs with the `[statute_seo_breadcrumbs]` shortcode or the `statute_seo_breadcrumbs()` template function.
* Google and Bing site verification tags.
* Link options: nofollow external links, nofollow image links, open external links in a new tab.
* Text before and after RSS feed content.

= Sitemaps and indexing =

* XML sitemaps for your post types, taxonomies, authors and images, with per-item exclusions.
* robots.txt editor that adds your sitemap and llms.txt lines.
* llms.txt and llms-full.txt for AI crawlers.
* Instant Indexing with IndexNow: automatic submission when a post is published, updated or unpublished, manual submission of up to 10,000 URLs, and a submission history.
* Crawl optimisation: remove shortlinks, RSD, WLW manifest, generator, emoji scripts, REST API and oEmbed links, adjacent post links, feed links and more from the page head.

= Redirects and 404s =

* Redirections module: 301, 302, 307, 410 and 451 rules, ordering, active toggle, hit logs and JSON import and export.
* Automatic redirects when a post slug changes, and optionally when a post is deleted.
* 404 Monitor: log 404s, see the top missing URLs, set a redirect on a log row or promote it to a redirect rule.

= Dashboard and site audit =

* Dashboard with an Authority Score, prioritised action items, score and traffic trends, and every page ranked by score.
* Site Auditor: audits every post in the background and groups issues by Critical, Warning and Info.
* Broken link detection on save and in a daily scan.
* Weekly or monthly email summary reports.

= Settings and tools =

* Role Manager to choose which roles can use each part of the plugin.
* Logs, Scheduled Actions, and settings import and export.
* Setup wizard for first-time configuration.

= Switching from another SEO plugin =

Import post, term and settings data from Yoast SEO, Rank Math, All in One SEO, SEOPress and SureRank. These names are trademarks of their owners; Statute SEO is not affiliated with them.

= Integrations =

* WooCommerce: product titles, Open Graph product tags, and Product, Offer and review schema.
* Local SEO: site-wide LocalBusiness schema with address, opening hours and profiles.
* Multilingual hreflang for WPML, Polylang, MultilingualPress, qTranslate-XT, Bogo, TranslatePress, Weglot, GTranslate and Linguise.
* bbPress, BuddyPress, Web Stories and AMP.
* Elementor 3.20 or newer: Content AI on Text Editor and Heading widgets, and the SEO drawer in the page settings, on posts, pages and Elementor landing pages. Landing pages are scored, audited and listed in the sitemap by default.

= AI tools with Statute Cloud (optional) =

Connect the site to Statute Cloud to use the AI tools. Every AI action shows its cost in credits before it runs.

* Optimize a post or many posts: fix failing checks in the title, description, keywords, content, links and image alt text, with one-click revert.
* SEO title and description suggestions, in the editor or in bulk, and optionally on publish.
* Keyword suggestions, keyword research and content briefs.
* Readability analysis.
* FAQ generator.
* Social image generator: a free branded 1200 × 630 image over the featured image, an AI background or your brand colours, previewed before you use it and kept up to date when the title or featured image changes.
* Internal link suggestions.
* AI image alt text in bulk from the Media Library.
* Cloud audit with authority and backlink data.
* Rank tracking for your focus keywords.
* Google Search Console clicks, impressions, queries, pages and index coverage.

= Content AI with Statute Cloud (optional) =

Write new content inside WordPress. Text streams into the editor as it is written, and nothing changes in your post until you choose to use it. Writing is paid for in credits by the words written, at two quality levels, Standard and Premium.

* Inline commands in the block and classic editors: Improve, Rewrite in a tone, Shorten, Expand, Simplify, Continue writing, Fix grammar and spelling, Summarize, Turn into a list, Explain with an analogy and Translate.
* A library of 45 writing tools for blog posts, products, marketing, social posts, emails, business pages and video scripts, plus custom templates of your own.
* Article wizard: from a focus keyword to a researched, SEO-ready draft, with live search research, title, editable outline, SEO set-up, FAQ, AI images and internal links. It saves drafts and never publishes.
* Chat about the post you are editing, with replies you can insert or use as the SEO title or description.
* Voice profiles, including Learn from my posts, so the AI writes in your voice.
* AI images made from what the post is about or from your description, as a scene or a title poster, with the prompt used shown and editable, a house style for every image, and alt text in the post language, added to the Media Library.
* WooCommerce product descriptions on the product screen, and Elementor widgets.
* A history of everything the AI wrote, stored on your site, with a retention setting and the WordPress personal data export and erase tools.

= For developers =

Filters and actions for the head output, titles, robots, the schema graph, breadcrumbs, sitemaps, hreflang, audit checks, AI tools and email reports. See the developer docs at https://statuteseo.com/docs/.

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

Instant Indexing is off by default. Once you turn it on in **Statute SEO > Modules**, it submits the address of each post, page or other item of a chosen post type that you publish, update or unpublish to IndexNow; turn the module off to stop it. The plugin admin also fetches the public Statute Cloud price list, which sends no site data. Everything else that leaves your site, such as the AI tools, runs only after you connect Statute Cloud. See External services below for every remote request, what it sends and when.

= What happens to my data when I delete the plugin? =

By default your SEO data is kept, so you can reinstall without losing work. To remove all of it, turn on **Delete all data on uninstall** in **Statute SEO > Settings > General** (Danger zone) before deleting the plugin. With that setting on, deleting the plugin also stops rank tracking for the site and asks Statute Cloud to revoke the site's access token.

= Where is the documentation? =

The user guide is at https://statuteseo.com/docs/.

== External services ==

Statute SEO connects to the services below. Each entry says when the request is made.

= Statute Cloud (statuteseo.com) =

Statute Cloud runs the AI tools, Content AI writing, rank tracking and the Google Search Console connection. It is operated by Statute SEO. Terms of service: https://statuteseo.com/terms/. Privacy policy: https://statuteseo.com/privacy-policy/.

* **Price list** (api.statuteseo.com): while the site is not connected, opening a plugin screen that shows AI costs (the Dashboard, the AI page, the setup wizard's last step, the Connect dialog and the AI buttons and bulk tools) fetches the public price list so the plugin can show what each action costs. No site or user data is sent. The answer is cached for an hour, or five minutes after a failure.
* **Connecting** (connect.statuteseo.com): when an administrator clicks Connect, the browser goes to Statute Cloud to sign in or register. The request carries the site address, the address Statute Cloud returns to, the address it sends results to and a one-time security code. After approval the site exchanges the code for an access token, and refreshes that token when it expires. On disconnect, and when the plugin is deleted with **Delete all data on uninstall** on, the site stops tracking its rank keywords and asks Statute Cloud to revoke the token.
* **AI tools** (api.statuteseo.com): when a user runs a tool; if you turn on **Generate a missing title and description on publish** (off by default), when a post without them is published; and when a published post whose Facebook or Twitter image is a generated social image is updated with a new title, background or design, to update that image for free. Depending on the tool, the request sends the post ID, type, address, title, content, excerpt, SEO title and description, focus keywords, the site's default voice profile, the titles and addresses of your other published posts (internal link suggestions), the image file or image address (image alt text), the post ID, title, site name, colours, logo address and background image address (social image), the title, focus keyword, excerpt and post type (AI social image background), a seed keyword with country and language (keyword research and content briefs), or the site address (cloud audit). Results are sent back to the site's REST API. A social image preview is shown in the editor from Statute Cloud, and is downloaded into the Media Library only when you choose to use it.
* **Content AI writing** (api.statuteseo.com): when a user runs an inline command, a writing tool, a custom template, the article wizard, a chat message, Learn from my posts or product copy. The site asks Statute Cloud for a single-use ticket, sending the action, quality, language, word limit, the chosen voice profile, the origins (scheme, host and port) of the site's home and WordPress addresses, so the browser stream is allowed, a hash of the WordPress user ID keyed with a secret of the site (Statute Cloud never receives the user ID itself) and the input: the selected text or the text before the cursor, the tool's form fields, a custom template's instructions, the keyword and brief and the outline (article wizard), the post title, content, focus keyword, failing SEO checks, site name and tagline and the last 20 chat messages (chat), the product name, attributes, categories, price and descriptions (product copy), or the title and text of 3 to 5 published posts you pick (Learn from my posts). The browser then posts the ticket to Statute Cloud and receives the text as it is written. If that stream fails and the user chooses Run in the background, the same request is sent from the site as a background job with the post ID, and the result comes back to the site's REST API. Statute Cloud keeps no prompts or output after the run, only billing and usage records (word counts, credits, timing). A background run's input waits for at most 30 minutes, and its result is kept only until the site has received it, or for at most about 7 hours if the site cannot be reached.
* **AI images** (api.statuteseo.com): when a user generates images, the site sends the description, style, shape, number of options, look (scene or title poster), whether to use the description exactly, the post language and the house style notes and brand colours, plus the post context: the title, first focus keyword, excerpt or start of the content and post type, the section heading and text for an article wizard section image, and the product name, categories and short description for a WooCommerce product. With Use my words exactly, no post context is sent. Statute Cloud returns links that expire after 15 minutes; only the option the user picks is downloaded from api.statuteseo.com into the Media Library.
* **Account** (api.statuteseo.com): a connected site reads its plan and credit balance to show them in the admin.
* **Rank tracking** (api.statuteseo.com): the keywords you choose to track, with the country and language.
* **Hub sync** (hub.statuteseo.com): only while connected. Once a day, and when you click Sync in the top bar, the site sends the WordPress version, plugin version and edition with the site's average SEO score and its counts of posts missing meta, low-score posts, audited posts and broken links. The first sync also registers the site with its name. The plugin itself sends no content or personal data here; add-ons can add fields through the `statute_seo_hub_telemetry` filter.

= Google Search Console, through Statute Cloud =

When a connected site's administrator connects Google Search Console, the browser goes to Google to grant access, and Statute Cloud stores the Google token. The plugin never contacts Google directly: it asks Statute Cloud for clicks, impressions, queries, pages and index coverage of the chosen property when you open the Search Console page and in a daily background sync, and Statute Cloud requests them from Google. Google terms of service: https://policies.google.com/terms. Google privacy policy: https://policies.google.com/privacy.

= Google Gemini, through Statute Cloud =

Statute Cloud uses Google's Gemini API as the first provider for every AI tool, to write Content AI text at the standard quality and to make AI images. The plugin never contacts Google: for the AI tools (titles and descriptions, keywords, readability, internal links, optimize, FAQs, image alt text, keyword research, content briefs and the cloud audit) Statute Cloud sends the request described under AI tools above, with any post content stripped of HTML and of anything that looks like an email address, phone number or card number; for writing it sends the run's input described under Content AI writing above, with no fallback to another provider; for images it sends the description, post context, house style and post language to Google to write the image prompt, sends the prompt, style and shape to Google to make the images and sends a title poster back to Google to read its text. Statute Cloud keeps the generated images for 24 to 26 hours. Gemini API terms: https://ai.google.dev/gemini-api/terms. Google privacy policy: https://policies.google.com/privacy.

= Anthropic Claude, through Statute Cloud =

Statute Cloud uses Anthropic's Claude to write Content AI text at the premium quality, and as the last fallback for the AI tools. The plugin never contacts Anthropic: for writing Statute Cloud sends the run's input described under Content AI writing above, with no fallback to another provider; for an AI tool it sends the same request it would send to Gemini, only when both Gemini and OpenAI failed to answer it. Anthropic terms: https://www.anthropic.com/legal/commercial-terms. Anthropic privacy policy: https://www.anthropic.com/legal/privacy.

= OpenAI, through Statute Cloud =

Statute Cloud uses OpenAI as the second provider for the AI tools (titles and descriptions, keywords, readability, internal links, optimize, FAQs, image alt text, keyword research, content briefs and the cloud audit). The plugin never contacts OpenAI: when Gemini fails to answer a request, Statute Cloud sends the same request to OpenAI, with the post content cleaned as described under Google Gemini above. Content AI writing and AI images are never sent to OpenAI. OpenAI terms of use: https://openai.com/policies/terms-of-use. OpenAI privacy policy: https://openai.com/policies/privacy-policy.

= Search research, through Statute Cloud =

When the article wizard researches a keyword, and for live keyword data in keyword research and content briefs, Statute Cloud asks DataForSEO for the search results and the questions people ask, sending the keyword, country and language. For the article wizard, Statute Cloud then reads up to 10 of the public pages that rank, with the user agent "StatuteBot/1.0", respecting robots.txt, and keeps their text for 24 hours. The plugin itself does not contact DataForSEO or those pages. DataForSEO terms: https://dataforseo.com/terms-of-service. DataForSEO privacy policy: https://dataforseo.com/privacy-policy.

= IndexNow (api.indexnow.org) =

The Instant Indexing module is opt-in: it is off on a new install and nothing is sent to IndexNow until you turn it on in **Statute SEO > Modules**. Turning it on creates the site's IndexNow key and key file. While the module and its automatic submission are on (for posts, pages and Elementor landing pages by default), the plugin sends the site's host name, its IndexNow key, the key file address and the URLs to submit to IndexNow. This happens about 30 seconds after a post of a chosen type is published, updated or unpublished, and when you submit URLs by hand. Turn the module off in **Statute SEO > Modules**, or change the post types in its settings, to stop automatic submissions. IndexNow shares the URLs with participating search engines. Terms: https://www.indexnow.org/terms.

= Requests to your own site and to linked pages =

* Broken link detection (on by default, in **Statute SEO > Settings**) checks the links in your content when a post is saved and in a daily scan. It sends a HEAD or GET request to each linked address, including links to other websites unless you turn off external link checking. No site data is sent beyond a standard request with the user agent "Statute SEO Broken Link Checker".
* The SEO audit and the Site Auditor load your own pages, sitemap and images, including images hosted on other sites, to check them.

== Source code and libraries ==

The scripts and styles in `assets/dist/` are built with Vite from the readable sources that ship with the plugin: `assets/js/` (the Vue apps and editor scripts) and `assets/css/`, with the build set-up in `package.json`, `package-lock.json` and `vite.config.js`. Each built script has a source map (`.map`) beside it. To rebuild, run `npm ci` and `npm run build` in the plugin folder.

Bundled third-party libraries:

* Action Scheduler 3.9.3 (GPL-3.0-or-later), https://github.com/woocommerce/action-scheduler, in `vendor/woocommerce/action-scheduler/`.
* Vue 3.5.45 (MIT), https://github.com/vuejs/core, Pinia 2.3.1 (MIT), https://github.com/vuejs/pinia, Ant Design Vue 4.2.6 and Ant Design Icons Vue 6.1.0 (MIT), https://github.com/vueComponent/ant-design-vue, axios 1.21.1 (MIT), https://github.com/axios/axios, and DOMPurify 3.4.18 (MPL-2.0 or Apache-2.0), https://github.com/cure53/DOMPurify, compiled into `assets/dist/` with their dependencies as pinned in `package-lock.json`.
* Inter, JetBrains Mono and Playfair Display fonts from Fontsource 5.2.8 (SIL Open Font License 1.1), https://fontsource.org, in `assets/fonts/` with their licence texts.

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
