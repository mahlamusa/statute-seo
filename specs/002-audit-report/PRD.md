# SEO Maestro -- Audit Report & Product Requirements Document

**Version:** 1.0
**Date:** 2026-03-23
**Status:** Draft

---

## Executive Summary

SEO Maestro is an AI-powered WordPress SEO plugin that migrates data from Rank Math/Yoast/AIO SEO, runs content audits, and uses OpenAI to optimize SEO metadata. The plugin has a substantial foundation with 15 implemented features, but a comprehensive audit has revealed **30 gaps** across critical, feature, security, and UX categories.

The most critical finding is that **the plugin collects SEO data but never renders it on the frontend**. There are no `wp_head` hooks to output SEO titles, meta descriptions, Open Graph tags, robots directives, canonical URLs, or structured data. Without frontend output, the plugin provides no actual SEO benefit to the site despite having a full data collection and optimization pipeline.

This PRD catalogs all findings, establishes a dependency graph for remediation, and links to 12 individual feature specs (003--014) that address every identified gap.

---

## Audit Findings

### IMPLEMENTED (15 Features -- Working)

| # | Feature | Key Files |
|---|---------|-----------|
| 1 | Plugin bootstrap | `seo-maestro.php`, `Plugin.php`, activation/deactivation hooks |
| 2 | Settings system | Nested schema with groups: api, audit, optimization, titles, general, sitemap, instant_indexing, modules |
| 3 | REST API controllers | SettingsController, ContentController, MigrationController, DashboardController, LogsController, RoleManagerController |
| 4 | AuditService | Full built-in SEO audit with 20 criteria across 4 sections (basic_seo, additional, title_readability, content_readability) |
| 5 | OpenAI integration | `OpenAIService` with prompt building, API calls, response parsing |
| 6 | Migration | Yoast/AIO basic migration + comprehensive RankMath 2-phase migration (settings + content meta + terms + users) |
| 7 | Vue 3 frontend | Dashboard, ContentOptimizer, Settings, Migrations, Logs, SiteAuditor (stub), RoleManager, StatusTools, ScheduledActions |
| 8 | Block Editor panel | Full Rank Math-style sidebar with SEO score, snippet preview/edit, focus keywords, audit criteria display, pillar content, H1/geo fields |
| 9 | Admin post list columns | `PostListTableColumns.php` |
| 10 | Post meta box | `PostMetaBox.php` |
| 11 | Role Manager | `CapabilityManager`, `RoleManagerHelper`, REST controller, Vue UI |
| 12 | Logger | Options-based logging with maintenance trimming |
| 13 | Jobs | `RunAuditJob`, `OptimizeContentJob`, `MigratePluginDataJob` with Action Scheduler support |
| 14 | Vite build | Multi-entry build producing per-page bundles |
| 15 | AI audit webhook | `/posts/{id}/ai-audit` endpoint with `AiAuditMapper` |

### NOT IMPLEMENTED -- GAPS (30 Items)

#### Critical Gaps (8)

| # | Gap | Severity | Spec |
|---|-----|----------|------|
| 1 | **Frontend meta output** -- No `wp_head` hooks to output SEO title, meta description, robots, canonical on the frontend. The plugin collects SEO data but never renders it. | P0 | [003](../003-frontend-meta-output/) |
| 2 | **XML Sitemap** -- Settings schema exists but no sitemap generation code | P1 | [004](../004-xml-sitemap/) |
| 3 | **External audit services** -- Ahrefs/SEMrush/Moz integration stubbed in settings but no actual API clients | P3 | [014](../014-external-audit-services/) |
| 4 | **Rate limiting** -- No transient-based throttling for OpenAI API calls | P0 | [010](../010-security-hardening/) |
| 5 | **Uninstall cleanup** -- Only removes capabilities; doesn't clean up options, post meta, logs, scheduled hooks | P0 | [010](../010-security-hardening/) |
| 6 | **Site Auditor page** -- Just a placeholder stub ("will appear here") | P1 | [005](../005-site-auditor/) |
| 7 | **ScheduledActions page** -- References exist in StatusTools but need to verify implementation | P1 | [005](../005-site-auditor/) |
| 8 | **Tests** -- Only 1 test file (`AuditServiceTest.php`) out of 25 PHP classes | P1 | [011](../011-test-coverage/) |

#### Feature Gaps (14)

| # | Gap | Severity | Spec |
|---|-----|----------|------|
| 9 | **Breadcrumbs** -- Settings exist but no breadcrumb output/shortcode | P2 | [012](../012-breadcrumbs-webmaster/) |
| 10 | **Robots meta output** -- Settings for robots/noindex but no `wp_head` output | P0 | [003](../003-frontend-meta-output/) |
| 11 | **Social/OG meta** -- Post meta keys for Facebook/Twitter from RankMath migration but no frontend OG output | P1 | [006](../006-social-og-schema/) |
| 12 | **Canonical URL** -- Migrated from RankMath but never output | P0 | [003](../003-frontend-meta-output/) |
| 13 | **Schema/structured data** -- Not migrated, not output (noted in migration reference as "later phase") | P1 | [006](../006-social-og-schema/) |
| 14 | **Webmaster verification tags** -- Settings exist (google_verify, bing_verify) but no output | P0 | [003](../003-frontend-meta-output/) |
| 15 | **RSS modifications** -- Settings for rss_before/after_content but no implementation | P0 | [003](../003-frontend-meta-output/) |
| 16 | **Content AI** -- Listed as info criterion but no actual AI-powered content suggestions beyond OpenAI optimize | P2 | [009](../009-content-optimizer-ux/) |
| 17 | **A/B Testing** -- Listed in future roadmap, not started | P3 | Future |
| 18 | **WP-CLI commands** -- Listed in future roadmap, not started | P3 | Future |
| 19 | **i18n/translations** -- Text domain registered but no .pot file generated | P2 | [010](../010-security-hardening/) |
| 20 | **SEOPress migration** -- Listed in targets but no mapping implemented | P3 | Future |
| 21 | **ApplyOptimizationsJob** -- Listed in arch-doc but not implemented | P2 | [009](../009-content-optimizer-ux/) |
| 22 | **AuditContentJob** -- Listed in arch-doc, replaced by RunAuditJob | N/A | Resolved |

#### Security Issues (2)

| # | Gap | Severity | Spec |
|---|-----|----------|------|
| 23 | **API key "encryption"** -- Uses base64 encode/decode, which is not encryption | P0 | [010](../010-security-hardening/) |
| 24 | **OpenAI model hardcoded** -- `gpt-4-turbo-preview` is deprecated; should use current model or make configurable | P0 | [010](../010-security-hardening/) |

#### UX Issues (6)

| # | Gap | Severity | Spec |
|---|-----|----------|------|
| 25 | **Dashboard** -- Minimal; no SEO score distribution chart, no content health overview | P2 | [008](../008-dashboard-redesign/) |
| 26 | **ContentOptimizer** -- No before/after comparison display, no filtering, no search | P2 | [009](../009-content-optimizer-ux/) |
| 27 | **Settings** -- Many schema groups (titles, general, sitemap) have fields with no backend effect | P1 | [003](../003-frontend-meta-output/) + others |
| 28 | **No onboarding flow** -- No setup wizard for first-time users | P3 | [013](../013-onboarding-wizard/) |
| 29 | **No progress tracking** -- Bulk optimize has no progress feedback | P2 | [009](../009-content-optimizer-ux/) |
| 30 | **Editor panel** -- No character count for title/description fields | P2 | [007](../007-editor-panel-enhancements/) |
| 31 | **No llms.txt** -- No LLM-readable site summary for AI discoverability (llms.txt spec) | P1 | [015](../015-llm-txt-output/) |

---

## Dependency Graph

```
Legend: A --> B means "A must be done before B"

Phase 0 (P0 - Critical, no dependencies):
  003-frontend-meta-output  (standalone - foundational)
  010-security-hardening    (standalone - foundational)

Phase 1 (P1 - High, depends on P0):
  003 --> 006-social-og-schema      (OG/schema output needs the wp_head framework from 003)
  003 --> 004-xml-sitemap            (sitemap reads same meta fields established in 003)
  003 --> 005-site-auditor           (site auditor checks whether meta is actually output)
  010 --> 011-test-coverage          (tests should cover the hardened code paths)
  003 --> 015-llm-txt-output         (llms.txt uses same frontend rewrite/hook system)

Phase 2 (P2 - Medium, depends on P0+P1):
  003 + 006 --> 007-editor-panel-enhancements  (panel should reflect OG/schema fields from 006)
  005 --> 008-dashboard-redesign               (dashboard shows site auditor summary data)
  003 --> 009-content-optimizer-ux             (optimizer UX shows before/after of meta output)
  003 --> 012-breadcrumbs-webmaster            (breadcrumbs use the same frontend hook system)

Phase 3 (P3 - Nice to have, depends on P0+P1+P2):
  008 + 007 --> 013-onboarding-wizard   (wizard configures settings surfaced in dashboard & editor)
  005 --> 014-external-audit-services   (external audits plug into the site auditor framework)
```

---

## Flat Dependency Table

| Spec | Depends On | Blocks | Priority |
|------|-----------|--------|----------|
| [003 - Frontend Meta Output](../003-frontend-meta-output/) | None | 004, 005, 006, 007, 009, 012, 015 | P0 |
| [010 - Security Hardening](../010-security-hardening/) | None | 011 | P0 |
| [004 - XML Sitemap](../004-xml-sitemap/) | 003 | None | P1 |
| [005 - Site Auditor](../005-site-auditor/) | 003 | 008, 014 | P1 |
| [006 - Social/OG/Schema](../006-social-og-schema/) | 003 | 007 | P1 |
| [011 - Test Coverage](../011-test-coverage/) | 010 | None | P1 |
| [007 - Editor Panel Enhancements](../007-editor-panel-enhancements/) | 003, 006 | 013 | P2 |
| [008 - Dashboard Redesign](../008-dashboard-redesign/) | 005 | 013 | P2 |
| [009 - Content Optimizer UX](../009-content-optimizer-ux/) | 003 | None | P2 |
| [012 - Breadcrumbs/Webmaster](../012-breadcrumbs-webmaster/) | 003 | None | P2 |
| [013 - Onboarding Wizard](../013-onboarding-wizard/) | 007, 008 | None | P3 |
| [014 - External Audit Services](../014-external-audit-services/) | 005 | None | P3 |
| [015 - LLM txt Output](../015-llm-txt-output/) | 003 | None | P1 |

---

## Feature Specs Index

| # | Spec | Description | Files |
|---|------|-------------|-------|
| 003 | [Frontend Meta Output](../003-frontend-meta-output/) | Output SEO title, meta description, robots, canonical, verification tags, RSS hooks in `wp_head` | [requirements](../003-frontend-meta-output/requirements.md), [plan](../003-frontend-meta-output/plan.md), [tasks](../003-frontend-meta-output/tasks.md) |
| 004 | [XML Sitemap](../004-xml-sitemap/) | Generate XML sitemap index and per-type sitemaps with image support | [requirements](../004-xml-sitemap/requirements.md), [plan](../004-xml-sitemap/plan.md), [tasks](../004-xml-sitemap/tasks.md) |
| 005 | [Site Auditor](../005-site-auditor/) | Site-wide SEO health dashboard with crawling and issue detection | [requirements](../005-site-auditor/requirements.md), [plan](../005-site-auditor/plan.md), [tasks](../005-site-auditor/tasks.md) |
| 006 | [Social/OG/Schema](../006-social-og-schema/) | Open Graph, Twitter Card, and JSON-LD structured data output | [requirements](../006-social-og-schema/requirements.md), [plan](../006-social-og-schema/plan.md), [tasks](../006-social-og-schema/tasks.md) |
| 007 | [Editor Panel Enhancements](../007-editor-panel-enhancements/) | Character counts, OG/schema fields in the block editor sidebar | [requirements](../007-editor-panel-enhancements/requirements.md), [plan](../007-editor-panel-enhancements/plan.md), [tasks](../007-editor-panel-enhancements/tasks.md) |
| 008 | [Dashboard Redesign](../008-dashboard-redesign/) | SEO score distribution, content health overview, site auditor summary | [requirements](../008-dashboard-redesign/requirements.md), [plan](../008-dashboard-redesign/plan.md), [tasks](../008-dashboard-redesign/tasks.md) |
| 009 | [Content Optimizer UX](../009-content-optimizer-ux/) | Before/after comparison, filtering, search, progress tracking | [requirements](../009-content-optimizer-ux/requirements.md), [plan](../009-content-optimizer-ux/plan.md), [tasks](../009-content-optimizer-ux/tasks.md) |
| 010 | [Security Hardening](../010-security-hardening/) | API key encryption, rate limiting, uninstall cleanup, model configuration | [requirements](../010-security-hardening/requirements.md), [plan](../010-security-hardening/plan.md), [tasks](../010-security-hardening/tasks.md) |
| 011 | [Test Coverage](../011-test-coverage/) | PHPUnit tests for all PHP classes, integration tests | [requirements](../011-test-coverage/requirements.md), [plan](../011-test-coverage/plan.md), [tasks](../011-test-coverage/tasks.md) |
| 012 | [Breadcrumbs/Webmaster](../012-breadcrumbs-webmaster/) | Breadcrumb output, shortcode, and webmaster verification tags | [requirements](../012-breadcrumbs-webmaster/requirements.md), [plan](../012-breadcrumbs-webmaster/plan.md), [tasks](../012-breadcrumbs-webmaster/tasks.md) |
| 013 | [Onboarding Wizard](../013-onboarding-wizard/) | First-time setup wizard for API keys, post types, and basic configuration | [requirements](../013-onboarding-wizard/requirements.md), [plan](../013-onboarding-wizard/plan.md), [tasks](../013-onboarding-wizard/tasks.md) |
| 014 | [External Audit Services](../014-external-audit-services/) | Ahrefs, SEMrush, Moz API clients for external audit data | [requirements](../014-external-audit-services/requirements.md), [plan](../014-external-audit-services/plan.md), [tasks](../014-external-audit-services/tasks.md) |
| 015 | [LLM txt Output](../015-llm-txt-output/) | Generate llms.txt and llms-full.txt for AI discoverability | [requirements](../015-llm-txt-output/requirements.md), [plan](../015-llm-txt-output/plan.md), [tasks](../015-llm-txt-output/tasks.md) |

---

## Skills Mapping

| Spec | Primary Skills | Secondary Skills |
|------|---------------|-----------------|
| 003 - Frontend Meta Output | `wp-plugin-development`, `wordpress-feature-builder` | `wp-performance`, `harden` |
| 004 - XML Sitemap | `wp-plugin-development`, `wordpress-feature-builder` | `wp-rest-api`, `wp-performance` |
| 005 - Site Auditor | `wp-plugin-development`, `frontend-design` | `critique`, `audit` |
| 006 - Social/OG/Schema | `wp-plugin-development` | `marketing-skills:schema-markup`, `marketing-skills:seo-audit` |
| 007 - Editor Panel | `wp-block-development`, `polish` | `adapt`, `harden` |
| 008 - Dashboard Redesign | `frontend-design`, `critique` | `colorize`, `typeset`, `arrange` |
| 009 - Content Optimizer UX | `frontend-design`, `polish` | `optimize`, `delight` |
| 010 - Security Hardening | `wp-plugin-development`, `harden` | `wp-phpstan` |
| 011 - Test Coverage | `wp-plugin-development` | `wp-phpstan`, `simplify` |
| 012 - Breadcrumbs/Webmaster | `wp-plugin-development` | `marketing-skills:schema-markup` |
| 013 - Onboarding Wizard | `frontend-design`, `onboard` | `delight`, `copywriting` |
| 014 - External Audit Services | `wp-plugin-development`, `wp-rest-api` | `harden` |
