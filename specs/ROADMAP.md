# Statute SEO — Free & Pro Tier Roadmap

> All specs include: `spec.md` (PRD), `plan.md` (architecture), `task.md` (phased tasks with acceptance checklists).

---

## Overview

| # | Spec | Tier | Difficulty | Est. | Status |
|---|------|------|------------|------|--------|
| 041 | [Import/Export Settings](./041-import-export-settings/) | Free | Easy | 2–3 days | ✅ Implemented |
| 042 | [Crawl Optimization](./042-crawl-optimization/) | Free | Easy | 1–2 days | ✅ Implemented |
| 043 | [Extended Migration](./043-migration-yoast-aioseo/) | Free | Easy–Medium | 3–4 days | ✅ Implemented |
| 044 | [Email Summary Reports](./044-email-summary-reports/) | Free | Medium | 3–4 days | ✅ Implemented |
| 045 | [Broken Link Detection](./045-broken-link-detection/) | Free | Medium | 4–5 days | ✅ Implemented |
| 046 | [Search Console Integration](./046-search-console-integration/) | Free | Hard | 7–10 days | ✅ Implemented |
| 047 | [Basic Redirections](./047-basic-redirections/) | Free | Hard | 5–7 days | ✅ Implemented |
| 048 | [Multilingual Support](./048-multilingual-support/) | Free | Medium | 2–3 days | ✅ Implemented |
| 049 | [Content AI Suggestions](./049-content-ai-suggestions/) | **Pro** | Hard | 8–12 days | ✅ Implemented |

**All specs complete.** Free tier fully closed against 5-competitor audit. Content AI (049) shipped.

---

## Phase 1 — Quick Wins ✅ DONE

| Spec | Deliverable | Status |
|------|-------------|--------|
| 042 | `CrawlOptimization` — 11 head-cleanup toggles, recommended presets | ✅ |
| 041 | `ImportExportController` — `GET /export`, `POST /import`, group filtering | ✅ |
| 043 (Phase 1–3) | Yoast/AIOSEO/SEOPress/Rank Math/SureRank post+term meta mappings | ✅ |

---

## Phase 2 — Full Migration & Reporting ✅ DONE

| Spec | Deliverable | Status |
|------|-------------|--------|
| 043 (Phase 4–6) | `SettingsMigrator` + `TemplateVariableConverter` — all 5 competitors, title templates, social defaults, webmaster codes | ✅ |
| 044 | `EmailReportJob` + `EmailRenderer` + HTML templates + `UnsubscribeHandler` | ✅ |

---

## Phase 3 — Link & Redirect Management ✅ DONE

| Spec | Deliverable | Status |
|------|-------------|--------|
| 045 | `BrokenLinkService` (747 lines) + `BrokenLinksController` + background scan jobs | ✅ |
| 047 | `RedirectionService` (892 lines) + `RedirectionsController` + hit tracking + prune job + CSV import/export | ✅ |

---

## Phase 4 — Search Console ✅ DONE

| Spec | Deliverable | Status |
|------|-------------|--------|
| 046 | `GscService` (515 lines) + `GscController` + OAuth flow + `GscSyncJob` + performance/coverage endpoints | ✅ |

---

## Phase 4.5 — Multilingual ✅ DONE

| Spec | Deliverable | Status |
|------|-------------|--------|
| 048 | `MultilingualService` + `ProviderRegistry` + 9 providers (WPML, Polylang, TranslatePress, Weglot, Bogo, GTranslate, Linguise, MultilingualPress, qTranslate-XT) | ✅ |

---

## Phase 5 — Content AI ✅ DONE

| Spec | Deliverable | Status |
|------|-------------|--------|
| 049 | `ContentAiController` + `Cloud/ApiClient` (generate_meta, suggest_keywords, analyze_readability) + `WebhookReceiver` + 3 webhook handlers (`GenerateMetaHandler`, `SuggestKeywordsHandler`, `AnalyzeReadabilityHandler`) + `AiCacheHandler` + `ContentAiServiceTest` (346 lines) + `ContentAiControllerTest` (127 lines) | ✅ |

---

## ⚠️ Known Gaps — Tests Missing

The following implemented modules lack unit tests and should be addressed before 1.0:

| Module | Spec | Priority |
|--------|------|----------|
| `BrokenLinkService` | 045 | High |
| `GscService` | 046 | High |
| `RedirectionService` | 047 | High |
| `MultilingualService` / `PolylangProvider` / `WpmlProvider` | 048 | Medium |

---

## Next: Statute Connect Backend

The **plugin is feature-complete**. All free-tier specs shipped. Content AI (049) shipped with full webhook integration.

The critical path to **statute-seo 1.0** is now the **Statute Connect** cloud backend:

| Spec | Blocks | Priority |
|------|--------|----------|
| C00 (Platform foundation) | Everything | P0 |
| C01 (Subscriptions + Polar.sh) | C03, C04, C05, C06 | P0 |
| C02 (GSC OAuth Proxy) | Spec 046 live in prod | P0 |
| C03 (Content AI Async Jobs) | Spec 049 live in prod | P0 |
| C04 (Rankings) | Pro P04 | P2 post-1.0 |
| C05 (SEO Hub) | Pro P10 | P1 post-1.0 |
| C06 (OG Image) | Pro P11 | P3 post-1.0 |

See [Statute Connect ROADMAP](../../../statute-connect/specs/ROADMAP.md) for the cloud build plan.

---

## Dependencies

```
042 (Crawl Opt)       <- none                                    ✅
041 (Import/Export)   <- none                                    ✅
043 (Migration)       <- none (extends existing service)         ✅
044 (Email Reports)   <- SiteAudit module, 404 Monitor           ✅
045 (Broken Links)    <- none                                    ✅
046 (Search Console)  <- Statute Connect C02 (OAuth proxy)       ✅ plugin-side done
047 (Redirections)    <- 404 Monitor (optional integration)      ✅
048 (Multilingual)    <- none (extends meta/sitemap output)      ✅
049 (Content AI)      <- Statute Connect C03 (AI jobs API)       ✅ plugin-side done
```
