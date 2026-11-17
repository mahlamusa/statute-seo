# Statute SEO feature inventory (docs source of truth)

Built 2026-11-14 from the plugin code at `main` (commit 1031242). All paths are relative to the plugin root. Feature IDs (`F-x.y`) are referenced by `information-architecture.md` for coverage. Read section 0 before writing anything.

Test site: `http://statute-seo-ba6544-statute.localhost:8003` (below: `BASE`). Active plugins there: statute-seo, woocommerce, slswc. Enabled Statute SEO modules there today: `seo-analysis, sitemap, redirections` (restore to exactly this after captures).

---

## 0. Cross-cutting facts writers must get right

- **Product names:** "Statute SEO" (free plugin), "Statute Cloud" (paid credit service), "Hub" (account dashboard). Never "Connect" in user text. The code mentions a future add-on "Statute SEO Pro" only in hooks (`src/PHP/Cloud/Hub/HubClient.php:154,392`, `src/PHP/Sitemap/SitemapProviders.php:7`); no Pro feature exists in this plugin, so use `plan: free` or `plan: statute-cloud` only.
- **All modules are OFF on a fresh install.** `modules.enabled` defaults to `[]` (`src/PHP/Settings.php:262-273`); the onboarding wizard enables none. Existing installs get `seo-analysis` switched on once (`src/PHP/Plugin.php:213-245`). So sitemaps, Site Auditor menu, Redirections menu, 404 Monitor, Instant Indexing, Local SEO, Rich Snippet etc. must be switched on in **Statute SEO > Modules** first. Every module article starts with that step.
- A module counts as enabled only when switched on **and** its required plugin is active (`src/PHP/Services/ModuleRegistry.php`).
- **Every AI feature needs Statute Cloud** (connected site + credits). Results are asynchronous (job submitted, result returns via webhook). Each AI button shows its cost in credits before it runs (`assets/js/components/ai/AiActionButton.vue`).
- **Never quote money.** Quote credits only.
- UI labels are US spelling ("Optimize", "Optimization"); quote them verbatim, write prose in UK spelling.
- **No WP-CLI commands** (no `WP_CLI::add_command` anywhere). **No blocks** (no `register_block_type`). The only shortcode is `[statute_seo_breadcrumbs]`.

### 0.1 Statute Cloud price list (public, `GET https://staging-statute-api.lindeni.dev/v1/pricing`, header `Statute-API-Version: 1`, fetched 2026-11-14)

Labels from `assets/js/pages/ai/aiCatalog.js`. "Plan" = minimum plan from `required_plans`; blank = any plan with credits.

| Action key | UI label | Credits | Min plan |
|---|---|---|---|
| optimize | Optimize a post | 1 + 1 per check fixed, max 10 | |
| generate_meta | Title and description suggestions | 1 | |
| suggest_keywords | Keyword suggestions | 1 | |
| analyze_readability | Readability analysis | 2 | |
| keyword_research | Keyword research | 1 | |
| content_brief | Content brief | 5 | Solo |
| internal_links | Internal link suggestions | 2 | Solo |
| audit | AI post audit | 1 | |
| authority_enrichment | Authority data | 1 | |
| cloud_audit | Cloud audit | 5 | Solo |
| faq | FAQ generator | 2 | |
| og_image | Social image | 1 | Solo |
| image_alt | Image alt text | 1 per image | |
| dataforseo_keywords | Keyword volumes | 1 per 10 keywords | Solo |
| dataforseo_serp | Search results snapshot | 2 | Solo |
| dataforseo_backlinks | Backlink data | 3 | Solo |
| dataforseo_keyword_ideas | Keyword ideas | 2 | Solo |
| pagespeed_analyze | PageSpeed check | 1 | |
| rank_check | Rank tracking (daily) | 1 per 10 keywords a day | Solo |

- Plans (`plan_order`): Free, Pay as you go (`payg`), Solo (`starter`, 500 credits a month), Business, Agency.
- New accounts get **100 free bonus credits**. Credit packs: 100, 500, 2000 credits.
- Rank tracking keyword limits: Free 0, Pay as you go 0, Solo 50, Business 200, Agency 1000.
- The plugin never hardcodes prices: it reads them from the account (`GET /v1/account`) once connected. Before connecting it requests nothing from Statute Cloud and shows no prices, only a link to https://statuteseo.com/pricing/ (`CloudContext::PRICING_URL`).

---

## 1. Admin menu, pages and onboarding (`src/PHP/Admin.php` `register_menu()`)

Top-level menu **Statute SEO** (slug `statute-seo`, position 25).

| ID | Menu item | URL | Capability | Shown when | Vue page |
|---|---|---|---|---|---|
| F-1.1 | Dashboard | `admin.php?page=statute-seo` | manage_options | always | `assets/js/pages/Dashboard.vue`, `pages/dashboard/DashboardAiCard.vue` |
| F-1.2 | AI | `admin.php?page=statute-seo-ai` | statute_seo_settings | always | `pages/AiPage.vue`, `pages/ai/*` |
| F-1.3 | Site Auditor | `admin.php?page=statute-seo-site-auditor` | manage_options | module `seo-analysis` | `pages/SiteAuditor.vue`, `pages/site-auditor/CloudAuditPanel.vue` |
| F-1.4 | Modules | `admin.php?page=statute-seo-modules` | manage_options | always | `pages/Modules.vue` |
| F-1.5 | Search Console | `admin.php?page=statute-seo-search-console` | manage_options | always | `pages/SearchConsole.vue` |
| F-1.6 | Redirections | `admin.php?page=statute-seo-redirections` | manage_options | module `redirections` | `pages/Redirections.vue` |
| F-1.7 | Status & Tools | `admin.php?page=statute-seo-status-tools` | statute_seo_status_tools | always | `pages/StatusTools.vue` |
| F-1.8 | Settings | `admin.php?page=statute-seo-settings` | manage_options | always | `pages/Settings.vue` |
| F-1.9 | (hidden) Setup wizard | `admin.php?page=statute-seo-onboarding` | manage_options | not in menu | `pages/OnboardingWizard.vue` |

**F-1.10 Top bar** (`assets/js/components/AppTopbar.vue`): brand, search box (placeholder "Global search — coming soon", not functional), **Sync** button ("Sync your latest site data up to Statute Cloud", disabled until connected; calls `POST /cloud/sync`, toasts "Synced to Statute Cloud." / "Sync failed."), **Submit URLs** button (disabled unless Instant Indexing module is on).

**F-1.9 Onboarding wizard.** Until option `statute_seo_onboarding_complete` is set, any `statute-seo*` page redirects admins to the wizard (`Admin.php maybe_redirect_to_onboarding()`). Steps (`assets/js/pages/onboarding/*`): Welcome → Post Types → Migration → Complete; footer Back / "Skip for now" / Continue.
1. Welcome: "Welcome to Statute SEO", bullets (AI optimization, Site auditor, Migrations), "Get Started →". Skipping marks onboarding complete.
2. Post types: "Which post types should we optimize?" saves `optimization.post_types` (default post, page).
3. Migration: "Import from another SEO plugin?" lists detected plugins with Import; "No competing SEO plugins detected."
4. Done: "Setup complete", "Run first audit" or "Configure modules", optional Statute Cloud connect block ("Optional — unlock AI optimization…"), "Go to Dashboard →".

**F-1.1 Dashboard** (`pages/Dashboard.vue`):
- Hero with health headline ("in compliance" / "needs attention" / "critical"), buttons "Run new audit", "View audit".
- KPIs: Authority Score, Optimised, Need meta, No keyword.
- "Up next — Action items, in priority" with Fix buttons; these link to the post list with `?seo_filter=` (F-4.9). Empty: "All clear".
- "Trends — Score & traffic" (week/month/quarter) from daily score snapshots (F-9.8); "Search traffic" chart needs Search Console.
- "All pages — Pages, by score": Filter, Search; columns Title, Focus keyword, SEO status, Trend; row actions open the SEO drawer or the editor.
- AI card: not connected "Connect Statute Cloud for free"; connected shows plan, "Write missing descriptions" (bulk meta), "Optimize low-score posts" (score ≤39, 50 newest per run, `pages/dashboard/dashboardAi.js`), "All AI tools".

**F-1.3 Site Auditor** (`pages/SiteAuditor.vue`; also the default tab of Status & Tools):
- Empty "No audit yet" → "Run first audit". "Full site audit", "Run new audit" / "Cancel" (confirm).
- Progress "Audit in progress — n/m", "Currently auditing: …".
- Stats: Site health (Excellent/Good/Average/Poor), Items audited, Last run; issue counts Critical / Warnings / Info.
- "Pages with broken links" table (needs broken link detection, F-9.4).
- Per-post AI optimize from the audit list.
- **F-1.3a Cloud audit panel** "Statute Cloud — Authority and backlinks": "Run cloud audit" (5 credits, Solo), metrics Authority, Backlinks, Referring domains, Organic traffic, Organic keywords; tables Top pages, Top keywords. Admins only (`src/PHP/Cloud/CloudAuditTool.php`, `SiteCloudAudit.php`, stored in option `statute_seo_cloud_audit`).
- Site audit engine: `src/PHP/Audit/SiteAuditEngine.php`, batched jobs (F-11).

**F-1.7 Status & Tools** tabs (`&tab=`):
| ID | Tab | `tab=` | Condition | File |
|---|---|---|---|---|
| F-1.7a | Site Auditor | (none) / `site-auditor` | | `SiteAuditor.vue` |
| F-1.7b | Instant Indexing | `instant-indexing` | module `instant-indexing` | `InstantIndexing.vue` |
| F-1.7c | 404 Monitor | `404-monitor` | module `404-monitor` | `Monitor404.vue` |
| F-1.7d | Robots.txt Editor | `robots-txt` | | `RobotsTxtEditor.vue` |
| F-1.7e | Migrations | `migrations` | | `Migrations.vue` |
| F-1.7f | Logs | `logs` | | `Logs.vue` |
| F-1.7g | Import / Export | `import-export` | | `ImportExport.vue` |
| F-1.7h | Scheduled Actions | `scheduled-actions` | | `ScheduledActions.vue` |

- F-1.7b Instant Indexing: sub-tabs Submit URLs ("One URL per line. Maximum 10,000 URLs per submission."), Settings (Auto-Submit Post Types, API Key with "Change Key", API Key Location with "Check Key", Reset Options, Response Code Help table), History (Time, URL, Response; filter All/Manual/Auto; Clear History).
- F-1.7c 404 Monitor: sub-tabs 404 Logs / Settings. Stats Total 404s / Active / Redirected; "Top 404 URIs"; filters; columns URI, Hits, Status, Redirect, Created, Actions; row actions Set redirect, Ignore, Delete, Promote to Redirect; bulk Redirect / Ignore / Delete; Clear All Logs. Settings: Log Mode (Simple / Advanced), Ignore Query Parameters, Exclude Patterns, Maximum Log Entries.
- F-1.7d Robots.txt: badges Virtual / Physical file present / Site is private; read-only if a physical file exists; "Save changes", "Reset to default". Stored in option `statute_seo_robots_txt_content` (`src/PHP/Frontend/RobotsTxtEditor.php`).
- F-1.7e Migrations: see F-10.
- F-1.7f Logs: filters (action, status, date range, auto-refresh), "Clear old logs" (7/30/90 days or all); columns Action, Status, Time, Data.
- F-1.7g Import / Export: export chosen setting groups as JSON ("Download Export"); import a .json (1 MB max) with overwrite confirm. Password fields never exported (`src/PHP/REST/ImportExportController.php`).
- F-1.7h Scheduled Actions: Action Scheduler jobs; Run now / Cancel / Delete (+ bulk); auto-refresh.

**F-1.4 Modules page**: "Module library — Pick your modules."; Built-in modules (Enable all / Disable all; toggle, Settings link, Active/Off, "Missing: X" when the required plugin is absent); Integrations section (integration modules + detected SEO plugins with "Import from X"). Footer tip: disabled modules are removed from the menu and stop their background jobs.

**F-1.2 AI page** (`pages/AiPage.vue`): title "AI — Write, fix and optimize with AI."
- States: unreachable ("Statute Cloud is unreachable right now…", Try again); not connected (`AiConnectView.vue`: "Connect Statute Cloud for free", "What you can do with AI" list without costs, the fixed "New Statute Cloud accounts get 100 free credits." offer, and "Connect to Statute Cloud to see credit prices" with a See pricing link (no request to Statute Cloud before connecting); non-admins see "Ask a site administrator to connect Statute Cloud."); connected.
- Connected components: **AiCreditMeter** "Credits" ("of N monthly credits left", renewal/end date, Top up / Upgrade plan / Subscribe); **AiAccountCard** "Statute Cloud account" (Email, Plan, Reconnect, Disconnect); **AiToolGrid** "AI tools" (Open / "Not available yet"); **AiCostTable** "What each action costs" ("Needs the X plan"); **AiSettings** "AI settings" (F-8.5, "Save settings"); **AiHistory** on the **History** tab (Content AI runs, when the Content AI writer module is on). OAuth errors show via `?cloud_error=`.
- Tool panels opened from the grid: Bulk titles and descriptions, Keyword research, Content brief, Rank tracking, Bulk image alt text, Social image (site-wide defaults), Internal link suggestions, FAQ generator, Cloud audit, Optimize posts (`assets/js/cloud/tools/*.js`).

**F-1.5 Search Console**: see F-9.2. **F-1.6 Redirections**: see F-7.

---

## 2. Modules (`src/PHP/Services/ModuleRegistry.php`), all OFF by default

| ID | Slug | Title | Requires | Settings link | Effect |
|---|---|---|---|---|---|
| F-2.1 | 404-monitor | 404 Monitor | — | settings#404_monitor | Logs 404s; Status & Tools tab (F-7.2) |
| F-2.2 | acf | ACF | Advanced Custom Fields | settings#acf | Intended to analyse ACF content (**non-functional**, §14) |
| F-2.3 | amp | AMP | AMP plugin | — | AMP head output |
| F-2.4 | bbpress | bbPress | bbPress | settings#bbpress | Forum titles, noindex, QAPage schema |
| F-2.5 | buddypress | BuddyPress | BuddyPress | settings#buddypress | Member/group titles, noindex, ProfilePage/Group schema |
| F-2.6 | image-seo | Image SEO | — | settings#image_seo | Fills missing img alt/title on output |
| F-2.7 | instant-indexing | Instant Indexing | — | status-tools&tab=instant-indexing | IndexNow tab + key file |
| F-2.8 | link-counter | Link Counter | — | — | Stores internal/external link counts on save |
| F-2.9 | local-seo | Local SEO | — | settings#local_seo | Site-wide LocalBusiness schema |
| F-2.10 | rich-snippet | Rich Snippet | — | settings#rich_snippet | Per-post schema types; also gates Article schema |
| F-2.11 | redirections | Redirections | — | settings#redirections | Redirections menu page |
| F-2.12 | role-manager | Role Manager | — | settings#permissions | Permissions section in Settings |
| F-2.13 | seo-analysis | Site Auditor | — | status-tools | Site Auditor menu item |
| F-2.14 | sitemap | Sitemap | — | settings#sitemap | XML sitemaps |
| F-2.15 | woocommerce | WooCommerce | WooCommerce | settings#woocommerce | Product titles, OG, Product schema |
| F-2.16 | web-stories | Web Stories | Web Stories | settings#web_stories | Story titles and WebStory schema |

---

## 3. Settings (`admin.php?page=statute-seo-settings`)

One option `statute_seo_settings` stored as `[group][key]` (`src/PHP/Settings.php`). Sidebar groups Core / Output / Tools / Integrations. URL hash jumps to a section (e.g. `#404_monitor`). Sections marked "module" disappear when that module is off. Content AI settings and voice profiles live on the AI page (F-8.5).

**F-3.1 General** (`general`, `Settings.php:804-915`): strip_category_base "Strip category base" (off); nofollow_external_links (off); nofollow_image_links (off); new_window_external_links (off, adds target=_blank + rel=noopener); breadcrumbs (on); breadcrumbs_separator (`-`); breadcrumbs_home (blank = site URL); breadcrumbs_home_label (blank = "Home"); google_verify, bing_verify, yandex_verify, baidu_verify, pinterest_verify (only Google and Bing are output, §14); frontend_seo_score (unused); rss_before_content, rss_after_content (variables `%POSTLINK%`, `%BLOGLINK%`, `%BLOGDESCLINK%`); delete_data_on_uninstall (Danger zone, off).

**F-3.2 Titles & Meta** (`titles`, `Settings.php:393-747`). SERP preview of the homepage at top. Cards:
- Posts: post_title_template (`%title% %sep% %sitename%`), post_description_template (`%excerpt%`).
- Pages: page_title_template, page_description_template (same defaults).
- Homepage: homepage_title (blank = site title; chips sitename, sep, tagline), homepage_description, homepage_robots (array), homepage_advanced_robots (array), homepage_custom_robots (unused).
- Site identity & title formatting: website_name, title_separator (`-`), rewrite_title (on), capitalize_titles (off), knowledgegraph_type (Organization / Person), twitter_card_type (`summary_large_image`).
- Indexing & robots: robots_global (blank = index, follow), advanced_robots_global, noindex_empty_taxonomies (off), noindex_search (**on**), noindex_paginated_pages (off).
- Archive pages: disable_author_archives (only removes authors from the sitemap, §14), url_author_base (unused), author_archive_title, author_archive_description, disable_date_archives (unused), date_archive_title.
- Special pages: 404_title, search_title.
- Template chips: `%title%` Post title, `%sep%`, `%sitename%`, `%excerpt%`, `%tagline%`, `%user_name%`, `%date%`, `%search_query%`. Variables that really resolve on the front end are listed in F-5.1.

**F-3.3 Optimization** (`optimization`): post_types "Post types" (post, page): which post types are scored, get list columns, and appear in the sitemap.

**F-3.4 Permissions** (only with Role Manager module): embeds the Role Manager (F-13).

**F-3.5 Social** (`social`): default_og_image, homepage_og_title, homepage_og_description, facebook_url, twitter_username.

**F-3.6 Sitemap** (`sitemap`): items_per_page (200), include_images (off), include_featured_image (on), exclude_posts (CSV IDs), exclude_terms (CSV IDs), authors_sitemap (off), html_sitemap / html_sitemap_display (unused). Section shows even when the module is off.

**F-3.7 LLM txt** (`llms_txt`, `Settings.php:1784-1834`): enabled (on), post_types (post, page), max_posts_per_type (100), include_full_txt (on), max_words_per_entry (2000), custom_about, excluded_posts.

**F-3.8 Image SEO** (`image_seo`): add_alt (on), alt_format (`%title%`), add_title (off), title_format (`%title%`). Variables `%title% %filename% %category% %sitename%`. Output needs the Image SEO module.

**F-3.9 Rich Snippet** (`rich_snippet`): default_article_type (Article / BlogPosting / NewsArticle / TechArticle); enable_product_schema (unused; WooCommerce uses its own).

**F-3.10 404 Monitor** (module): mode simple/advanced, ignore_query_params (on), exclude_patterns, log_limit (1000).

**F-3.11 Broken Link Detection** (`broken_links`): enabled (on), check_external (on), posts_per_batch (50), cache_days (7).

**F-3.12 Search Console** (`search_console`): cache_duration_hours (12).

**F-3.13 Instant Indexing** (module): enabled (on), api_key (masked), auto_submit_post_types (post, page).

**F-3.14 Crawl Optimization** (`crawl_optimization`, all off; "Enable recommended" turns on the 8 marked R): remove_shortlinks R, remove_rsd R, remove_wlw R, remove_generator R, remove_emoji R, remove_rest_api_link R, remove_oembed R, remove_adjacent R, remove_feed_links, remove_dns_prefetch, remove_global_styles (`src/PHP/Frontend/CrawlOptimization.php`).

**F-3.15 Email Reports** (`email_reports`): enabled (off), frequency weekly/monthly, recipients (one per line), send_day_of_week (Monday), send_hour (9, site time zone), include_audit_score, include_404_count, include_top_pages (all on). "Send test email" button. See §14 for a select bug.

**F-3.16 Redirections** (module): enabled (on), auto_redirect_slug_changes (on), auto_redirect_deleted (off, 301 to home), log_hits (on), log_retention_days (30), cache_redirects (on).

**F-3.17 WooCommerce SEO** (module + WooCommerce): product_title_format (`%product_name% - %sitename%`), product_desc_format (`%product_shortdesc%`), category_title_format (`%term_title% Products - %sitename%`), shop_title_format (`Shop - %sitename%`), enable_product_schema (on), enable_og_product (on).

**F-3.18 Local SEO** (`local_seo`, section always shown, output needs module): business_type (21 options, default LocalBusiness), business_name (required for output), street_address, address_locality, address_region, postal_code, address_country (US), telephone, email, price_range (only for some types), "Additional details": legal_name, description, website, geo_latitude, geo_longitude, opening_hours (one per line, e.g. `Mo-Fr 09:00-17:00`), same_as (profile URLs).

**F-3.19 Web Stories SEO** (module): title_format, description_format, enable_schema.

**F-3.20 ACF Integration** (module): analyze_fields (non-functional, §14).

**F-3.21 bbPress SEO** (module): noindex_forums, enable_schema (QAPage); forum_title/topic_title unused.

**F-3.22 BuddyPress SEO** (module): member_title, member_description, group_title, group_description, noindex_members (off), noindex_groups (off), noindex_activity (on).

**F-3.23 Danger zone**: delete_data_on_uninstall (see F-3.1; uninstall logic in `uninstall.php`).

---

## 4. Editor, SEO score, list screens and bulk actions

**F-4.1 SEO drawer** (`assets/js/seo-drawer/**`). One drawer used for posts, terms and users.
- Opens from: block editor header score chip; classic editor "Edit SEO" button under the title (`src/PHP/Admin/ClassicEditorTrigger.php`); the score chip on post, term and user list rows; the user profile "SEO" chip; Dashboard rows. Loaded on `post.php`, `post-new.php`, `edit.php`, `edit-tags.php`, `term.php`, `users.php`, `user-edit.php`, `profile.php`, Dashboard.
- Header: object type and ID, "Editing {title}", score ring and band (posts). Footer: "Unsaved changes"/"Saved", Close, "Save changes" (toast "SEO data saved"). Saving re-runs the audit.
- Tabs: General, Social, Advanced (all objects); Schema, Links, AI (posts only).

**F-4.2 General tab**: Search preview; "SEO title" (variable chips, type @ to insert; counter, 40–60 hint); "Meta description" (120–160); per-field "Generate with AI" picker (generate_meta, 1 credit); "Focus keywords" (up to 5, first is primary; Title/Description/Body flags); "What needs work" live checklist grouped Basic SEO, Additional, Title readability, Content readability, Technical, Media, Links.

**F-4.3 Social tab**: Facebook / X preview toggle; AI "Generate a social image" (og_image, Solo, 1200×630, "Set as Facebook image" / "Set as Twitter image"); OG title, OG description, OG image; Twitter title, description, image (falls back to OG). Card type selector is not saved (§14).

**F-4.4 Advanced tab**: Canonical URL; Robots noindex / nofollow; H1 tag; Geo target; Pillar content toggle. "Redirects" block is a disabled placeholder (§14).

**F-4.5 Schema tab**: Schema type (None, Article, BlogPosting, Product, FAQ, HowTo, Recipe, Event, LocalBusiness); JSON-LD preview with Copy. Output needs the Rich Snippet module for Article and the extra types (F-5.4).

**F-4.6 Links tab**: Broken link detection status for the post (Recheck all links, per-row Recheck); AI "Internal link suggestions" (internal_links, 2 credits, Solo): Suggest links, Insert / Dismiss, Undo.

**F-4.7 AI tab** (display order):
1. "AI optimize — Fix failing checks with AI": "Optimize with AI" opens scope modal (SEO title, Meta description, Focus keywords, Body content, Internal links, Image alt text, "Set a featured image if missing"; presets "SEO meta only"/"Clear"; estimated cost); "Revert last AI change" (free). Needs `statute_seo_optimizer`. Save first.
2. "Keyword research — Find keywords worth targeting" (keyword_research; Add to focus keywords).
3. "Content brief — Plan a post from the search results" (content_brief, Solo; "Create draft post from brief").
4. "Content AI — Generate meta title and description" (generate_meta; Apply / Undo).
5. "Keywords — Related, LSI, and question keywords" (suggest_keywords).
6. "Readability — Paragraph-level analysis" (analyze_readability).
7. "FAQ — Generate a FAQ section" (faq; edit Q/A, "Insert FAQ" adds a group with class `statute-seo-faq` and heading "Frequently asked questions", which outputs FAQPage schema, F-5.5).
8. "Rank tracking — Google positions" for the post's focus keywords (F-9.1).

**F-4.8 SEO score** (`src/PHP/Audit/**`). Score = weighted pass (1) / warning (0.5) / fail (0) over applicable checks (`ScoreCalculator.php`). Bands (`src/PHP/Utils/ScoreBands.php`): ≥90 Excellent, ≥70 Good, ≥50 Needs work, ≥30 Poor, <30 Critical, none "No data". 45 checks (`src/PHP/Audit/Criteria/`), weight in brackets:
- Basic SEO: keyword in SEO title (10), in meta description (8), in URL (7), near start of content (6), in content (8), content ≥600 words (6; 300–599 warning), SEO title 50–60 chars (7), meta description 120–160 (7).
- Additional: keyword in subheadings (5), image alt with keyword (4), keyword density 0.8–1.5% (6), URL ≤60 chars (4), external link (4), dofollow external link (3), internal link (5), focus keyword set (5).
- Title readability: keyword in first 20 chars of title (6), sentiment word (2), power word (2), number (2).
- Content readability: short paragraphs ≤50 words (4), rich media (4), table of contents (3), transition words ≥30% (3), Flesch reading ease ≥60 (4), passive voice ≤10% (3), sentence start variety (2), sentence length (3), subheading distribution (3).
- Technical (fetches the live page): valid JSON-LD (7), self-referencing canonical (6), not noindex (9), hreflang valid or absent (4), OG image present ≤2 MB (5), Twitter image (3), no H1 in content (6), heading hierarchy (4).
- Media: images ≤500 KB (4), all images have alt (6), featured image (4).
- Links: no broken internal links (8), not orphaned (5).
- Languages: word lists en, es, fr, de, it, pt; Flesch only en, es, fr, de (others N/A). Language from site locale.
- Lazy scoring of unscored rows (`src/PHP/Services/LazyEvaluationEngine.php`).
- Terms and users have no audit: their chip shows 100 / 50 / 0 depending on whether title and description are set.

**F-4.9 List screens**: posts list columns SEO Details, SEO Title, SEO Desc, SEO Score (sortable) for post types in `optimization.post_types` (`src/PHP/Admin/PostListTableColumns.php`); term lists and Users list get an "SEO" chip column. URL filters `?seo_filter=missing_focus_keyword|missing_meta|low_score|not_optimised` with a "SEO filter active" notice and "Clear filter" (`PostListFilters.php`, reached from Dashboard action items). Bulk progress banner on the list (`assets/js/entries/list-table-scores.js`).

**F-4.10 Bulk actions on Posts/Pages** (`src/PHP/Admin/BulkActions.php`):
- **Optimize SEO** (Cloud; optimizer capability; max 50 posts; scope modal).
- **Generate SEO titles and descriptions** (Cloud, generate_meta; dialog: fields, "Only fill empty fields" / "Also rewrite fields that fail the SEO audit", 50 per batch, estimated cost, review screen Accept / Reject / Keep current; auto-apply setting). Cancel only stops local application ("Cancelled on this site only…").
- **Run SEO Audit** (local, free).

**F-4.11 Media Library** (list view): bulk action **Generate alt text with AI** (image_alt per image; skips images with alt; option to copy new alt into posts that show the image; batches of 20) and filter "Filter by alt text: Missing alt text" (`src/PHP/Admin/MediaBulkActions.php`, `MediaAltFilter.php`). URL `upload.php?mode=list&post_mime_type=image&statute_seo_alt=missing`.

**F-4.12 Generate meta on publish** (setting, Cloud): fills a missing title/description when a post is published (`src/PHP/BulkMeta/GenerateMetaOnPublish.php`).

**F-4.13 Meta keys** (`src/PHP/Meta/MetaFields.php`): post meta `_statute_seo_title`, `_meta_description`, `_focus_keywords`, `_h1_tag`, `_geo_target`, `_pillar_content`, `_canonical_url`, `_robots`, `_advanced_robots`, `_facebook_*`, `_twitter_*`, `_breadcrumb_title`, `_exclude_sitemap`, `_schema_type`, `_schema_data`, `_brand`, `_gtin`, `_mpn`, `_score`, `_audit_data` and others. Term meta: title, description, focus keywords, canonical, robots, social, breadcrumb title, exclude sitemap. User meta: title, description, canonical, robots.

---

## 5. Front-end output (`src/PHP/Frontend/*`)

All head output hangs off action `statute_seo_head` fired on `wp_head` priority 1 (`Amp.php`). Order: robots fallback 1, schema 10, meta 20, OG 25, Twitter 30, hreflang 90.

**F-5.1 Title and meta description** (`MetaOutput.php`). Title only rewritten when `titles.rewrite_title` is on. Sources: front page (`_statute_seo_title` then homepage_title); singular (post meta, then Web Stories/Woo formats; **otherwise WordPress default title**, `MetaOutput.php:146-170`); terms (term meta, Woo category format); shop; author; date / search / 404 templates; BuddyPress. Variables that resolve: `%sitename% %site_name% %sitedesc% %tagline% %sep% %page% %searchquery% %title% %excerpt%`, plus Woo `%product_name% %product_price% %product_sku% %product_shortdesc% %product_category% %term_title%`, bbPress `%forum_title% %topic_title% %user_name%`, BuddyPress `%user_name% %user_login% %group_name% %group_description% %member_count%`, Web Stories `%poster_url%`. Description: post/term/user meta; homepage_description; Woo product description format.
**F-5.2 Canonical** replaces WordPress's; uses `_statute_seo_canonical_url` or the natural URL. **Verification tags** on front page: Google, Bing.
**F-5.3 Robots meta** (`RobotsOutput.php`, `wp_robots` filter): global, homepage, per-post/term/user; automatic noindex for empty terms, search (default), paginated pages, BuddyPress, Woo cart/checkout/account (module).
**F-5.4 Social tags**: Open Graph (`OpenGraphOutput.php`: og:locale, site_name, type, title, description, url, image + size; article times; product price/availability/brand with Woo module; profile type for authors) and Twitter cards (`TwitterCardOutput.php`: card, title, description, image; no twitter:site).
**F-5.5 JSON-LD** (`SchemaOutput.php`, single `@graph`): WebSite + SearchAction, Organization or Person publisher with logo, BreadcrumbList, WebPage; Article/BlogPosting/NewsArticle/TechArticle only when Rich Snippet module is on. Rich Snippet per-post types (`RichSnippet.php`): Recipe, HowTo, FAQ (FAQPage), Course, Event, Review, Person, SoftwareApplication, None (suppresses Article); LocalBusiness per post outputs nothing (§14). FAQ block from content → FAQPage (`FaqSchema.php`, always on). Local SEO site-wide LocalBusiness (or chosen subtype) with address, geo, hours, sameAs (`LocalSeo.php`). WooCommerce Product / Offer / AggregateOffer / AggregateRating / Review, ItemList on shop and product archives, replaces WooCommerce's own structured data (`WooCommerce.php`). bbPress QAPage; BuddyPress ProfilePage / Group; Web Stories WebStory article.
**F-5.6 Breadcrumbs** (`Breadcrumbs.php`): shortcode `[statute_seo_breadcrumbs]` or PHP `statute_seo_breadcrumbs()` (`statute-seo.php:83`); markup `nav.statute-seo-breadcrumbs`; per-item label `_statute_seo_breadcrumb_title`; also BreadcrumbList schema.
**F-5.7 Link handling** (`LinkModifier.php`): nofollow external, nofollow image links, open external in new tab.
**F-5.8 Image SEO output** (`ImageSeo.php`, module): adds missing alt/title to content, featured image and Woo product images.
**F-5.9 Category base removal** (`CategoryBase.php`; limits in §14).
**F-5.10 RSS before/after content** (`RssOutput.php`).
**F-5.11 Crawl optimisation** removals (F-3.14).
**F-5.12 Hreflang** (`src/PHP/Multilingual/*`): WPML, Polylang, MultilingualPress, qTranslate-XT, Bogo, TranslatePress, Weglot, GTranslate, Linguise; outputs `<link rel="alternate" hreflang>` + x-default and sitemap `xhtml:link` (skips plugins that output their own: TranslatePress, Weglot, GTranslate, Linguise).
**F-5.13 AMP** (`Amp.php`, module) and **Web Stories** (`WebStories.php`, module, replaces the Web Stories plugin's own meta).

---

## 6. Sitemaps, robots.txt, llms.txt, IndexNow

**F-6.1 XML sitemaps** (`src/PHP/Sitemap/*`, module `sitemap`): index `/sitemap_index.xml`; per type `/sitemap-{type}-{page}.xml`; authors `/sitemap-author-{n}.xml`; add-on providers `/{slug}-sitemap.xml`. WordPress core sitemaps disabled (`?sitemap=` → 301 to index). `X-Robots-Tag: noindex, follow`. Includes post types from `optimization.post_types`, public taxonomies, optional authors and images; lastmod only. Excludes noindex posts, `exclude_posts/terms`, `_statute_seo_exclude_sitemap`. 12 h cache, cleared on content change.
**F-6.2 robots.txt editor** (F-1.7d): applied via `robots_txt` filter; ignored if a physical file exists or the site discourages search engines. When empty, the plugin appends `Sitemap:` and `Llms-Txt:` lines.
**F-6.3 llms.txt** (`LlmsTxtOutput.php`): `/llms.txt` and `/llms-full.txt`, on by default (no module needed). Format `# Site name`, `> about`, `## Section` per post type, `- [title](url): description`; full file adds content. Leaves out noindex posts. 12 h cache.
**F-6.4 IndexNow** (module `instant-indexing`): key file `/<key>.txt`; auto-submit on publish/update/unpublish for chosen post types (batched ~30 s later, `Jobs/IndexNowBatchSubmitJob.php`); manual submit up to 10,000 URLs; history up to 1000 entries (`src/PHP/Services/IndexNowService.php`).

---

## 7. Redirects and 404s

**F-7.1 Redirections** (`src/PHP/Services/RedirectionService.php`, page F-1.6, module): types 301, 302, 307, 410, 451 (410/451 need no target); exact path match, case-insensitive, trailing slash and query string ignored, **no regex**; Position order; Active toggle; hit log (hashed IP, user agent, referer; "View Hits"); import/export JSON modal (1 MB; existing sources skipped); bulk activate/deactivate/delete; auto-redirect on slug change (default on) and deleted posts (default off, 301 to home).
**F-7.2 404 Monitor** (`src/PHP/Frontend/Monitor404.php`, F-1.7c, module): logs 404s (simple/advanced), always skips wp-admin, wp-includes, wp-content, favicon, robots.txt and static files; "Set redirect" (301/302 on the log row, served by the 404 monitor, on-site only); "Promote to Redirect" creates a real Redirections rule (needs Redirections module).

---

## 8. Statute Cloud and AI

**F-8.1 Connect** (`src/PHP/Cloud/Connector.php`, `OAuthClient.php`, `OwnershipChallenge.php`): admin clicks Connect (AI page, Dashboard AI card, onboarding Done step, any AI button's dialog) → OAuth 2.0 + PKCE on Statute Cloud → ownership check callback → back with `?cloud_connected=1` or `?cloud_error=`. Error texts in `assets/js/cloud/connectCallback.js` (`invalid_state`, `token_request_failed`, `token_exchange_failed`). Credentials encrypted in option `statute_seo_cloud_account` (rotated WordPress salts → disconnected).
**F-8.2 Disconnect / Reconnect** (AI page account card): disconnect untracks rank keywords first, revokes token, clears credentials.
**F-8.3 Site moved** (`CloudSiteUrl.php`): domain change, http→https, www switch, cloned database, Plain permalinks or renamed REST prefix blocks jobs: "This site's address or permalink settings changed since it was connected to Statute Cloud. Reconnect to keep using AI."
**F-8.4 Credits and plans** (`CloudContext.php`, AiCreditMeter, CreditsDialog): balance, monthly allowance, renewal, Top up / Subscribe / Upgrade links to the Hub; account snapshot cached 5 min.
**F-8.5 AI voice and settings** (AI page). Voice profiles (option `statute_seo_voice_profiles`; `src/PHP/Writing/VoiceProfiles.php`): up to 20, each with name, tone, audience, style notes (≤500 chars), words to use (≤10), words to avoid (≤20), reading level (simple, general, expert), writing sample (≤1,500 words) and a default flag; every AI tool sends the default profile. AI settings (`content_ai`): Creativity (balanced), Suggestions per request (3, 3–10), Output length (balanced), Allow emoji (off), Apply bulk titles and descriptions without review (off), Generate a missing title and description on publish (off), Keep Content AI history (90 days; 30, 90, 180, 365 or forever).
**F-8.6 AI tools registry** (`src/PHP/Cloud/AiToolRegistry.php`, filter `statute_seo_ai_tools`): `bulk-meta`, `keyword-research`, `content-brief`, `rank-tracking`, `bulk-alt-text`, `og-image`, `internal-links`, `faq`, `cloud-audit`, plus "Optimize posts" in JS.
**F-8.7 Jobs and results**: async webhook `POST /wp-json/statute-seo/v1/cloud-callback/{job_id}` (HMAC); pending jobs expire after 12 h; reopening a panel reuses a running job (no double charge); "taking longer than usual" messages; refunds for optimize edits that could not be applied (`Jobs/OptimizeUnappliedJob.php`). No email notifications for results.
**F-8.8 Error messages** (`src/PHP/Cloud/CloudErrorMapper.php`): not_connected, insufficient_credits ("You do not have enough Statute Cloud credits…"), plan_required ("Your Statute Cloud plan does not include this…"), site_locked, organization_locked, site_moved; "Statute Cloud unreachable — retry in 5 min. Check status at status.statuteseo.com."; "Please update Statute SEO…".
**F-8.9 Hub sync / heartbeat** (`src/PHP/Cloud/Hub/HubClient.php`): daily signed heartbeat with seo_score, missing_meta_count, low_score_count, posts_with_audits, broken_links_count; top-bar Sync sends it now.
**F-8.10 Social image defaults** (AI page Social image tool: template, colours, logo used by the editor generator; `src/PHP/Cloud/OgImage/*`).
**F-8.11 Optimize posts (bulk)** from AI page / Dashboard "Optimize low-score posts" / posts list (F-4.10).

---

## 9. Services

**F-9.1 Rank tracking** (`src/PHP/Services/RankTracking/*`, AI page panel + drawer): Country and Language ("Google results in"), history 30/90 days, "Keywords to track", "Add from focus keywords", table Keyword / Position / Change / Stop tracking. Daily check on Cloud, 1 credit per 10 keywords a day; plan keyword limits (Solo 50…); paused / limited states when credits run low; keyword list synced from Statute Cloud.
**F-9.2 Google Search Console** (`src/PHP/Services/GscService.php`, page F-1.5): needs Statute Cloud connected first (data goes through Statute Cloud; never call it "Connect"). Connect Google → pick property ("does not cover this site" warning) → Confirm. Ranges 7 / 28 days, 3 / 6 months; KPIs Clicks, Impressions, Avg CTR, Avg position; Top queries, Top pages; Index coverage (sample, daily). Refresh data, Disconnect. Cache 12 h; daily sync job. Feeds the Dashboard traffic chart.
**F-9.3 Keyword research** (`src/PHP/Services/KeywordResearch/*`): AI page panel and drawer. Seed keyword; source "AI estimates" or "Live search data" (Solo); Volume, Difficulty, Intent; Add to focus keywords, Copy.
**F-9.4 Content brief** (`src/PHP/Services/ContentBrief/*`): AI page panel and drawer. Target keyword, country; Target length, Outline, Questions to answer, Related terms, Competing pages; "Create draft post from brief".
**F-9.5 Broken link detection** (`src/PHP/Services/BrokenLinkService.php`): checks on save + daily batch; results in drawer Links tab and Site Auditor; on by default.
**F-9.6 Email summary reports** (`src/PHP/Jobs/EmailReportJob.php`, `src/PHP/Email/*`): weekly/monthly; audit score + change, 404 count, top pages, top issues; test email; unsubscribe link; retry once after 1 h.
**F-9.7 Instant indexing service**: see F-6.4.
**F-9.8 Score history**: one snapshot a day, 90 days (`src/PHP/Services/ScoreHistoryService.php`), feeds Dashboard Trends.

---

## 10. Importers (Status & Tools > Migrations, onboarding step, Modules page)

Detection (`src/PHP/Services/MigrationService.php`): Yoast SEO, Rank Math, All in One SEO, SureRank, SEOPress (active or just installed). Options: "Migrate post and term data", "Migrate plugin settings". Runs as a background job with progress and "Migration History" (`src/PHP/Jobs/MigratePluginDataJob.php`).

| ID | Source | Post/term data | Settings | Redirects |
|---|---|---|---|---|
| F-10.1 | Yoast SEO | title, description, focus keyword, canonical, OG/Twitter, breadcrumb title, noindex/nofollow, advanced robots, primary category, cornerstone → pillar; term meta | separator, home title/desc, post/page templates, author archive, archive toggles, Twitter card, social defaults, verification codes; keeps existing values | none |
| F-10.2 | All in One SEO | title, description, keywords, canonical, OG/Twitter (postmeta + `aioseo_posts` table); term meta | as Yoast + sitemap items per page; keeps existing | none |
| F-10.3 | SEOPress | title, description, canonical, social, target keywords, robots, primary category; term meta | separator, home, templates, Twitter card, social, verification; keeps existing | none |
| F-10.4 | Rank Math | 19 post meta keys incl. schema, primary terms, pillar, lock modified date; term and user meta | **overwrites** titles, general, sitemap, instant indexing **and the module list**; backs up Rank Math options; maps role capabilities | into the **404 Monitor table** as "redirected" |
| F-10.5 | SureRank | title, description, canonical, focus keywords (≤5), social, schema, robots; user schema | **overwrites** titles, general, sitemap, image SEO, rich snippet, robots; robots.txt only if empty | into the 404 Monitor table |

Template variables converted by `src/PHP/Services/TemplateVariableConverter.php`. **F-10.6 Settings export/import** see F-1.7g.

---

## 11. Background jobs (Status & Tools > Scheduled Actions, `src/PHP/Jobs`)

Hourly maintenance (log trim); daily score snapshot; daily broken-link scan + per-post check on save; daily redirect hit prune; daily Search Console sync; daily Hub heartbeat; email report (weekly/monthly + 1 retry); per-post audit; site audit batches; plugin migration; IndexNow batch; generate meta on publish; image alt content fill; optimize refund. Retries after 60 s / 300 s / 900 s, except jobs that pay for a Cloud run (`RetryHandler.php`). F-11.

---

## 12. Developer reference (F-12)

- **F-12.1 Template functions/shortcodes**: `statute_seo_breadcrumbs( $echo_output = true )`, `[statute_seo_breadcrumbs]`.
- **F-12.2 Front-end filters/actions**: `statute_seo_head` (action), `statute_seo_title_parts`, `statute_seo_robots_directives`, `statute_seo_schema_graph`, `statute_seo_breadcrumbs_items`.
- **F-12.3 Sitemap**: `statute_seo_sitemap_providers` (add-on sitemaps: `[slug => ['generate'=>callable, 'is_enabled'=>callable, 'lastmod'=>callable]]`), `statute_seo_sitemap_namespaces`, `statute_seo_sitemap_url_entry`.
- **F-12.4 Multilingual**: `statute_seo_multilingual_active_provider`, `statute_seo_multilingual_provider_priority`, `statute_seo_hreflang_links`.
- **F-12.5 Audit**: `statute_seo_audit_criteria`, `statute_seo_audit_criterion_weights`, `statute_seo_site_audit_post_types`, `statute_seo_audit_image_weight_threshold`, word lists `statute_seo_audit_{toc_phrases|passive_voice_patterns|transition_words|sentiment_words|power_words}_{lang}`.
- **F-12.6 Cloud**: `statute_seo_ai_tools`, `statute_seo_sslverify`, `statute_seo_api_base_url` (also constant `STATUTE_SEO_API_BASE_URL`), `statute_seo_oauth_base_url`, `statute_seo_hub_base_url`, `statute_seo_hub_web_url`, `statute_seo_hub_telemetry`, `statute_seo_plugin_edition`, `statute_seo_pending_job_ttl`; actions `statute_seo_cloud_job_received`, `statute_seo_cloud_job_failed`, `statute_seo_cloud_audit_received`.
- **F-12.7 Jobs**: action `statute_seo_job_failed`.
- **F-12.8 Email**: `statute_seo_email_report_subject`, `statute_seo_email_footer_text`, actions `statute_seo_email_styles`, `statute_seo_email_header`, `statute_seo_email_footer`, `statute_seo_email_report_before_body`, `statute_seo_email_report_after_body`.
- **F-12.9 Admin**: `statute_seo_settings_nav_groups`, `statute_seo_settings_nav_metadata`, action `statute_seo_admin_app_enqueued`.
- **F-12.10 REST API**: namespace `statute-seo/v1` (`Plugin::register_rest_routes`, `src/PHP/Plugin.php:535`); public signed endpoint `cloud-callback`.
- **F-12.11 Meta keys** (F-4.13) and option names (`statute_seo_settings`, `statute_seo_robots_txt_content`, `statute_seo_cloud_account`, `statute_seo_gsc_connection`).
- **F-12.12 WP-CLI**: none.

## 13. Roles and capabilities (F-13, `src/PHP/RoleManager/*`, module `role-manager`)

Capabilities: `statute_seo_dashboard`, `statute_seo_optimizer` (Content Optimizer: drawer AI, optimize, bulk meta, keyword research, briefs, rank tracking), `statute_seo_site_auditor`, `statute_seo_status_tools` (logs, scheduled actions, robots.txt, 404), `statute_seo_role_manager`, `statute_seo_settings` (settings, modules, migrations, broken links, instant indexing, GSC, import/export, AI page). Defaults: administrator all; editor dashboard, optimizer, site auditor, status tools; author dashboard, optimizer; others none. `manage_options` always passes. UI: Settings > Permissions (with Role Manager module), reset to defaults. Note several menu pages still require `manage_options` (F-1).

---

## 14. Do not document as working (known gaps, raise as issues)

| # | Gap | Source |
|---|---|---|
| 1 | Per-post schema type "LocalBusiness" outputs nothing (method name mismatch). Site-wide Local SEO is fine. | `src/PHP/Frontend/RichSnippet.php:418` |
| 2 | ACF integration never runs: filter `statute_seo_post_content` is never fired. | `src/PHP/Frontend/AcfIntegration.php` |
| 3 | Strip category base: links keep `/category/`; redirect only on 404. | `src/PHP/Frontend/CategoryBase.php` |
| 4 | Settings no code reads: frontend_seo_score, homepage_custom_robots, url_author_base, disable_date_archives, html_sitemap, html_sitemap_display, rich_snippet.enable_product_schema, bbpress forum_title/topic_title. disable_author_archives only affects the sitemap. Yandex/Baidu/Pinterest verification not output. | `src/PHP/Settings.php`, `MetaOutput.php` |
| 5 | Post/page title templates do not change the front-end `<title>` when no custom title is set (WordPress default is used); they drive the drawer preview, list columns, audit, OG/Twitter. | `src/PHP/Frontend/MetaOutput.php:146-170` |
| 6 | Chips `%search_query%` and `%date%` are not replaced on the front end (resolver knows `%searchquery%`). | `MetaOutput.php:258-338` |
| 7 | Email Reports frequency/send day selects likely save labels, not keys (monthly may not apply). | `Settings.php:1960-1985`, `Settings.vue:1113-1122` |
| 8 | Text settings go through `sanitize_text_field`: RSS HTML stripped, 404 exclude patterns lose newlines. | `Settings.php:2341-2344` |
| 9 | Drawer placeholders: Advanced tab Redirects block, Schema tab Article section/date/author; Twitter card type not saved; JSON-LD "Valid" pill always shown; focus keyword "Body" flag always on; list column "Schema: Article" hard-coded. | `assets/js/seo-drawer/tabs/*`, `PostListTableColumns.php` |
| 10 | Title hint says 40–60 chars, audit passes only 50–60. | `GeneralTab.vue`, `Criteria` |
| 11 | Rank Math and SureRank imports overwrite settings (UI says existing values are kept) and write redirects into the 404 Monitor table, not Redirections. | `RankMathMigrationService.php`, `SureRankMigrationService.php` |
| 12 | Turning off Rich Snippet also removes Article schema. IndexNow auto-submit ignores the module toggle (checks only the setting). | `SchemaOutput.php`, `Plugin.php:822` |
| 13 | Local SEO: "Accounting Firm" is not a valid schema type; price range options broken (`$$$` missing); Logo ID not settable in UI. | `Settings.php:1150-1167` |
| 14 | ACF "Fields to analyze" shows post types as options. | `Settings.vue:591-594` |
| 15 | Top bar global search is a "coming soon" placeholder. | `AppTopbar.vue` |

---

## 3.A Full settings label table (key → exact UI label → default)

Source: `src/PHP/Settings.php` schema (line ranges in §3). Labels are the English UI strings; quote them verbatim.

| Section (sidebar) | key | UI label | Default |
|---|---|---|---|
| General | strip_category_base | Strip category base | off |
| General | nofollow_external_links | Nofollow external links | off |
| General | nofollow_image_links | Nofollow image links | off |
| General | new_window_external_links | Open external links in new window | off |
| General | breadcrumbs | Breadcrumbs | on |
| General | breadcrumbs_separator | Breadcrumbs separator | `-` |
| General | breadcrumbs_home | Breadcrumbs home | '' |
| General | breadcrumbs_home_label | Breadcrumbs home label | '' (Home) |
| General | google_verify / bing_verify / yandex_verify / baidu_verify / pinterest_verify | Google / Bing / Yandex / Baidu / Pinterest verification | '' |
| General | frontend_seo_score | Frontend SEO score | off (unused) |
| General | rss_before_content / rss_after_content | RSS before content / RSS after content | '' |
| General (Danger zone) | delete_data_on_uninstall | Delete all data on uninstall | off |
| Titles & Meta | post_title_template / post_description_template | Post title template / Post description template | `%title% %sep% %sitename%` / `%excerpt%` |
| Titles & Meta | page_title_template / page_description_template | Page title template / Page description template | same |
| Titles & Meta | homepage_title / homepage_description | Homepage title / Homepage description | '' |
| Titles & Meta | homepage_custom_robots / homepage_robots / homepage_advanced_robots | Homepage custom robots / Homepage robots / Homepage advanced robots | '' / [] / [] |
| Titles & Meta | website_name | Website name | '' |
| Titles & Meta | title_separator | Title separator | `-` |
| Titles & Meta | rewrite_title | Rewrite title | on |
| Titles & Meta | capitalize_titles | Capitalize titles | off |
| Titles & Meta | knowledgegraph_type | Knowledge graph type | Organization |
| Titles & Meta | twitter_card_type | Twitter card type | summary_large_image |
| Titles & Meta | robots_global | Default robots meta | '' |
| Titles & Meta | advanced_robots_global | Advanced robots meta | [] |
| Titles & Meta | noindex_empty_taxonomies | Noindex empty taxonomies | off |
| Titles & Meta | noindex_search | Noindex search | on |
| Titles & Meta | noindex_paginated_pages | Noindex paginated pages | off |
| Titles & Meta | disable_author_archives | Disable author archives | off |
| Titles & Meta | url_author_base | Author base | author (unused) |
| Titles & Meta | author_archive_title / author_archive_description | Author archive title / Author archive description | '' |
| Titles & Meta | disable_date_archives | Disable date archives | off (unused) |
| Titles & Meta | date_archive_title | Date archive title | '' |
| Titles & Meta | 404_title / search_title | 404 title / Search title | '' |
| Optimization | post_types | Post types | post, page |
| Social | default_og_image | Default OG image | '' |
| Social | homepage_og_title / homepage_og_description | Homepage OG title / Homepage OG description | '' |
| Social | facebook_url | Facebook page URL | '' |
| Social | twitter_username | Twitter (X) username | '' |
| Sitemap | items_per_page | Items per page | 200 |
| Sitemap | include_images | Include images | off |
| Sitemap | include_featured_image | Include featured image | on |
| Sitemap | exclude_posts / exclude_terms | Exclude posts / Exclude terms | '' |
| Sitemap | html_sitemap / html_sitemap_display | HTML sitemap / HTML sitemap display | off / '' (unused) |
| Sitemap | authors_sitemap | Authors sitemap | off |
| LLM txt | enabled | Enable llms.txt | on |
| LLM txt | post_types | Post types | post, page |
| LLM txt | max_posts_per_type | Max posts per type | 100 |
| LLM txt | include_full_txt | Enable llms-full.txt | on |
| LLM txt | max_words_per_entry | Max words per entry (full) | 2000 |
| LLM txt | custom_about | Custom about text | '' |
| LLM txt | excluded_posts | Excluded post IDs | '' |
| Image SEO | add_alt / alt_format | Add missing alt text / Alt text format | on / `%title%` |
| Image SEO | add_title / title_format | Add missing title attributes / Title format | off / `%title%` |
| Rich Snippet | default_article_type | Default article type | Article |
| Rich Snippet | enable_product_schema | Enable Product schema for WooCommerce | on (unused) |
| 404 Monitor | mode | Log mode (Simple (URI only) / Advanced (full details)) | simple |
| 404 Monitor | ignore_query_params | Ignore query parameters | on |
| 404 Monitor | exclude_patterns | Exclude patterns | `/wp-admin/`, `/wp-includes/`, `/favicon.ico` |
| 404 Monitor | log_limit | Maximum log entries | 1000 |
| Broken Link Detection | enabled | Enable broken link detection | on |
| Broken Link Detection | check_external | Check external links | on |
| Broken Link Detection | posts_per_batch | Posts scanned per daily batch | 50 |
| Broken Link Detection | cache_days | URL result cache (days) | 7 |
| Search Console | cache_duration_hours | Cache duration (hours) | 12 |
| Instant Indexing | enabled | Enable Instant Indexing | on |
| Instant Indexing | api_key | IndexNow API key | generated, masked |
| Instant Indexing | auto_submit_post_types | Auto-submit post types | post, page |
| Crawl Optimization | remove_shortlinks / remove_rsd / remove_wlw / remove_generator | Remove shortlinks / Remove RSD link / Remove WLW manifest / Remove WordPress generator | off (recommended) |
| Crawl Optimization | remove_emoji / remove_rest_api_link / remove_oembed / remove_adjacent | Remove emoji scripts / Remove REST API link / Remove oEmbed discovery links / Remove adjacent post links | off (recommended) |
| Crawl Optimization | remove_feed_links / remove_dns_prefetch / remove_global_styles | Remove feed links / Remove DNS prefetch for s.w.org / Remove global styles inline CSS | off |
| Email Reports | enabled | Enable email reports | off |
| Email Reports | frequency | Frequency (Weekly / Monthly) | weekly |
| Email Reports | recipients | Recipients | [] |
| Email Reports | send_day_of_week | Send day | Monday |
| Email Reports | send_hour | Send hour (24h, site timezone) | 9 |
| Email Reports | include_audit_score / include_404_count / include_top_pages | Include audit score / Include 404 count / Include top pages | on |
| Redirections | enabled | Enable redirections | on |
| Redirections | auto_redirect_slug_changes | Auto-redirect slug changes | on |
| Redirections | auto_redirect_deleted | Auto-redirect deleted posts | off |
| Redirections | log_hits | Log redirect hits | on |
| Redirections | log_retention_days | Hit-log retention (days) | 30 |
| Redirections | cache_redirects | Cache active redirect list | on |
| WooCommerce SEO | product_title_format | Product title format | `%product_name% - %sitename%` |
| WooCommerce SEO | product_desc_format | Product description format | `%product_shortdesc%` |
| WooCommerce SEO | category_title_format | Category title format | `%term_title% Products - %sitename%` |
| WooCommerce SEO | shop_title_format | Shop page title | `Shop - %sitename%` |
| WooCommerce SEO | enable_product_schema / enable_og_product | Enable Product schema / Enable Product OG tags | on |
| Local SEO | business_type | Business type | LocalBusiness |
| Local SEO | business_name / street_address | Business name / Street address | '' |
| Local SEO | address_locality / address_region / postal_code | City / State/Province / Postal code | '' |
| Local SEO | address_country | Country code | US |
| Local SEO | telephone / email | Phone number / Email | '' |
| Local SEO | price_range | Price range | — Not set — |
| Local SEO (Additional details) | legal_name / description / website | Legal name / Business description / Website URL | '' |
| Local SEO (Additional details) | geo_latitude / geo_longitude | Latitude / Longitude | '' |
| Local SEO (Additional details) | opening_hours / same_as | Opening hours / Social profile URLs | [] |
| Web Stories SEO | title_format / description_format | Story title format / Story description format | `%title% - %sitename%` / `%excerpt%` |
| Web Stories SEO | enable_schema | Enable WebStory schema | on |
| ACF Integration | analyze_fields | Fields to analyze | all |
| bbPress SEO | forum_title / topic_title | Forum title format / Topic title format | (unused) |
| bbPress SEO | noindex_forums | Noindex forums | [] |
| bbPress SEO | enable_schema | Enable QAPage schema | on |
| BuddyPress SEO | member_title / member_description | Member profile title / Member profile description | `%user_name% - %sitename%` / `View %user_name% profile on %sitename%.` |
| BuddyPress SEO | group_title / group_description | Group title / Group description | `%group_name% - %sitename%` / `%group_description%` |
| BuddyPress SEO | noindex_members / noindex_groups / noindex_activity | Noindex member profiles / Noindex groups / Noindex activity streams | off / off / on |
| AI page > AI settings (`content_ai`) | creativity | Creativity | balanced |
| AI page > AI settings | suggestion_count / length_preference / include_emoji | Suggestions per request / Output length / Allow emoji | 3 / balanced / off |
| AI page > AI settings | bulk_meta_auto_apply | Apply bulk titles and descriptions without review | off |
| AI page > AI settings | generate_meta_on_publish | Generate a missing title and description on publish | off |
| AI page > AI settings | history_retention | Keep Content AI history | 90 |
| Modules page | modules.enabled | Enabled modules | [] |
