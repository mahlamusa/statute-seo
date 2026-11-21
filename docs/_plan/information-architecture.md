# Statute SEO docs: information architecture

Companion to `feature-inventory.md` (feature IDs `F-x.y`, known gaps in its §14). Built 2026-11-14.

- Docs root: `docs/<category-slug>/<article-slug>.md`; screenshots `docs/_media/<category>--<article-slug>--<nn>-<what>.png`.
- KB target: Licensio Knowledge Base, post type `licensio_article`, taxonomies `licensio_category` (= folder) and `licensio_tag` (= `tags`). Category `order` front matter = position in category.
- `BASE` = `http://statute-seo-ba6544-statute.localhost:8003`. Demo content on the test site: post **244** ("Post 138", `BASE/post-138/`), page **245** ("Support", `BASE/support/`), category term **1** ("Uncategorized"). Product **248** is titled "Statute SEO Pro": do not screenshot it; WP5 creates a "Docs demo: product" WooCommerce product instead.

## 1. Writer conventions (all packages)

1. Document only what the code does (inventory). Never document a §14 gap as working; if an article touches one, say plainly what does and doesn't happen, or leave it out.
2. `plan` is `free` or `statute-cloud` only. There is no Pro product in this plugin. Where a tool needs a minimum Statute Cloud plan (Solo for content brief, internal links, cloud audit, social image, live keyword data, rank tracking), say so in the body.
3. Credits only, never money. Costs come from inventory §0.1.
4. Names: Statute SEO, Statute Cloud, Hub. Never "Connect". Search Console data "goes through Statute Cloud".
5. UK spelling in prose; UI labels quoted verbatim (they use US "Optimize").
6. A fresh install switches on Sitemap, Rich Snippet, Redirections, 404 Monitor, Site Auditor, Link Counter and Content AI writer. Local SEO, Image SEO, Role Manager and Instant Indexing stay off, and the integration modules (WooCommerce, ACF, AMP, bbPress, BuddyPress, Web Stories) are on while their partner plugin is active unless switched off. Module articles for a module that is off by default start with "Statute SEO > Modules, switch on X"; articles for a module that is on by default say so and how to switch it off.
7. Menu paths as `Statute SEO > Settings > Titles & Meta`.
8. Test site rules (from the brief): do not disconnect Statute Cloud, buy, top up or touch the Hub account. One credit-spending run per tool, WP3 only. Record settings before changing them and restore them. Modules on the test site today: `seo-analysis, sitemap, redirections`. Any writer may switch a module **on**; switch off only modules you switched on, when your package is done. Never switch off those three.
9. **Cannot be captured on the test site** (use words, or the existing artwork noted):
   - Not-connected Statute Cloud states (AI page connect view, "Connect Statute Cloud for free" cards, Search Console "Statute Cloud connection required"): the site must stay connected. Describe them in text.
   - Importer runs: no Yoast/Rank Math/AIOSEO/SEOPress/SureRank installed. Capture the Migrations tab empty/detected state only; plugin logos exist in `assets/images/migration/`.
   - bbPress, BuddyPress, Web Stories, AMP, ACF integrations: the plugins are not installed. Capture the Modules page card showing "Missing: …".
   - Onboarding: the wizard is hidden but reachable at `BASE/wp-admin/admin.php?page=statute-seo-onboarding`; the Post Types step saves `optimization.post_types` on Continue (record the value first and restore it) and the Migration step can start an import (do not click Import). "Go to Dashboard" only sets the onboarding-complete flag, which is already set.

## 2. Categories

Six slugs are already seeded by the theme (`themes/statute-seo-theme/inc/knowledge-base.php`, `sst_seed_docs()`) with icons and term order 1–6 (getting-started, titles-meta-and-schema, sitemaps-and-indexing, statute-cloud-and-credits, ai-tools, switching-plugins); the slugs are kept exactly. The order below differs: whoever loads the KB must update the `META_ORDER` term meta (the seeder only sets it for new terms) or accept the seeded order.

| Order | Slug (folder) | Title | Description | Seeded by theme | Replaces brief's suggestion |
|---|---|---|---|---|---|
| 1 | getting-started | Getting started | Install, first settings and the setup wizard. | yes | getting-started |
| 2 | dashboard | Dashboard and site audit | Your site's SEO health, action items and full-site audits. | new | dashboard |
| 3 | editor | The SEO editor | The SEO drawer, focus keywords, the SEO score and its checks. | new | editor |
| 4 | titles-meta-and-schema | Titles, meta and schema | Templates, overrides and structured data. | yes | schema |
| 5 | sitemaps-and-indexing | Sitemaps and indexing | Sitemaps, robots rules, IndexNow and llms.txt. | yes | sitemaps-indexing |
| 6 | redirects | Redirects and 404s | Redirect rules, automatic redirects and the 404 monitor. | new | redirects |
| 7 | modules | Modules | Turn features on and off. | new | modules |
| 8 | settings-and-tools | Settings and tools | General settings, broken links, email reports, permissions, logs and backups. | new | (new) |
| 9 | statute-cloud-and-credits | Statute Cloud and credits | Connecting, plans, packs and what each action costs. | yes | statute-cloud |
| 10 | ai-tools | AI tools | Optimize, bulk meta, alt text, FAQ, briefs and links. | yes | ai-tools |
| 11 | rank-tracking | Rank tracking | Track Google positions for your keywords. | new | rank-tracking |
| 12 | search-console | Search Console | Clicks, impressions, queries and index coverage from Google. | new | search-console |
| 13 | integrations | Integrations | WooCommerce, local business, multilingual and other plugins. | new | (new) |
| 14 | switching-plugins | Switching plugins | Import from Yoast, Rank Math, AIOSEO and others. | yes | migration |
| 15 | troubleshooting | Troubleshooting | Fixes for common problems and error messages. | new | troubleshooting |
| 16 | developers | Developers | Hooks, filters, template tags and data reference. | new | developers |

## 3. Controlled tags (`licensio_tag`)

Use only these slugs (2 to 4 per article):

`setup`, `settings`, `modules`, `dashboard`, `site-audit`, `editor`, `seo-score`, `keywords`, `titles`, `meta-description`, `schema`, `social`, `breadcrumbs`, `robots`, `sitemap`, `indexnow`, `llms-txt`, `redirects`, `404`, `broken-links`, `ai`, `credits`, `bulk`, `media`, `readability`, `search-console`, `rank-tracking`, `woocommerce`, `local-seo`, `multilingual`, `migration`, `email-reports`, `permissions`, `performance`, `hooks`, `troubleshooting`, `content-ai`, `privacy`.

No plan tags (`plan` is its own front-matter field).

## 4. Work packages

Each package is whole categories. Credit-spending runs are all in WP3. Module toggles are mostly in WP1 (modules), WP4 (sitemaps, redirects) and WP5 (integrations).

| Package | Categories | Articles |
|---|---|---|
| WP1 | getting-started, dashboard, modules, settings-and-tools | 25 |
| WP2 | editor, titles-meta-and-schema | 24 |
| WP3 | statute-cloud-and-credits, ai-tools | 26 |
| WP4 | sitemaps-and-indexing, redirects, rank-tracking, troubleshooting | 24 |
| WP5 | integrations, switching-plugins, search-console, developers | 25 |
| | **Total** | **124** |

## 5. Article list

Columns: order · slug · title · plan · scope · covers · screens (A = admin 1440×900, F = front end 1280 + 390 where useful) · package.

### getting-started (WP1)

| # | Slug | Title | Plan | Scope | Covers | Screens | WP |
|---|---|---|---|---|---|---|---|
| 1 | install-statute-seo | Install and activate Statute SEO | free | Install from Plugins, activate, land in the setup wizard; requirements. | F-1.9 | A `BASE/wp-admin/plugins.php` (Statute SEO row) | WP1 |
| 2 | setup-wizard | Run the setup wizard | free | Welcome, post types, import step, finish; skip and rerun. | F-1.9, F-3.3 | A `BASE/wp-admin/admin.php?page=statute-seo-onboarding` (each of 4 steps) | WP1 |
| 3 | tour-of-statute-seo | A quick tour of the Statute SEO menu | free | Each menu item and what lives there; top bar Sync and Submit URLs; which items appear only with modules. | F-1.1–F-1.8, F-1.10 | A `BASE/wp-admin/admin.php?page=statute-seo` (menu expanded + top bar) | WP1 |
| 4 | turn-on-core-modules | Turn on the modules you need | free | Why everything is off at first; recommended first modules (Sitemap, Site Auditor, Redirections, 404 Monitor). | F-1.4, F-2 | A `BASE/wp-admin/admin.php?page=statute-seo-modules` | WP1 |
| 5 | set-site-titles-and-homepage | Set your site name, separator and homepage meta | free | Titles & Meta essentials for day one; check result in page source. | F-3.2 | A `BASE/wp-admin/admin.php?page=statute-seo-settings#titles`; F view-source of `BASE/` (`<title>`, description) | WP1 |
| 6 | optimise-your-first-post | Optimise your first post | free | Open the SEO drawer, add a focus keyword, title and description, read the checklist, save, watch the score. | F-4.1, F-4.2, F-4.8 | A `BASE/wp-admin/post.php?post=244&action=edit` (score chip, drawer General tab) | WP1 |
| 7 | connect-statute-cloud | Connect your site to Statute Cloud | statute-cloud | Short version: why, pricing link, connect button, approve, back in WordPress. Links to the full article in statute-cloud-and-credits. | F-8.1 | A `BASE/wp-admin/admin.php?page=statute-seo-ai` (connected credit meter + account card); not-connected state in text | WP1 |
| 8 | run-your-first-site-audit | Run your first site audit | free | Turn on Site Auditor, run, read health and issues. | F-1.3, F-2.13 | A `BASE/wp-admin/admin.php?page=statute-seo-site-auditor` | WP1 |
| 9 | first-week-checklist | Your first-week SEO checklist | free | Ordered checklist linking to sitemap, Search Console, redirects, social defaults, AI. | (index) | none | WP1 |

### dashboard (WP1)

| # | Slug | Title | Plan | Scope | Covers | Screens | WP |
|---|---|---|---|---|---|---|---|
| 1 | dashboard-overview | The Statute SEO dashboard | free | Hero health, KPIs, AI card, pages table. | F-1.1 | A `BASE/wp-admin/admin.php?page=statute-seo` (full + hero crop) | WP1 |
| 2 | action-items | Work through action items | free | "Up next" items, Fix buttons, the filtered post list and Clear filter. | F-1.1, F-4.9 | A dashboard Up next card; A `BASE/wp-admin/edit.php?seo_filter=missing_meta` | WP1 |
| 3 | score-and-traffic-trends | Read your score and traffic trends | free | Daily snapshots, week/month/quarter, Search traffic chart needs Search Console. | F-1.1, F-9.8 | A dashboard Trends card | WP1 |
| 4 | site-auditor | Audit your whole site | free | Run/cancel, progress, health, Critical/Warnings/Info, broken-link pages, optimise from the audit. | F-1.3, F-1.7a, F-11 | A `BASE/wp-admin/admin.php?page=statute-seo-site-auditor` (results, issue list, broken links card) | WP1 |

### modules (WP1)

| # | Slug | Title | Plan | Scope | Covers | Screens | WP |
|---|---|---|---|---|---|---|---|
| 1 | manage-modules | Turn modules on and off | free | Modules page, Enable all, Settings links, "Missing: X", menu items that appear. | F-1.4 | A `BASE/wp-admin/admin.php?page=statute-seo-modules` (card on/off, Missing badge) | WP1 |
| 2 | module-reference | Every module at a glance | free | Table of all 17 modules: what each does, required plugin, where its settings live, link to its article. | F-2.1–F-2.16 | none | WP1 |
| 3 | image-seo | Add missing image alt and title text automatically | free | Image SEO module and format variables; difference from AI alt text. | F-2.6, F-3.8, F-5.8 | A `BASE/wp-admin/admin.php?page=statute-seo-settings#image_seo`; F view-source of `BASE/post-138/` (img alt) | WP1 |
| 4 | link-counter | Count internal and external links | free | What the Link Counter stores and where it's used. | F-2.8 | A Modules card | WP1 |

### settings-and-tools (WP1)

| # | Slug | Title | Plan | Scope | Covers | Screens | WP |
|---|---|---|---|---|---|---|---|
| 1 | general-settings | General settings: links, RSS and category base | free | External link nofollow/new tab, image links, RSS before/after content and variables, strip category base (and its limits). | F-3.1, F-5.7, F-5.9, F-5.10 | A `BASE/wp-admin/admin.php?page=statute-seo-settings` (General) | WP1 |
| 2 | choose-post-types | Choose which post types to optimise | free | Optimization > Post types: scoring, list columns, sitemap. | F-3.3 | A `...settings#optimization` | WP1 |
| 3 | broken-link-detection | Find and fix broken links | free | Settings, daily batch, Site Auditor list, drawer Links tab recheck. | F-3.11, F-9.5, F-4.6 | A `...settings#broken_links`; A post 244 drawer Links tab | WP1 |
| 4 | email-reports | Get SEO summary emails | free | Turn on, recipients, frequency, send day/hour, contents, test email, unsubscribe. | F-3.15, F-9.6 | A `...settings#email_reports` | WP1 |
| 5 | role-manager | Control who can use Statute SEO | free | Role Manager module, capabilities, defaults per role, reset. | F-2.12, F-3.4, F-13 | A `...settings#permissions` (module on) | WP1 |
| 6 | import-export-settings | Back up and move your settings | free | Export groups to JSON, import with overwrite, what is never exported. | F-1.7g, F-10.6 | A `BASE/wp-admin/admin.php?page=statute-seo-status-tools&tab=import-export` | WP1 |
| 7 | logs-and-scheduled-actions | Check logs and background jobs | free | Logs filters and clearing; Scheduled Actions run/cancel; list of background jobs and when they run. | F-1.7f, F-1.7h, F-11 | A `...status-tools&tab=logs`; A `...status-tools&tab=scheduled-actions` | WP1 |
| 8 | remove-statute-seo | Uninstall Statute SEO and your data | free | Deactivate vs delete, "Delete all data on uninstall" danger zone. | F-3.23 | A `...settings` Danger zone card | WP1 |

### editor (WP2)

| # | Slug | Title | Plan | Scope | Covers | Screens | WP |
|---|---|---|---|---|---|---|---|
| 1 | open-the-seo-drawer | Open the SEO drawer | free | Block editor chip, classic editor "Edit SEO", list-row chips, terms, users; tabs; save. | F-4.1 | A `BASE/wp-admin/post.php?post=244&action=edit` (header chip + drawer); A `BASE/wp-admin/edit.php` (row chip) | WP2 |
| 2 | seo-title-and-description | Write the SEO title and meta description | free | General tab fields, variables (@), counters, search preview; front-end result. | F-4.2, F-5.1 | A drawer General tab; F view-source `BASE/post-138/` | WP2 |
| 3 | focus-keywords | Set focus keywords | free | Up to 5, primary keyword, Title/Description flags, how checks use them. | F-4.2 | A drawer focus keywords | WP2 |
| 4 | seo-score | How the SEO score works | free | Weighted checks, bands, live checklist, where scores show. | F-4.8 | A drawer header + "What needs work" | WP2 |
| 5 | seo-checks-reference | Every SEO check explained | free | All 45 checks by group: what passes, warns, fails and how to fix. | F-4.8 | A expanded checklist sections | WP2 |
| 6 | readability-and-languages | Readability checks and supported languages | free | Content readability checks, word lists en/es/fr/de/it/pt, Flesch for en/es/fr/de. | F-4.8 | A checklist Content readability | WP2 |
| 7 | social-tab | Control how posts look when shared | free | Facebook / X previews, OG and Twitter fields and fallbacks (AI image generator linked to ai-tools). | F-4.3, F-5.4 | A drawer Social tab; F view-source `BASE/post-138/` (og:*, twitter:*) | WP2 |
| 8 | advanced-tab | Canonical URL, noindex and other advanced options | free | Canonical, noindex/nofollow, H1, geo target, pillar content. | F-4.4, F-5.2, F-5.3 | A drawer Advanced tab | WP2 |
| 9 | links-tab | Check a post's links | free | Broken links for this post, recheck; internal link suggestions pointer. | F-4.6 | A drawer Links tab | WP2 |
| 10 | seo-for-terms-and-authors | SEO for categories, tags and author pages | free | Drawer for terms/users, fields saved, 0/50/100 completeness chip. | F-4.1, F-4.9, F-4.13 | A `BASE/wp-admin/edit-tags.php?taxonomy=category`; A `BASE/wp-admin/users.php` | WP2 |
| 11 | seo-columns-in-lists | SEO columns in your post lists | free | Columns, sorting by score, lazy scoring, progress banner. | F-4.9 | A `BASE/wp-admin/edit.php` | WP2 |
| 12 | bulk-seo-audit | Re-score many posts at once | free | "Run SEO Audit" bulk action (free, local). | F-4.10 | A `BASE/wp-admin/edit.php` bulk menu + notice | WP2 |

### titles-meta-and-schema (WP2)

| # | Slug | Title | Plan | Scope | Covers | Screens | WP |
|---|---|---|---|---|---|---|---|
| 1 | title-and-meta-templates | Title and meta description templates | free | Post/page templates, where they apply (and that a post without a custom title keeps the WordPress title), rewrite and capitalise toggles. | F-3.2, F-5.1 | A `...settings#titles` | WP2 |
| 2 | template-variables | Template variables reference | free | Every variable that resolves, by context (general, WooCommerce, bbPress, BuddyPress, Web Stories, image, RSS). | F-3.2, F-5.1, F-3.8 | A template chip editor | WP2 |
| 3 | homepage-seo | Homepage title, description and robots | free | Homepage card, OG homepage fields, SERP preview. | F-3.2, F-3.5 | A `...settings#titles` (SERP preview + Homepage); F view-source `BASE/` | WP2 |
| 4 | robots-meta-and-noindex | Robots meta and noindex rules | free | Global robots, advanced robots, empty taxonomies, search, paginated pages; per-post overrides. | F-3.2, F-5.3 | A Indexing & robots card; F view-source `BASE/?s=test` (noindex) | WP2 |
| 5 | archive-and-special-pages | Author, date, search and 404 page titles | free | Archive cards; what's supported. | F-3.2 | A Archive pages + Special pages cards | WP2 |
| 6 | canonical-urls | Canonical URLs | free | Automatic canonicals, per-post override, AMP args stripped. | F-5.2, F-4.4 | F view-source `BASE/post-138/` | WP2 |
| 7 | social-defaults | Default social images and profiles | free | Default OG image, Facebook URL, Twitter username; fallbacks. Card type lives in Titles & Meta > Site identity (`twitter_card_type`). | F-3.5, F-5.4 | A `...settings#social` | WP2 |
| 8 | structured-data-overview | Structured data Statute SEO adds | free | WebSite, Organization/Person, BreadcrumbList, WebPage, Article; knowledge graph type; test with Rich Results Test. | F-5.5, F-3.2 | F view-source `BASE/post-138/` (JSON-LD) | WP2 |
| 9 | schema-types-per-post | Choose a schema type for a post | free | Rich Snippet module, default article type, drawer Schema tab, each type's output (LocalBusiness per post not supported). | F-2.10, F-3.9, F-4.5, F-5.5 | A `...settings#rich_snippet`; A drawer Schema tab | WP2 |
| 10 | faq-schema | FAQ sections and FAQPage schema | free | FAQ group with class `statute-seo-faq` → FAQPage; how to add it by hand or with the AI FAQ generator. | F-5.5 | F view-source of a post with FAQ (from WP3's FAQ run, or describe) | WP2 |
| 11 | breadcrumbs | Add breadcrumbs to your theme | free | Settings, shortcode, PHP template tag, per-item label, BreadcrumbList. | F-3.1, F-5.6, F-12.1 | A `...settings` General breadcrumbs fields; F `BASE/post-138/` breadcrumbs if theme shows them | WP2 |
| 12 | webmaster-verification | Verify your site with Google and Bing | free | Verification fields; only Google and Bing tags are output. | F-3.1, F-5.2 | A General verification fields | WP2 |

### sitemaps-and-indexing (WP4)

| # | Slug | Title | Plan | Scope | Covers | Screens | WP |
|---|---|---|---|---|---|---|---|
| 1 | xml-sitemaps | Set up XML sitemaps | free | Sitemap module, URLs, what's included, items per page, images, authors, cache. | F-2.14, F-3.6, F-6.1 | A `...settings#sitemap`; F `BASE/sitemap_index.xml`, `BASE/sitemap-post-1.xml` | WP4 |
| 2 | exclude-from-sitemap | Leave content out of your sitemap | free | Exclude IDs, noindex, empty terms. | F-3.6, F-6.1 | A sitemap exclude fields | WP4 |
| 3 | submit-sitemap | Submit your sitemap to Google and Bing | free | Where to submit; robots.txt Sitemap line. | F-6.1, F-6.2 | F `BASE/robots.txt` | WP4 |
| 4 | robots-txt-editor | Edit robots.txt | free | Editor, badges, physical file, reset, default lines added. | F-1.7d, F-6.2 | A `BASE/wp-admin/admin.php?page=statute-seo-status-tools&tab=robots-txt`; F `BASE/robots.txt` | WP4 |
| 5 | llms-txt | Help AI search tools read your site with llms.txt | free | llms.txt and llms-full.txt, settings, format, exclusions. | F-3.7, F-6.3 | A `...settings#llms_txt`; F `BASE/llms.txt` | WP4 |
| 6 | instant-indexing | Notify search engines instantly with IndexNow | free | Module, key and key check, auto-submit post types, manual submit, history, response codes. | F-2.7, F-3.13, F-1.7b, F-6.4 | A `...status-tools&tab=instant-indexing` (3 sub-tabs) | WP4 |
| 7 | crawl-optimisation | Remove clutter from your page head | free | Each crawl optimisation toggle, "Enable recommended". | F-3.14, F-5.11 | A `...settings#crawl_optimization` | WP4 |

### redirects (WP4)

| # | Slug | Title | Plan | Scope | Covers | Screens | WP |
|---|---|---|---|---|---|---|---|
| 1 | create-a-redirect | Create a redirect | free | Module, Add redirect, source/target, active, position. | F-2.11, F-1.6, F-7.1 | A `BASE/wp-admin/admin.php?page=statute-seo-redirections` (list + Add modal) | WP4 |
| 2 | redirect-types | Which redirect type to use | free | 301, 302, 307, 410, 451; exact matching rules (no regex). | F-7.1 | A modal type select | WP4 |
| 3 | automatic-redirects | Automatic redirects for changed and deleted posts | free | Slug change and deleted-post settings. | F-3.16, F-7.1 | A `...settings#redirections` | WP4 |
| 4 | redirect-hits | See how often a redirect is used | free | Hit log, retention, caching. | F-7.1, F-3.16 | A View Hits modal | WP4 |
| 5 | import-export-redirects | Import and export redirects | free | JSON export/import, skipped duplicates. | F-7.1 | A Import / Export modal | WP4 |
| 6 | 404-monitor | Track 404 errors | free | Module, log modes, stats, filters, exclude patterns, limit. | F-2.1, F-3.10, F-1.7c, F-7.2 | A `...status-tools&tab=404-monitor` (logs + settings); F visit `BASE/no-such-page/` first to log one | WP4 |
| 7 | fix-404s | Turn 404s into redirects | free | Set redirect vs Promote to Redirect, bulk redirect, ignore. | F-7.2 | A Set Redirect modal; Promote action | WP4 |

### rank-tracking (WP4)

| # | Slug | Title | Plan | Scope | Covers | Screens | WP |
|---|---|---|---|---|---|---|---|
| 1 | track-keyword-rankings | Track your Google rankings | statute-cloud | Panel on AI page, country/language, add keywords or from focus keywords, history, stop tracking. Do not add new keywords beyond what is already tracked unless needed for one screen. | F-9.1 | A AI page > Rank tracking panel | WP4 |
| 2 | rankings-in-the-editor | See rankings for a post | statute-cloud | Drawer AI tab Rank tracking card. | F-4.7, F-9.1 | A drawer AI tab rank card | WP4 |
| 3 | rank-tracking-credits | Rank tracking credits and keyword limits | statute-cloud | 1 credit per 10 keywords a day, plan limits, paused/limited states. | F-9.1, §0.1 | none | WP4 |

### troubleshooting (WP4)

| # | Slug | Title | Plan | Scope | Covers | Screens | WP |
|---|---|---|---|---|---|---|---|
| 1 | sitemap-not-working | My sitemap shows a 404 | free | Module off, permalinks, cache, physical file. | F-6.1 | none | WP4 |
| 2 | title-not-changing | My SEO title doesn't show on the site | free | rewrite_title, custom title vs template, theme title support, caching. | F-5.1 | none | WP4 |
| 3 | robots-txt-not-applied | My robots.txt changes don't appear | free | Physical file, private site. | F-6.2 | none | WP4 |
| 4 | score-not-updating | The SEO score doesn't change | free | Save, technical checks fetch live page, lazy scoring, bulk audit. | F-4.8 | none | WP4 |
| 5 | ai-error-messages | AI error messages and what to do | statute-cloud | Every Cloud error message and fix. | F-8.8 | none | WP4 |
| 6 | ai-results-slow | An AI result is taking a long time | statute-cloud | Async jobs, 12 h expiry, reuse, refunds. | F-8.7 | none | WP4 |
| 7 | features-not-available-yet | Features that are not available yet | free | Only things the UI itself shows as coming soon or disabled: global search ("coming soon"), drawer Advanced tab Redirects block ("Redirect management coming soon"), Schema tab disabled fields. Dead settings and bugs stay in the issue list, not public docs. Publishing this article is a product call; confirm with the owner. | §14 | none | WP4 |

### statute-cloud-and-credits (WP3)

| # | Slug | Title | Plan | Scope | Covers | Screens | WP |
|---|---|---|---|---|---|---|---|
| 1 | what-is-statute-cloud | What is Statute Cloud? | statute-cloud | Free plugin vs paid credits service vs Hub; what needs it. | F-8 | none | WP3 |
| 2 | connect-statute-cloud | Connect your site to Statute Cloud | statute-cloud | Full flow from AI page, Dashboard card, onboarding, any AI button; free bonus credits; connect errors. | F-8.1 | A `BASE/wp-admin/admin.php?page=statute-seo-ai` (connected); not-connected in text | WP3 |
| 3 | credits-and-plans | Credits and plans | statute-cloud | Free, Pay as you go, Solo, Business, Agency; monthly vs pack credits; renewal. | F-8.4, §0.1 | A AI page Credits meter | WP3 |
| 4 | what-each-action-costs | What each AI action costs | statute-cloud | Cost table (credits, min plan); costs shown on buttons. | §0.1, F-1.2 | A AI page cost table | WP3 |
| 5 | top-up-or-upgrade | Top up credits or change plan | statute-cloud | Top up / Subscribe / Upgrade links to the Hub; credits dialog. | F-8.4 | A Credits meter buttons (do not click through to pay) | WP3 |
| 6 | disconnect-or-reconnect | Disconnect or reconnect Statute Cloud | statute-cloud | What disconnect does (untracks keywords, revokes); reconnect. | F-8.2 | A account card (do not click) | WP3 |
| 7 | site-moved | "This site's address changed": reconnect after a move | statute-cloud | Causes and fix. | F-8.3 | none | WP3 |
| 8 | sync-with-the-hub | Sync your site with the Hub | statute-cloud | Daily heartbeat, what is sent, Sync button. | F-1.10, F-8.9 | A top bar Sync button | WP3 |
| 9 | how-ai-jobs-work | How AI results arrive | statute-cloud | Async jobs, no double charge, refunds for unapplied edits. | F-8.7 | none | WP3 |
| 10 | ai-tools-page | The AI page | statute-cloud | Credits, account, tools grid, cost table, preferences. | F-1.2, F-8.6 | A `BASE/wp-admin/admin.php?page=statute-seo-ai` (full) | WP3 |

### ai-tools (WP3)

One credit-spending run per tool, on post 244 unless stated.

| # | Slug | Title | Plan | Scope | Covers | Screens | WP |
|---|---|---|---|---|---|---|---|
| 1 | ai-settings | Choose your AI settings | statute-cloud | AI settings: creativity, suggestions, length, emoji, generate on publish, history retention. Voice profiles moved to content-ai/content-ai-voice-profiles. | F-8.5 | A AI page Voices tab and AI settings card | WP3 |
| 2 | optimize-a-post | Fix failing checks with AI Optimize | statute-cloud | Save first, scope modal, cost estimate, review, revert. | F-4.7 | A drawer AI tab; A scope modal; A result | WP3 |
| 3 | bulk-optimize | Optimize many posts at once | statute-cloud | Posts list bulk action, Dashboard "Optimize low-score posts", AI page Optimize posts; 50 max; cancel. | F-4.10, F-8.11 | A `BASE/wp-admin/edit.php` bulk modal + banner | WP3 |
| 4 | ai-titles-and-descriptions | Generate a title and description with AI | statute-cloud | General tab "Generate with AI" and AI tab Content AI; apply/undo. | F-4.2, F-4.7 | A suggestion picker | WP3 |
| 5 | bulk-titles-and-descriptions | Write titles and descriptions in bulk | statute-cloud | Bulk dialog, which posts, review Accept/Reject for fields that had a value, Dashboard "Write missing descriptions". | F-4.10, F-8.11 | A bulk meta dialog + review screen | WP3 |
| 6 | generate-meta-on-publish | Fill missing meta automatically on publish | statute-cloud | Preference toggle, when it runs, cost. | F-4.12 | A preference toggle | WP3 |
| 7 | keyword-suggestions | Get related and question keywords | statute-cloud | AI tab Keywords card; add as focus keyword. | F-4.7 | A Keywords card result | WP3 |
| 8 | keyword-research | Research keywords | statute-cloud | AI page panel and drawer; AI estimates vs live data (Solo); add to focus keywords. | F-9.3 | A AI page Keyword research panel | WP3 |
| 9 | content-brief | Plan a post with a content brief | statute-cloud | Keyword + country, brief sections, create draft (Solo). Draft title "Docs demo: …". | F-9.4 | A Content brief panel result | WP3 |
| 10 | readability-analysis | Improve readability with AI | statute-cloud | Paragraph-level issues and suggestions. | F-4.7 | A Readability card result | WP3 |
| 11 | faq-generator | Add a FAQ section with AI | statute-cloud | Generate, edit, insert; FAQPage schema result. | F-4.7, F-5.5 | A FAQ card; F `BASE/post-138/` FAQ section | WP3 |
| 12 | social-image-generator | Generate a social sharing image | statute-cloud | Site defaults on AI page (template, colours, logo), drawer Social tab generate, set as image (Solo). | F-4.3, F-8.10 | A AI page Social image panel; A drawer generator | WP3 |
| 13 | internal-link-suggestions | Add internal links with AI | statute-cloud | Suggest, impact/confidence, insert, undo, reload (Solo). | F-4.6 | A Links tab suggestions | WP3 |
| 14 | ai-image-alt-text | Write image alt text with AI | statute-cloud | Media Library list view, missing-alt filter, bulk action, copy into posts. | F-4.11 | A `BASE/wp-admin/upload.php?mode=list&post_mime_type=image&statute_seo_alt=missing`; A modal | WP3 |
| 15 | cloud-audit | Check authority and backlinks with a cloud audit | statute-cloud | Site Auditor panel, metrics, top pages/keywords (Solo, 5 credits). | F-1.3a | A Site Auditor Cloud audit panel | WP3 |
| 16 | ai-tools-overview | AI tools at a glance | statute-cloud | Every AI tool, where it lives (editor, lists, Media, AI page), cost and plan. | F-8.6, §0.1 | none | WP3 |

### content-ai (Content AI, spec 061)

| # | Slug | Title | Plan | Scope |
|---|---|---|---|---|
| 1 | content-ai-overview | Content AI overview | statute-cloud | Features, where to find them, module and permissions, quality, voice, language, word pricing, background fallback, privacy. |
| 2 | content-ai-inline-commands | Improve selected text with inline commands | statute-cloud | Block toolbar and TinyMCE Content AI, the 11 commands, preview buttons, keyboard. |
| 3 | content-ai-writing-tools | Use the writing tools | statute-cloud | AI page Write tab and drawer Write tab, tool form, result buttons, the built-in catalogue. |
| 4 | content-ai-custom-templates | Create custom templates | statute-cloud | Templates tab, fields, placeholders, export and import. |
| 5 | content-ai-article-wizard | Write an article with the article wizard | statute-cloud | Entry points, Place, Brief, Research, Title, Outline, Write, Extras, Summary, resume. |
| 6 | content-ai-chat | Chat with AI about your post | statute-cloud | Drawer Chat tab, starter prompts, reply buttons, context, conversations. |
| 7 | content-ai-voice-profiles | Set up voice profiles | statute-cloud | Voices tab, fields, default, Learn from my posts, which tools use which voice. |
| 8 | content-ai-images | Create images with AI | statute-cloud | Media window tab, drawer Image section, wizard images, what is saved, errors. |
| 9 | content-ai-history | Find what the AI wrote in your history | statute-cloud | History tab, editor history, retention, personal data export and erase, what Statute Cloud keeps. |
| 10 | content-ai-woocommerce | Write product copy for WooCommerce | statute-cloud | Product bars, product facts, Product tools, supported editors. |
| 11 | elementor | Write with Content AI in Elementor | statute-cloud | Widget commands, drawer from page settings, wizard in Elementor. |

### integrations (WP5)

| # | Slug | Title | Plan | Scope | Covers | Screens | WP |
|---|---|---|---|---|---|---|---|
| 1 | woocommerce-seo | WooCommerce SEO | free | Module, product/category/shop title formats, Product OG, Product schema, noindex cart/checkout/account. | F-2.15, F-3.17, F-5.4, F-5.5 | A `...settings#woocommerce` (module on); F view-source of the "Docs demo: product" page (product JSON-LD, og:type product) | WP5 |
| 2 | local-seo | Local business details and schema | free | Module, business type, address, contact, hours, geo, profiles; LocalBusiness output. | F-2.9, F-3.18, F-5.5 | A `...settings#local_seo`; F view-source `BASE/` | WP5 |
| 3 | multilingual-hreflang | Multilingual sites and hreflang | free | Supported translation plugins, what is output, which plugins keep their own hreflang. | F-5.12 | none (no translation plugin installed) | WP5 |
| 4 | bbpress-seo | bbPress forum SEO | free | Module needs bbPress; noindex forums, QAPage. | F-2.4, F-3.21, F-5.5 | A Modules card "Missing: bbPress" | WP5 |
| 5 | buddypress-seo | BuddyPress SEO | free | Member/group titles and descriptions, noindex options, schema. | F-2.5, F-3.22, F-5.5 | A Modules card | WP5 |
| 6 | web-stories-seo | Web Stories SEO | free | Title/description format, WebStory schema, replaces plugin's own tags. | F-2.16, F-3.19, F-5.13 | A Modules card | WP5 |
| 7 | amp-and-acf | AMP and ACF compatibility | free | AMP head output; ACF module status (analysis of ACF fields is not active yet). | F-2.3, F-2.2, F-3.20, F-5.13 | A Modules cards | WP5 |

### switching-plugins (WP5)

| # | Slug | Title | Plan | Scope | Covers | Screens | WP |
|---|---|---|---|---|---|---|---|
| 1 | switching-overview | Switch to Statute SEO from another SEO plugin | free | Supported plugins, where to start (wizard, Migrations tab, Modules page), data vs settings options, history, back up first. | F-1.7e, F-10 | A `BASE/wp-admin/admin.php?page=statute-seo-status-tools&tab=migrations` | WP5 |
| 2 | import-from-yoast | Import from Yoast SEO | free | What moves, what doesn't (no redirects); existing values kept. | F-10.1 | logo `assets/images/migration/` | WP5 |
| 3 | import-from-rank-math | Import from Rank Math | free | What moves; settings and module list are replaced; redirects land in the 404 Monitor. | F-10.4 | as above | WP5 |
| 4 | import-from-aioseo | Import from All in One SEO | free | What moves. | F-10.2 | as above | WP5 |
| 5 | import-from-seopress | Import from SEOPress | free | What moves. | F-10.3 | as above | WP5 |
| 6 | import-from-surerank | Import from SureRank | free | What moves; settings replaced; redirects to 404 Monitor. | F-10.5 | as above | WP5 |
| 7 | after-switching | After you switch: checklist | free | Compare titles, check redirects, sitemap, deactivate old plugin, run audit. | F-10 | none | WP5 |

### search-console (WP5)

| # | Slug | Title | Plan | Scope | Covers | Screens | WP |
|---|---|---|---|---|---|---|---|
| 1 | connect-search-console | Connect Google Search Console | statute-cloud | Needs Statute Cloud; connect Google, pick a property, "does not cover this site", disconnect. | F-9.2, F-1.5 | A `BASE/wp-admin/admin.php?page=statute-seo-search-console` (current state; do not disconnect) | WP5 |
| 2 | search-console-reports | Read your Search Console data | statute-cloud | Date ranges, KPIs, top queries/pages, refresh, cache setting, Dashboard chart. | F-9.2, F-3.12 | A Search Console page (if connected) | WP5 |
| 3 | index-coverage | Check which pages Google has indexed | statute-cloud | Index coverage sample and reasons. | F-9.2 | A coverage card (if connected) | WP5 |

### developers (WP5)

| # | Slug | Title | Plan | Scope | Covers | Screens | WP |
|---|---|---|---|---|---|---|---|
| 1 | developer-overview | Developer overview | free | Options, REST namespace, no WP-CLI or blocks, where hooks fire. | F-12.10, F-12.11, F-12.12 | none | WP5 |
| 2 | front-end-hooks | Filter titles, robots and head output | free | `statute_seo_head`, `statute_seo_title_parts`, `statute_seo_robots_directives`. | F-12.2 | none | WP5 |
| 3 | schema-graph-filter | Change or extend the JSON-LD graph | free | `statute_seo_schema_graph` with examples. | F-12.2 | none | WP5 |
| 4 | breadcrumbs-for-developers | Breadcrumbs template tag and filter | free | `statute_seo_breadcrumbs()`, markup classes, `statute_seo_breadcrumbs_items`. | F-12.1, F-12.2 | none | WP5 |
| 5 | sitemap-providers | Add your own sitemap | free | `statute_seo_sitemap_providers`, namespaces, URL entry filter. | F-12.3 | none | WP5 |
| 6 | audit-hooks | Customise SEO checks | free | Criteria and weights filters, word-list filters, image weight threshold, site audit post types. | F-12.5 | none | WP5 |
| 7 | integration-hooks | Multilingual, Cloud, jobs, email and admin hooks | free | F-12.4, F-12.6–F-12.9 hooks. | F-12.4, F-12.6–F-12.9 | none | WP5 |
| 8 | data-reference | Meta keys and options reference | free | Post/term/user meta keys and option names. | F-4.13, F-12.11 | none | WP5 |

## 6. Coverage check

| Feature IDs | Article(s) |
|---|---|
| F-1.1 | dashboard/dashboard-overview, action-items, score-and-traffic-trends |
| F-1.2 | statute-cloud-and-credits/ai-tools-page |
| F-1.3, F-1.7a | getting-started/run-your-first-site-audit, dashboard/site-auditor |
| F-1.3a | ai-tools/cloud-audit |
| F-1.4 | modules/manage-modules, getting-started/turn-on-core-modules |
| F-1.5 | search-console/* |
| F-1.6 | redirects/create-a-redirect |
| F-1.7b | sitemaps-and-indexing/instant-indexing |
| F-1.7c | redirects/404-monitor |
| F-1.7d | sitemaps-and-indexing/robots-txt-editor |
| F-1.7e | switching-plugins/switching-overview |
| F-1.7f, F-1.7h | settings-and-tools/logs-and-scheduled-actions |
| F-1.7g | settings-and-tools/import-export-settings |
| F-1.8 | getting-started/tour-of-statute-seo (+ every settings article) |
| F-1.9 | getting-started/install-statute-seo, setup-wizard |
| F-1.10 | getting-started/tour-of-statute-seo, statute-cloud-and-credits/sync-with-the-hub |
| F-2.1 | redirects/404-monitor |
| F-2.2, F-2.3 | integrations/amp-and-acf |
| F-2.4 / 2.5 / 2.16 | integrations/bbpress-seo / buddypress-seo / web-stories-seo |
| F-2.6 | modules/image-seo |
| F-2.7 | sitemaps-and-indexing/instant-indexing |
| F-2.8 | modules/link-counter |
| F-2.9 | integrations/local-seo |
| F-2.10 | titles-meta-and-schema/schema-types-per-post |
| F-2.11 | redirects/create-a-redirect |
| F-2.12 | settings-and-tools/role-manager |
| F-2.13 | dashboard/site-auditor |
| F-2.14 | sitemaps-and-indexing/xml-sitemaps |
| F-2.15 | integrations/woocommerce-seo |
| F-2 (all) | modules/module-reference |
| F-3.1 | settings-and-tools/general-settings, titles-meta-and-schema/breadcrumbs, webmaster-verification |
| F-3.2 | titles-meta-and-schema/title-and-meta-templates, template-variables, homepage-seo, robots-meta-and-noindex, archive-and-special-pages |
| F-3.3 | settings-and-tools/choose-post-types |
| F-3.4 | settings-and-tools/role-manager |
| F-3.5 | titles-meta-and-schema/social-defaults, homepage-seo |
| F-3.6 | sitemaps-and-indexing/xml-sitemaps, exclude-from-sitemap |
| F-3.7 | sitemaps-and-indexing/llms-txt |
| F-3.8 | modules/image-seo |
| F-3.9 | titles-meta-and-schema/schema-types-per-post |
| F-3.10 | redirects/404-monitor |
| F-3.11 | settings-and-tools/broken-link-detection |
| F-3.12 | search-console/search-console-reports |
| F-3.13 | sitemaps-and-indexing/instant-indexing |
| F-3.14 | sitemaps-and-indexing/crawl-optimisation |
| F-3.15 | settings-and-tools/email-reports |
| F-3.16 | redirects/automatic-redirects, redirect-hits |
| F-3.17 | integrations/woocommerce-seo |
| F-3.18 | integrations/local-seo |
| F-3.19–F-3.22 | integrations/web-stories-seo, amp-and-acf, bbpress-seo, buddypress-seo |
| F-3.23 | settings-and-tools/remove-statute-seo |
| F-4.1 | editor/open-the-seo-drawer, seo-for-terms-and-authors |
| F-4.2 | editor/seo-title-and-description, focus-keywords; ai-tools/ai-titles-and-descriptions |
| F-4.3 | editor/social-tab; ai-tools/social-image-generator |
| F-4.4 | editor/advanced-tab |
| F-4.5 | titles-meta-and-schema/schema-types-per-post |
| F-4.6 | editor/links-tab; ai-tools/internal-link-suggestions |
| F-4.7 | ai-tools/* (optimize, keyword suggestions, readability, FAQ); rank-tracking/rankings-in-the-editor |
| F-4.8 | editor/seo-score, seo-checks-reference, readability-and-languages |
| F-4.9 | editor/seo-columns-in-lists; dashboard/action-items |
| F-4.10 | editor/bulk-seo-audit; ai-tools/bulk-optimize, bulk-titles-and-descriptions |
| F-4.11 | ai-tools/ai-image-alt-text |
| F-4.12 | ai-tools/generate-meta-on-publish |
| F-4.13 | developers/data-reference |
| F-5.1 | editor/seo-title-and-description; titles-meta-and-schema/title-and-meta-templates, template-variables |
| F-5.2 | titles-meta-and-schema/canonical-urls, webmaster-verification |
| F-5.3 | titles-meta-and-schema/robots-meta-and-noindex |
| F-5.4 | editor/social-tab; titles-meta-and-schema/social-defaults |
| F-5.5 | titles-meta-and-schema/structured-data-overview, schema-types-per-post, faq-schema; integrations/woocommerce-seo, local-seo |
| F-5.6 | titles-meta-and-schema/breadcrumbs |
| F-5.7, F-5.9, F-5.10 | settings-and-tools/general-settings |
| F-5.8 | modules/image-seo |
| F-5.11 | sitemaps-and-indexing/crawl-optimisation |
| F-5.12 | integrations/multilingual-hreflang |
| F-5.13 | integrations/web-stories-seo, amp-and-acf |
| F-6.1 | sitemaps-and-indexing/xml-sitemaps, exclude-from-sitemap, submit-sitemap |
| F-6.2 | sitemaps-and-indexing/robots-txt-editor |
| F-6.3 | sitemaps-and-indexing/llms-txt |
| F-6.4 | sitemaps-and-indexing/instant-indexing |
| F-7.1 | redirects/create-a-redirect, redirect-types, automatic-redirects, redirect-hits, import-export-redirects |
| F-7.2 | redirects/404-monitor, fix-404s |
| F-8 / F-8.1–F-8.4 | statute-cloud-and-credits/what-is-statute-cloud, connect-statute-cloud, disconnect-or-reconnect, site-moved, credits-and-plans, top-up-or-upgrade |
| F-8.5 | ai-tools/ai-settings; content-ai/content-ai-voice-profiles |
| F-8.6 | ai-tools/ai-tools-overview; statute-cloud-and-credits/ai-tools-page |
| F-8.7 | statute-cloud-and-credits/how-ai-jobs-work; troubleshooting/ai-results-slow |
| F-8.8 | troubleshooting/ai-error-messages |
| F-8.9 | statute-cloud-and-credits/sync-with-the-hub |
| F-8.10 | ai-tools/social-image-generator |
| F-8.11 | ai-tools/bulk-optimize, bulk-titles-and-descriptions |
| F-9.1 | rank-tracking/* |
| F-9.2 | search-console/* |
| F-9.3 / F-9.4 | ai-tools/keyword-research / content-brief |
| F-9.5 | settings-and-tools/broken-link-detection |
| F-9.6 | settings-and-tools/email-reports |
| F-9.7 | sitemaps-and-indexing/instant-indexing |
| F-9.8 | dashboard/score-and-traffic-trends |
| F-10.1–F-10.5 | switching-plugins/import-from-* |
| F-10.6 | settings-and-tools/import-export-settings |
| F-11 | settings-and-tools/logs-and-scheduled-actions |
| F-12.1–F-12.12 | developers/* |
| F-13 | settings-and-tools/role-manager |
| §0.1 price list | statute-cloud-and-credits/what-each-action-costs, ai-tools/ai-tools-overview |
| §14 gaps | troubleshooting/features-not-available-yet (user-visible placeholders only); others raised as issues, not documented |

Unmapped features: none.

## 7. Blog candidates (longer how-tos for statuteseo.com/blog)

1. From zero to indexed: a new WordPress site's first hour with Statute SEO (wizard, modules, sitemap, Search Console, IndexNow).
2. Switching from Rank Math or Yoast without losing rankings (import, compare, redirects, after-checklist).
3. llms.txt explained: what it is, whether AI search tools use it, and how to set it up in WordPress.
4. FAQ sections end to end: generate with AI, edit, insert, check the FAQPage schema in the page source.
5. Fixing a low-scoring archive in an afternoon: Dashboard "Optimize low-score posts", bulk titles and descriptions, review.
6. Internal linking with AI: pillar pages, suggestions, and avoiding orphaned posts.
7. Local SEO for a single-location business: Local SEO module, schema, opening hours, Search Console.
8. WooCommerce product SEO: title formats, Product schema, social tags, AI alt text for product images.
9. 404s to redirects: running the 404 Monitor for a month after a redesign.
10. Rank tracking on a budget: picking keywords, credits per day, reading position changes.
