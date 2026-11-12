# Brief compliance audit: Content AI everywhere (2026-11-12)

Source brief: "Content AI everywhere" proposal (https://claude.ai/artifact/44xQ4NYa5JyXtRf4DJFvep), with the owner decisions of 10 Nov 2026 and those taken during the run.
Epics: statute-seo #31 (free plugin) and statute-connect #43. The Pro plugin (statute-seo-pro #1, Connect #54 and #76) is out of scope per the owner.
References written "an:N" point to line N of the run notes (audit-notes.md, kept outside the repo); each such item also carries its own file:line evidence here.
Audited code: statute-seo origin/main 327afce, statute-connect origin/main after #185. Read-only audit; the plugin was browser-tested issue by issue during the run, Connect was checked by tests and reviews only (nothing after the early merges is deployed to staging).

## 1. Summary

| Repo | Requirement rows | Met | Open deviations | Critical | High | Medium | Low |
|---|---|---|---|---|---|---|---|
| statute-seo | 170 (24 acceptance criteria) | 111 (17 AC met, 6 partial, 1 differs) | 42 | 0 | 3 | 9 | 30 |
| statute-connect | 16 sections | 11 (4 partial, 1 differs) | 13 | 0 | 1 | 4 | 8 |

Connect's second high finding (optimize charging rewrites the site will not apply, #184) was fixed and merged after the audit ran (PR #185), so it is not counted above.

High deviations:
1. Plugin N1: the Dashboard has no AI entry point, although the brief says AI buttons are always visible there. No sub-issue owned it.
2. Plugin N4: in the classic editor the user is charged for an FAQ, then told it can only be inserted from the block editor.
3. Plugin an:47: bulk titles and descriptions can be charged twice on a double click (no server lock).
4. Connect: credit packs are granted on `order.created` (before payment) instead of `order.paid`, against owner decision #103.

The brief's full free-user journey on staging (connect, 100 credits, optimize, out of credits, top up) has not been run end to end: Connect is not deployed past the early merges, staging has no DataForSEO credentials, and optimize on staging fails often on Gemini timeouts with no fallback provider.

## 2. What the run delivered

- Every in-scope sub-issue of both epics is merged.
- Improvement rounds 1 to 32 (the owner stopped them after round 32 and capped the final round at 15 items): about 100 issues and PRs across both repos, listed in the run notes (`notes/merged-improvements.md`).
- Bug hunt (four blind hunters, one adversarial verifier): 7 of 8 findings confirmed and fixed (statute-seo #221, #222, #223; statute-connect #182, #184). One rejected as documented behaviour (reservations at renewal, owner question 18 below).
- Owner decisions taken during the run are recorded in `notes/audit-notes.md` and reflected in the code (plan changes #166, per-site Search Console #171, callback address #148/#175, PHP 8.1, REST lockdown exemption, and others).

## 3. Deploy prerequisites (Connect, then plugin)

Owner actions first:
- Polar sandbox: subscribe the webhook to `order.paid`; create the Business, Agency and pack 100/500/2000 products and put their IDs in `.env.staging`; give `POLAR_ACCESS_TOKEN` subscriptions:write, refunds:write and orders:read; set the organization default proration to `next_period`.
- Set `OPENAI_API_KEY` and/or `ANTHROPIC_API_KEY` (only Gemini is configured; its 90 s timeouts fail optimize with no fallback).
- Add DataForSEO credentials (keyword ideas, content brief and rank checks cannot run live without them).
- `.env`: `RANKINGS_BATCH_CHUNK_SIZE=10`; keep `STATUTE_FREE_BONUS_CREDITS=100`; delete `POLAR_FREE_BONUS_CREDITS` and `POLAR_MAX_CARRYOVER`.

Runbook:
1. Stop Horizon with systemd (`horizon:pause` does not stop pickup).
2. Push Connect; confirm all 8 new migrations ran (the batch_id index is built CONCURRENTLY; if it fails, `DROP INDEX jobs_log_batch_id_index` and rerun).
3. `php artisan billing:sync-customer-emails` until it reports no failures (until then no billing owner can open the Polar portal for existing orgs).
4. Start Horizon.
5. Deploy the plugin at the same time or right after: plugins older than statute-seo #226 get 422 on optimize. Drain sites first: pending jobs, batches and queued statuses written before the deploy have no connection stamp and read as disconnected.
6. Reconnect echowp so it registers its callback address.
7. Run the 8-step Polar sandbox script from statute-connect PR #169 (downgrade keeps the old product on subscription.updated; forced renewal applies the smaller allowance; single upgrade grant; superseded checkout revoked and refunded; race refused; cancelled-subscription message; non-owners see no Upgrade/Downgrade). Also confirm `order.paid` carries `subscription.current_period_end` and the checkout-session schema.
8. Search Console: sites whose address the old organization-wide property does not cover start with no property and pick again.

Known residuals: grants made before the deploy have no `polar_order_id` (refunds of them take nothing back); staging pack credits bought before the deploy count as allowance and expire at the next renewal.

## 4. Open owner questions

Plugin and Connect combined, deduplicated. Each needs a yes/no or a choice before the QA remediation work starts.

1. Credit farming: any signed-in user can create unlimited orgs, each with 100 free credits. Limit orgs per user or require email verification? Should webhook- or console-created orgs get the bonus?
2. Refund unusable results for every AI tool (connect #80): confirm.
3. Unused trial credits expire at the first paid renewal: confirm.
4. An upgrade during a trial grants no credit difference until the trial converts (granting it would give e.g. ~9,500 free credits): confirm.
5. A cancelled-but-not-revoked subscription shows no renewal date: show "Ends <date>"? (also the "Pay as you go Hub" switcher label)
6. Non-owner admins cannot change plan in-app (billing owner only): accept?
7. past_due orgs on a paid plan still get daily rank checks: intended?
8. Rank check price vs DataForSEO cost: depth 100 is billed per SERP of 10 results (~10x per keyword). Is 1 credit per 10 keywords per day right? Worker timeout (300 s) and chunk size (10) right?
9. Cloud audit provider 402 quota errors are refunded but do not trip the circuit breaker: change?
10. Webhook ports: enrolment accepts any port but delivery allows only 443 (a site on :8443 never receives results). Tighten enrolment or relax delivery?
11. A Hub site_url that redirects (www, http to https) fails pushes with `http_301`: follow, or ask users to fix the address?
12. Removing a site in the Hub does not release it; another org then gets 409 when connecting it: intended?
13. Site ownership at connect (#155/#160): a subsite on a subdirectory multisite or shared-path host can still enrol the main site's address. Recommended: an ownership challenge at approve (Connect sends a signed nonce to the callback; the plugin confirms only for its own pending connect), which would also let sibling-core installs (home /blog/, core /wp/) connect again. Approve the cross-repo work?
14. Per-IP token endpoint limit of 300/min (`RATE_LIMIT_OAUTH_TOKEN_PER_IP_PER_MINUTE`): right for the largest shared-host fleet?
15. There is no Hub action to disconnect Search Console; the org connection is removed only when no site still has a property: intended?
16. Webhook secrets page: keep customer Rotate/Revoke (made honest in #180) or remove them, since reconnect already rotates the secret?
17. Credits held by open reservations at renewal come back on top of the new allowance (documented in OrderPaidHandler; abuse needs a large queued backlog at renewal): close it?
18. A revoked subscription keeps its unspent monthly allowance (audit finding): expire it on revoke?
19. Retention: jobs_log growth and the 40k-character context per job, purging soft-deleted Hub sites, keyword_positions retention.
20. Brief "still to decide": rank tracking and OG image are in the free plugin, gated by Statute Cloud (starter plan): confirm placement.
21. `POST /v1/account/billing-portal` always returns 403 for site tokens: keep the route or remove it?
22. Who owns the missing Dashboard AI entry point (N1) and the optional "Optimize with AI" on Site Auditor rows (N2)?
23. wp.org language packs will not contain the JS bundle JSON or the .vue strings: ship translations with the plugin instead?
24. Uninstall on a multisite network activation has no per-site loop: add one?
25. Optimize keeps charging when the plugin drops its content edits because the post changed: add a plugin-to-Connect refund or report endpoint?
26. Out-of-credits answer is 429 `credits_exhausted`, the brief says 402: keep 429 (the plugin handles both) and update the brief, or switch?

## 5. Out of epic scope (recorded, not fixed)

Found during rounds and the bug hunt, outside the epics' work (owner rule): post and page title/description templates never applied on the frontend; paginated archive canonicals point to page 1; JSON-LD outputs raw `%title% %sep%` and HTML entities; WPML sites still get two hreflang sets; Hub API tokens Revoke leaves the refresh token valid; `OrganizationMembersController` returns member names and emails to any site token; the attachment sitemap is always empty; the plugin test suite runs every test three times (overlapping suites in phpunit.xml.dist). Details in `notes/audit-notes.md`.


# Part A: statute-seo vs the brief


Baseline: `origin/main` 327afce (read-only). Scope: epic #31 work only (sub-issues #32-#46; Pro excluded per owner). Sources: the brief (10 Nov 2026, owner decisions), epic #31 and its sub-issue acceptance criteria, `notes/audit-notes.md` ("an:N" = line N) and `notes/merged-improvements.md`.

Severity scale:
- **Critical:** a deterministic wrong charge, data loss or dead end.
- **High:** a brief rule broken for users. Plugin-fixable charge races, and "charged but result unusable" cases, are rated high.
- **Medium:** partial or inconsistent.
- **Low:** copy or cosmetic.

Charge issues that only Connect can fix keep their plugin-side rating.

## Summary

The three audit partitions checked 170 requirement rows: 63 for the scaffold, AI page and billing; 55 for the drawer and bulk tools; 52 for the tools. Of those, 111 are met. After removing duplicates there are **42 open deviations**, none critical:

- **19 new:** 2 high, 1 medium, 16 low.
- **23 known (audit-notes) and still open:** 1 high, 8 medium, 14 low.
- **4 more differ by owner decision.**

Acceptance criteria: of 24 checkboxes across #32-#46, **17 are met, 6 partial and 1 differs** (#39 stored post meta).

The three high findings:
- **N1:** the brief's "Always visible" rule for the Dashboard has no AI entry point. No sub-issue owned it.
- **N4:** a FAQ is charged but cannot be inserted in the classic editor.
- **an:47:** bulk titles and descriptions can be charged twice on a double click.

Other open themes: costs are not shown before connecting (needs a Connect public pricing endpoint), AI preferences reach only some jobs, Revert is overwritten after an internal-link insert, and the rank-tracking keyword limit only shows after a 429. The brief's full free-user journey on staging (connect → 100 credits → optimize → out of credits → top up) has not been verified end to end.

## Brief "What's broken today": before / after

| Finding in brief | Now | Evidence |
|---|---|---|
| Content AI is a module, off by default; connecting enables nothing | met | `content-ai` 0 hits; AI page always listed `src/PHP/Admin.php:127-136` |
| "Pro" pill is the is_featured flag | met | `is_featured` 0 hits; `assets/js/pages/Modules.vue:242-324` |
| Free accounts get 0 credits | met (Connect #45); plugin copy `AiConnectView.vue:3-6`, `DoneStep.vue:71` | |
| Drawer gets no connection, plan or balance | met | `src/PHP/Admin/CloudScriptData.php:38`, `src/PHP/Admin.php:320,530` |
| Bulk optimize requires Solo | met | no plugin gate `src/PHP/Services/BulkOptimizeService.php:106-169`; Connect #47 |
| Pro plugin broken | out of scope (owner) | |
| AI results need a second click | met (polling, not useRealtime: N18) | `assets/js/composables/useJobResult.js:68` |
| Built but no UI: keyword research, cloud audit, single optimize, revert | met | #37, #39 panels; `AiTab.vue:16-37` |
| Three names for one service | met | no "SEO Hub" / bare "Connect" UI strings |
| Dead settings and gates | met | `auto_apply`/`geo_targeting`/`openai` 0 hits; `Settings.php:151-171` |

## Status per brief section

| Brief section / sub-issue | Status | Main deviations |
|---|---|---|
| Scaffold #32 | met | N6, an:101 |
| AI page #33 (Connect view, connected view, preferences, tool grid) | partial | an:14, an:13/15, N5, N7, N8, an:72, an:77 |
| Module retirement / naming #34 | met | – |
| Rules for every AI button | partial | N1, N2, N9, N16, an:14, an:18 |
| Drawer AI tab #35 | partial | N9, N10, N11, an:101, an:94 |
| Posts list bulk actions #36, bulk optimize credits-only | met | an:94 |
| Optimize single + bulk with scope picker (Phase A) | met | an:118, an:128 |
| Keyword research #37 | met | an:81 |
| Internal links #38 | partial | N3 |
| Cloud audit #39 | met; acceptance criterion differs | N14, N15, an:25 |
| OG image #40 | met (in free: owner decision) | – |
| Bulk titles & descriptions #41 | partial | an:47, an:194, an:28, N12 |
| Bulk alt text #42 | partial | N13, an:19 |
| FAQ + schema #43 | partial | N4, an:27 |
| Content brief #44 | met | an:24, an:81 |
| Hub extension points #45 | met | – |
| Rank tracking #46 | partial | an:20, an:21, N16 |
| Credits and plan UI (100 free, allowance/top-up split, plan names) | met | an:77 |
| Connection and billing flows (return to screen, billing refresh, site moved) | met | an:10/40 |
| Phase C pricing (rankings, PageSpeed) | met (plugin side) | an:72 |
| Next steps: full free-user journey on staging | partial (environment) | an:98: connect-return covered by unit tests only. an:149/196: live optimize blocked by Gemini timeouts. an:9: no DataForSEO credentials. |
| i18n | partial | an:67, an:124, N7 |
| Accessibility basics | partial | an:122 |

## Acceptance criteria checklist

| Issue | Criterion | Status | Ref |
|---|---|---|---|
| #32 | Every "Owns" piece exists with tests | partial | N6 (no AiActionButton test) |
| #32 | Scaffold title format | met | PR 60 |
| #33 | Page visible with `statute_seo_settings`, any module or connection state | met | `Admin.php:127-136` |
| #33 | Views render from CloudContext; costs match `/v1/account` pricing | met (connected) | `AiCostTable.vue`, `aiCatalog.js:152-197` |
| #33 | Top up / Subscribe open billing; balance refreshes on return | met | `billingReturn.js`, `CloudContext.php:101,187-191` (lag: an:10/40) |
| #33 | AI preferences save and are used by every AI request | partial | an:13/15 |
| #34 | No `content-ai` module reference | met | grep 0 |
| #34 | No feature labelled Pro unless required | met | `Modules.vue:242-324` |
| #34 | "Statute Cloud" used consistently | met | grep |
| #35 | Every AI action shows its cost before running | partial | N9 (Optimize button; cost appears in the modal) |
| #35 | No red-text dead ends | partial | an:101, an:94 (`AiTab.vue:65-67,124-126`) |
| #35 | No "click again" flow | met | `useContentAi.js:19,33` |
| #36 | Not-connected and out-of-credits never dead-end | met | `bulkOptimize.js:55,69-71`; `BulkActions.php:318-333,494-506` |
| #37 | Cost before running; results automatic | met | `KeywordResearchPanel.vue:26-33,151` |
| #37 | Adding a keyword updates focus keywords | met (5-keyword silent cap N11) | `AiTab.vue:653-662` |
| #38 | Nothing changes until the user approves | met | `InternalLinkInserter.php:59-80` |
| #39 | Stored `_statute_seo_cloud_audit` results displayed | differs | N14 |
| #40 | Image saved to Media Library and used for OG/Twitter | met | `OgImageMediaImporter.php:19-21,64-71`; `MetaFields.php:145-170` |
| #41 | Cost shown up front; applied values pass audit checks | met | `BulkMetaForm.vue:33-45`; `MetaCandidatePicker.php:19-22,82-87` |
| #42 | `all_images_have_alt` / `image_alt_focus_keyword` improve | partial | N13 |
| #43 | Inserted FAQ renders and validates as FAQPage JSON-LD | met (code-read, not validated live) | `FaqSchema.php:55,95-125` |
| #44 | Brief → draft with headings in one click | met | `ContentBriefDraftCreator.php:54,86-90` |
| #45 | Unit tests: filters add fields and set edition | met | `tests/Cloud/HubClientTest.php:604-741` |
| #46 | Tracked keywords display; limits enforced with clear upgrade path | partial | an:20 (limit only after a 429); upgrade dialog `RankTrackingPanel.vue:401-405` |

## New deviations

| # | Brief / AC (quote) | What the code does | Sev | Remediation |
|---|---|---|---|---|
| N1 | "Always visible: … Dashboard" | `assets/js/pages/Dashboard.vue`: no AiActionButton, credit display or AI page link (0 matches). It says posts "could use a quick pass" with no action (`:100,123`). No sub-issue owned this. | high | Dashboard AI card: balance, priced "Write missing descriptions" (bulk meta) / "Optimize low-score posts", or Connect. |
| N4 | "insert as an FAQ block" | Classic editor: the user pays, then sees "Open this post in the block editor to insert the FAQ" (`assets/js/seo-drawer/faq/FaqGenerator.vue:54-60`). | high | Warn before the charge in the classic editor, or offer Copy as HTML (the reader parses `.statute-seo-faq` markup). |
| N3 | "with Revert where something was changed" | Link insert overwrites the single per-post snapshot (`src/PHP/InternalLinks/InternalLinkInserter.php:77-78`, `src/PHP/Optimize/OptimizationSnapshot.php:68-79`). After Optimize then Insert, Revert undoes only the link; the optimize is only in revisions. AI-page inserts have no Revert UI. | medium | Don't overwrite a newer optimize snapshot (or keep a stack); add Undo on inserted rows. |
| N2 | "Always visible: … Site Auditor" (interpretation) | Cloud audit AiActionButton is present (`CloudAuditPanel.vue:11-19`). Findings and post rows have no Optimize with AI (`components/ui/AuditFinding.vue`, `AuditPostList.vue`). | low | Optionally add "Optimize with AI" on Site Auditor post rows (reuse `openOptimizeScope`). |
| N5 | Tools: "Optimize posts · Bulk titles & descriptions …" | No Optimize card in the connected tool grid (`assets/js/cloud/tools/*.js`). | low | Register an Optimize card linking to the Posts list. |
| N6 | "every helper ships with its unit test" (#32) | No AiActionButton test in `tests/js/`. | low | Component test (connect / plan / credits / error). |
| N7 | After OAuth "return to this page" | Prints the raw `cloud_error` code; the sprintf has no translators comment (`assets/js/pages/AiPage.vue:79`). | low | Map codes to sentences; add a translators comment. |
| N8 | "Connect free and get 100 credits" | `ConnectDialog.vue:14` says "free credits" with no number. | low | Say "100 free credits". |
| N9 | "Shows its cost before it runs (Optimize · 6 credits)" | Drawer Optimize button shows no cost (`AiTab.vue:16-24`). The modal shows the estimate but no balance (`OptimizeScopeModal.vue:67-68,180`). | low | Show the balance next to the modal estimate. |
| N10 | "never overwrite the field silently; undo available" (#35) | AI tab meta "Apply" writes directly, no Undo (`AiTab.vue:138,154,645-651`). The General tab has Undo. | low | Reuse AiSuggestionPicker (can-undo). |
| N11 | "add a keyword … in one click" (#37) | A sixth focus keyword is silently ignored (`AiTab.vue:659`). | low | Show "Up to 5 focus keywords". |
| N12 | "choose posts" (#41, AI page tool) | Scans the 200 newest posts and sends at most 50 (`BulkMetaSelector.php:49,58,145`). | low | Add paging or a date filter, or point to the Posts list. |
| N13 | "`image_alt_focus_keyword` checks improve" (#42) | The keyword is sent as context only; the returned alt is not checked (`ImageAltRequestBuilder.php:87,116-117`). | low | Prefer or flag alts containing the keyword. |
| N14 | "Stored `_statute_seo_cloud_audit` results are displayed" (#39) | Differs: site-level audit only (`post_id` 0, `SiteCloudAudit.php:116-119`). The post meta is never written or read. | low | Accept the site-level design and update the issue; drop the dead per-post branch (`CloudAuditHandler.php:51,119`). |
| N15 | Cloud audit tool card | Card needs `manage_options` (`CloudAuditTool.php:60`); REST allows `statute_seo_site_auditor` (`CloudAuditController.php:63-64`). | low | Align the capability. |
| N16 | AI "Always visible" (drawer rankings) | `PostRankings.vue:2` hides the section when not connected. | low | Show a Connect card instead. |
| N17 | Tools registry gating | The FAQ, internal links and OG cards register in JS with no capability check (`cloud/tools/faq.js:26-33`, `internal-links.js`, `og-image.js`). | low | Gate as `keywordResearch.js` does, or register in PHP. |
| N18 | Phase 0 "live results via useRealtime" | Differs: `useRealtime.js` is unused (`composables/index.js:6`). Polling meets the goal. The `gated_by_cloud` branch is dead (`Settings.vue:434,1084`). | low | Record polling as the design; remove dead code later. |
| N19 | "Revert where something was changed" (bulk meta, alt text) | Differs (justified): no undo. Both only fill empty fields (`Settings.php:1735`, `ImageAltService.php:184-185`) or go through the review screen. Drawer Revert is a plain button because it costs 0 (`AiTab.vue:25-37`). | low | Accept, or snapshot reviewed overwrites. |

## Known deviations still open (audit-notes)

| Item | Brief rule | Evidence | Sev | Remediation |
|---|---|---|---|---|
| Bulk meta double click can charge twice (an:47) | "Bulk titles & descriptions, per post 1" | No server lock in `src/PHP/BulkMeta/BulkMetaService.php:73-144` (in-progress check only) | high | Lock per user + selection hash (OptionLock). |
| No costs before connecting (an:14) | "what each tool does and what it costs" | `AiConnectView.vue:30`, `AiActionButton.vue:70` | medium | Connect public pricing endpoint; read it when not connected. |
| Preferences not used by every request (an:13,15) | "Preferences: tone, language, audience, brand voice, terms" | All fields: `ContentAiService.php:349-359`. Tone and language only: `BulkMetaRequestBuilder.php:57-58`, `InternalLinksService.php:333-334`. None: optimize, FAQ, brief, alt, OG. | medium | Shared preferences reader + Connect support. |
| wp.org packs lack JS strings (an:67) | i18n | single bundle JSON + .vue sources | medium | Owner decision. |
| Bulk meta focus keywords not capped at 120 (an:194) | "Bulk titles & descriptions" | `BulkMetaRequestBuilder.php:56` (`Sanitizer::focus_keywords`) | medium | Use `Sanitizer::cloud_focus_keywords()`. |
| Review list capped at 100; no re-check (an:28) | "Review screen … per-post accept/reject" (#41) | `BulkMetaSuggestions.php:43` (`LIST_LIMIT = 100`) | medium | Page the list; re-check on Accept. |
| Charged when optimize drops content edits (an:128,134) | "Optimize a post (1 + 1 per check fixed)" | No plugin→Connect refund path | medium | Connect refund/report endpoint. |
| Rank keyword limit only after a 429 (an:20) | "Shows the plan's keyword limit" (#46) | `assets/js/cloud/rankTracking.js:176-180` | medium | Connect publishes the limit in `/v1/account`. |
| 423 `organization_locked` unmapped (an:101) | "every error offers the next step" (#35) | `CloudErrorMapper.php:33,166` | medium | Dialog explaining the lock. |
| Contributors get a generic not-allowed error (an:94) | same | `BulkActions.php:231-238`, `OptimizeController.php:353` | low | Hide the actions or say who can run them. |
| Low balance blocks a free cached result (an:18) | "Shows its cost before it runs" | `AiActionButton.vue:99-101` | low | Let the server decide. |
| Balance lag after a 2nd billing return within 30 s (an:10,40) | "balance refreshes on return" (#33) | `CloudContext.php:110,202-210` | low | Bypass the throttle after a billing return. |
| payg labelled "Free" (an:77) | Plans | `aiCatalog.js:246-251` | low | Add the label. |
| Cost table: generated PageSpeed label, no rank price; rank card unpriced (an:72) | "Cost of each action" | `aiCatalog.js:135,186-188` | low | Add catalog entries. |
| No `load_plugin_textdomain` (an:124) | i18n | absent in `src/` and `statute-seo.php` (`Domain Path` at `:12`) | low | Add on `init` if translations are bundled. |
| Tool card buttons all "Open"; focus lost on confirm failure (an:122) | a11y | `AiToolGrid.vue:23-28`, `OptimizeScopeModal.vue:81` | low | Per-tool aria-label; keep focus. |
| Scope modal has no stale-response guard (an:118) | Optimize scope picker | `OptimizeScopeModal.vue:216-240` | low | Ignore late responses. |
| Stale audit window after bulk apply (an:116) | "applied values pass the audit checks" | `BulkMetaApplier.php:17` (queues re-audit, keeps the old audit) | low | Clear the stored audit. |
| Rank tracking: no location/language (an:21), list drift (an:22), stale "Credits added" (an:71) | Rank tracking (#46) | `RankTrackingPanel.vue:265` | low | As noted in audit-notes. |
| FAQ re-insert duplicates the block (an:27) | "insert as an FAQ block" | `assets/js/seo-drawer/faq/faqBlocks.js:66-81,97-117` (always inserts) | low | Replace the existing `.statute-seo-faq` block. |
| No server lock: brief draft (an:24), cloud audit start (an:25) | #44, #39 | `ContentBriefDraftCreator.php:49`, `SiteCloudAudit.php:108-111` | low | OptionLock. |
| KR / brief copy claims a refund that may not happen (an:81) | Out-of-credits rules | `KeywordResearchHandler.php:113-115` | low | Reword. |
| No bulk alt action in Media grid view (an:19) | "Media Library bulk action" (#42) | core has no hook; list view `MediaBulkActions.php:95-100` | low | Document "list view". |

Resolved, not counted: OG "202 retry may pay twice" (an:26). Connect #104/#107 now always answer 200, so the plugin `RENDERING`/`retry_after` branch (`OgImageService.php:135-138`) is unreachable dead code (an:55).

## Differs by owner decision

- The plan-gate (426) dialog has no Top up (an:78, merged #151).
- Subscribers upgrade through the billing page; plan changes happen in Connect (an:57,158).
- OG image is in the free plugin, cloud-gated (epic #31; `OgImageTool.php:46-51`).
- Rank tracking is in the free plugin, cloud-gated (epic #31; `RankTrackingTool.php:57-64`).

## Open owner questions touching the plugin ([NEEDS HUMAN INPUT])

Inclusion rule: lines in audit-notes marked Decision needed, to confirm, OWNER QUESTION, OWNER OPTION or OWNER DECISION ITEM whose outcome changes plugin behaviour or copy. Connect-only billing, Hub and ops questions are left out.

- an:32 Are unusable results refunded for every AI tool? The plugin copy assumes so.
- an:35 Deliveries go only to port 443, but enrolment accepts any port. A site on :8443 would never receive AI results.
- an:37 Plugin uninstall on a multisite network activation has no per-site loop.
- an:39 Bulk cancel while Connect is unreachable leaves the batch running until the 12 h transient expires.
- an:42 Drawer reload hint with unsaved SEO edits: should it say to save first? Should a resumed General-tab job auto-open?
- an:49 A job queued in an earlier page load that completes before the drawer opens is not caught.
- an:57 Only the billing owner can change plan; other admins get 409 and have no in-app upgrade.
- an:62 Top-up line wording, and hiding it at 0 top-up credits.
- an:64-65 Credit farming via unlimited orgs; the free bonus is also granted to webhook and console orgs. This affects the "100 free credits" promise.
- an:67 wp.org language packs will not contain the JS bundle JSON or the .vue strings.
- an:83 A cancelled-but-not-revoked subscription shows no renewal date on the AI page meter. Show "Ends <date>"?
- an:85 Unused trial credits expire at the first paid renewal.
- an:99 A site removed in the Hub cannot be connected by another org (409 in the plugin connect flow).
- an:139 Connections made before #184 are unprotected until they reconnect; a filtered `rest_url` can show a false move.
- an:153,156 Sibling-core installs cannot connect; the recommended ownership challenge needs plugin and Connect work.
- an:193 Reservations open at renewal return into the new allowance.
- New: who owns the Dashboard (N1) and the optional Site Auditor optimize (N2) AI entry points? No sub-issue covered them.
# Part B: statute-connect vs the brief

Audited origin/main 1b9f5ef (before #185, which since fixed the optimize "rewritable" deviation). 16 sections: 11 met, 4 partial, 1 differs.

| Section | Status | Notes |
|---|---|---|
| 1. Action pricing and published prices | partial | All brief prices match `config/ai.php:175-197`; `ActionPricing` drives reservations and `/v1/account` pricing. Deviations below. |
| 2. Free credits (100 once) | met | `OrganizationObserver::created`, `FreeBonusCredits` (top-up bucket, unique grant key). |
| 3. Credit buckets, renewals, trials, refunds | partial | Allowance spent first, refunds return to their bucket, renewal resets allowance only, first period granted once. |
| 4. Polar billing | partial | Plans and packs from env; upgrade in place, downgrade at period end, portal billing owner only. |
| 5. Plan gates | met | One map `config/statute.php:149-159`; bulk optimize credits-only; FAQ, alt text, bulk meta any plan. |
| 6. Out-of-credits contract | differs | 429 `credits_exhausted` instead of 402 (plugin handles both). |
| 7. Batch job submission | met | All-or-nothing reservation, dispatch after commit, release on dispatch failure, cancel. |
| 8. AI job types | met except optimize partial | Image alt (vision), FAQ, content brief, bulk meta, internal links, keyword research, DataForSEO ideas, cloud audit, OG image. |
| 9. AI preferences reaching Connect | partial | Only tone and language reach some prompts. |
| 10. Rank tracking and PageSpeed charging | met | 1 credit per started 10 keywords per day; PageSpeed 1, cache hits free. Prices need owner sign-off (question 8). |
| 11. Stale job sweep | met | Every 5 minutes; fails, refunds and notifies. |
| 12. Result webhooks to sites | met | Site-sent callback address; signed with the secret the site holds; pinned, no redirects. |
| 13. Hub pieces the epic touched | met | Billing page balances and actions, owner/admin only, real plan names and dates. |

## Deviations

| Area | Brief | Code | Sev | Remediation |
|---|---|---|---|---|
| Pack credits | Owner #103: credits on `order.paid` | `OrderCreatedHandler.php:37-56` grants pack credits (and promotes free orgs to payg) on `order.created`; `OrderPaidHandler` handles subscription orders only | high | Move pack grants to `order.paid` with a per-order idempotency key; check the sandbox `order.created` status for one-time products. |
| Pricing before connecting | "what each tool does and what it costs" before connecting | Pricing only in authenticated `GET /v1/account` (`routes/api.php:74,81`) | medium | Public cacheable `GET /v1/pricing` returning `publicMap()` plus `required_plans`. |
| Price 0 | config: "A price of 0 credits turns the charge off" | `CreditMeter::reserve` throws on cost <= 0 (`CreditMeter.php:65-67`); most callers do not guard (AiJobSubmissionService 110-112, ImageAlt 90-91, FAQ 109-110, ContentBrief 120-122, OgImageController 85-87, BatchJobSubmitter 132) | medium | Skip the reservation at cost 0 in one place, or fix the config comment. |
| Revoked subscription | Only top-ups survive the reset | `SubscriptionRevokedHandler.php:50-57` never expires `allowanceBalance()` | medium | Expire the allowance on revoke (owner question 18). |
| AI preferences | "tone, language, audience, brand voice, terms to use or avoid" | No audience, brand voice or terms fields; tone/language only in `GenerateMetaPrompt.php:65`, `AnalyzeReadabilityPrompt.php:67`, `InternalLinksPrompt.php:76` | medium | One optional `preferences` object on AI requests and a shared prompt fragment. |
| Optimize language | Optimize "single and bulk" for every user | Connect #41 open: no per-language word lists; plugin sends the word-list metrics only for English sites | low | Implement #41 or move it to the next milestone. |
| Charged when the plugin drops content | "1 + 1 per check fixed" | No plugin-to-Connect refund path | low | Owner question 25. |
| Rank keyword limit | Limits come from Connect via `/v1/account` | Plan limits (`config/rankings.php:65`) not in the account response | low | Publish `rankings.keyword_limit`. |
| Plan tiers | Free/Solo/Business/Agency | `payg` tier added (`config/statute.php:140`); openapi lists `enterprise`, omits `payg` | low | Document. |
| Refund reversals | completeness | No refund-reverted event handled (`PolarEvent.php:34-52`) | low | Handle or document as manual. |
| Billing links | #46: separate subscribe and top-up URLs | `AccountBilling.php` sets both to `billing_url` | low | Anchors (`#top-up`, `#plans`) or update #46. |
| Idempotency | completeness | Per Polar event id; ambiguous shared-customer events stored without an org; `CustomerUpdatedHandler` matches by customer id `first()` | low | Revisit after the pack grant move. |
| Untrack on payg | usability | The rank_check gate also wraps `DELETE /rankings/track` (`routes/api.php:195-197`) | low | Take the gate off untrack. |
| Zero-balance gate | completeness | `RequireCredits.php:42` refuses at balance <= 0 before the cache lookup, blocking free cache hits | low | Look up the cache first, or accept. |
| Webhook ports | completeness | Delivery allows only 443 (`SafeHttpClient.php:161`); enrolment has no port rule | low | Owner question 10. |

Known low items carried from the run notes (not re-verified): rate limits count per request not per item; base64 image kept in `jobs_log.context` until the job runs; FAQ grounding enforced by prompt only; a reservation left open when settling throws after completion is never swept; an OG render has no sweep if PHP dies mid-render; single-job services keep credits until the 180-minute sweep when queue dispatch throws.

## 6. Remediation status (2026-11-12)

Re-checked read-only against statute-seo origin/main `acede70` and statute-connect origin/main `da407ea`. Every sub-issue of #228 is closed (seo #229-#241, #255; connect #186-#197, #210, #211); #228 itself is still open. Issue → PR: seo #229→#244, #230→#242, #231→#243, #232→#247, #233→#250, #234→#245, #235→#251, #236→#246, #237→#252, #238→#248, #239→#249, #240→#253, #241→#254, #255→#256; connect #186→#199, #187→#198, #188→#208, #189→#204, #190→#203, #191→#200, #192→#201, #193→#202, #194→#206, #195→#209, #196→#207, #197→#205, #210→#212, #211→#213. Verdicts below come from the code, not only from the run notes.

### Summary

| Scope | Rows | Resolved | Partial | Open | Decided, no change |
|---|---|---|---|---|---|
| Plugin new deviations (N1-N19) | 19 | 14 | 2 | 1 | 2 |
| Plugin known deviations (an:NN) | 23 | 19 | 2 | 1 | 1 |
| Connect deviations | 15 | 11 | 1 | 3 | 0 |
| Owner questions (section 4) | 26 | 14 | 0 | 0 | 12 |

All four high findings are resolved (N1 #244, N4 #242, an:47 #243, Connect pack grants #199). All medium plugin findings are resolved. The remaining open and partial items are all low. They are listed under "Still open" below.

### Plugin (Part A)

| Row | Sev | Verdict | Evidence on main / what remains |
|---|---|---|---|
| N1 Dashboard AI entry | high | RESOLVED #244 (+#256) | `assets/js/pages/Dashboard.vue:518` → `dashboard/DashboardAiCard.vue:12-26,57-77` (Connect card or balance + priced Write descriptions / Optimize low-score). #256 says when more than 50 posts score low (one run sends the 50 newest). |
| N4 FAQ charged, classic editor | high | RESOLVED #242 | Classic editor now inserts (Visual/Text). Generate disabled when no editor can take it: `seo-drawer/faq/FaqGenerator.vue:19-24,99,248`. |
| N3 Link insert overwrites optimize Revert | med | RESOLVED #245 | `InternalLinks/InternalLinkInserter.php:34-36` (never replaces the optimize snapshot); `REST/InternalLinksController.php:29-31` `POST ai/internal-links/undo`. |
| N2 Site Auditor optimize | low | RESOLVED #244 | `components/ui/AuditPostList.vue:78-81`, `pages/SiteAuditor.vue:173,197,221`. |
| N5 Optimize card | low | RESOLVED #253 | `cloud/tools/optimize.js:6` (links to Posts list with per-post price). |
| N6 AiActionButton test | low | OPEN (not in any sub-issue) | `tests/js/` has no AiActionButton test (only `dashboardAi.test.js` etc.). |
| N7 Raw `cloud_error` | low | RESOLVED #253, #256 | `pages/AiPage.vue:77` `takeConnectCallback` maps codes to sentences. Search Console and Site Auditor use the same helper. |
| N8 "100 free credits" | low | RESOLVED #247, #253 | `components/ai/ConnectDialog.vue:67-69` takes the number from `/v1/pricing` and words it as credits for a new account. Without pricing it shows no number. |
| N9 Optimize cost/balance | low | RESOLVED #253 | `seo-drawer/optimize/OptimizeScopeModal.vue:69,189-191` balance next to estimate. |
| N10 AI tab Apply no Undo | low | RESOLVED #253 | `seo-drawer/tabs/AiTab.vue:145-147,165-167`. |
| N11 6th keyword silently dropped | low | RESOLVED #253 | `AiTab.vue:376` "up to %d focus keywords". `GeneralTab` still hardcodes 5 (follow-up). |
| N12 Bulk meta scans 200 / sends 50 | low | PARTIAL #243 | Hint only: `components/bulk-meta/BulkMetaTool.vue:70-71` points to the Posts list. Limits unchanged: `BulkMeta/BulkMetaSelector.php:49,58`. |
| N13 Alt keyword not checked | low | DECIDED-NO-CHANGE #254 | Documented as a hint: `ImageAlt/ImageAltRequestBuilder.php:26`. |
| N14 Per-post cloud audit meta | low | RESOLVED #254 (code) | `_statute_seo_cloud_audit` 0 hits; dead per-post branch removed. Not checked whether issue #39's criterion was reworded. |
| N15 Cloud audit capability | low | RESOLVED #254 | `Cloud/CloudAuditTool.php:48` `manage_options`; `REST/CloudAuditController.php:67-68` uses it. |
| N16 Drawer rankings hidden | low | RESOLVED #253 | `seo-drawer/rankings/PostRankings.vue:14-17` Connect card. |
| N17 JS tools ungated | low | RESOLVED #254 | FAQ listed from PHP with `edit_posts`. The JS tools extend only tools that PHP listed: `cloud/tools/internal-links.js:26`. |
| N18 useRealtime dead code | low | PARTIAL #254 | `useRealtime` and `gated_by_cloud` are gone (`composables/` has 6 files, 0 hits). Server-side `REST/RealtimeController.php` and RealtimeService still have no client. |
| N19 No undo on bulk fill-empty | low | DECIDED-NO-CHANGE #254 | No undo by design; the reason is now written in the code. |
| an:47 Bulk meta double charge | high | RESOLVED #243 | `BulkMeta/BulkMetaService.php:14,120-133` OptionLock per user+selection. |
| an:14 Costs before connecting | med | RESOLVED #247 + connect #198 | `Cloud/PublicPricing.php:88-96` reads `GET /v1/pricing`; fed through `CloudContext.php:39`. |
| an:13/15 Preferences on every request | med | RESOLVED #250 + connect #203 | `Cloud/AiPreferences.php`; `ApiClient.php:212,250,300,357,454,559,678`; Connect `Prompts/PreferencesPromptFragment.php`. Residual: creativity, reading_level, length, emoji and suggestion_count are still ignored by Connect. |
| an:67 wp.org packs lack JS strings | med | RESOLVED #252 (Q23) | Shipped with the plugin: `bin/release.sh:68-72` builds the POT and the JSON files. |
| an:194 Focus keywords cap | med | RESOLVED #243 | `BulkMeta/BulkMetaRequestBuilder.php:56` `Sanitizer::cloud_focus_keywords`. |
| an:28 Review list cap / re-check | med | RESOLVED #243 | `BulkMeta/BulkMetaSuggestions.php:43,163-187` (20 per page); `SuggestionRecheck.php:38`. |
| an:128/134 Charged for dropped edits | med | RESOLVED #248 + connect #201 | `Optimize/UnappliedEditsReporter.php:79` → `ApiClient.php:630-631`; Connect `routes/api.php:153`. |
| an:20 Rank limit only after 429 | med | RESOLVED #251 + connect #198 | `cloud/rankTracking.js:177`; `CloudContext.php:257-279`; Connect `AccountController.php:67`. |
| an:101 423 unmapped | med | RESOLVED #246, #253 | `Cloud/CloudErrorMapper.php:106,195,245`; `cloud/handleCloudError.js:21`. The dialog links to the support email Connect sends. |
| an:94 Contributors generic error | low | RESOLVED #246 | `Admin/BulkActions.php:179` hides the bulk actions from users who cannot run them, and a who-can message is shown. The drawer Optimize button still shows for contributors but now explains who can run it. |
| an:18 Low balance blocks cached result | low | PARTIAL #253 (plugin) | Plugin defers to the server (`components/ai/AiActionButton.vue:63`, `server-checks-credits` in AiTab/GeneralTab). Connect still refuses at balance 0 before the cache lookup (see Connect zero-balance row). |
| an:10/40 Balance lag after billing return | low | RESOLVED #254 | `Cloud/CloudContext.php:132` `BILLING_REFRESH_THROTTLE = 5`. |
| an:77 payg labelled Free | low | RESOLVED #253 | `pages/ai/aiCatalog.js:361`. |
| an:72 Cost table labels / rank price | low | RESOLVED #253 | `aiCatalog.js:122-123,198,226-234`. |
| an:124 No load_plugin_textdomain | low | RESOLVED #252 | `src/PHP/TextDomain.php:68`. |
| an:122 Tool buttons / focus | low | RESOLVED #253 | `pages/ai/AiToolGrid.vue:23,26` aria-label; `OptimizeScopeModal.vue:79`. |
| an:118 Scope modal stale response | low | RESOLVED #253 | `OptimizeScopeModal.vue:235-258` sequence guard. |
| an:116 Stale audit after bulk apply | low | RESOLVED #243 | `BulkMeta/BulkMetaApplier.php:50`. |
| an:21/22/71 Rank location, list drift, stale "Credits added" | low | PARTIAL | an:71 is resolved by seo #139, which landed before the audit baseline 327afce (`rank-tracking/RankTrackingPanel.vue:278-285` uses the context balance as the snapshot), so the audit row was out of date for an:71. an:21 is deferred (not small, per the #235 follow-ups). an:22 is deferred (needs a Connect list endpoint). |
| an:27 FAQ re-insert duplicates | low | RESOLVED #254 | `seo-drawer/faq/faqBlocks.js:208-229` replaces the existing section. |
| an:24/25 Brief draft / cloud audit lock | low | RESOLVED #254 | `Services/ContentBrief/ContentBriefDraftCreator.php:60`; `Cloud/SiteCloudAudit.php:128-136`. |
| an:81 KR/brief refund copy | low | OPEN (not in any sub-issue) | Unchanged: `KeywordResearchHandler.php` `failed()` still says "The credits for this search were refunded". |
| an:19 No bulk alt in grid view | low | DECIDED-NO-CHANGE #254 | Documented as list-view only: `Admin/MediaBulkActions.php:24`. |

Also from Part A:
- "Differs by owner decision" (426 dialog, plan change in Connect, OG and rank tracking in the free plugin): unchanged and still decided.
- "Resolved, not counted" (an:55): the OG `RENDERING`/`retry_after` dead branch is still present (`Cloud/OgImage/OgImageService.php:45,116`).

### Connect (Part B)

| Row | Sev | Verdict | Evidence on main / what remains |
|---|---|---|---|
| Pack credits on order.created | high | RESOLVED #199 | `Billing/Handlers/OrderCreatedHandler.php:14-24` grants nothing; `OrderPaidHandler.php:160` `credit_pack:<order>` grant key. Deploy: the Polar webhook must include `order.paid`. |
| Pricing before connecting | med | RESOLVED #198 | `routes/api.php:78-80` `GET /v1/pricing` (PricingController). |
| Price 0 crashes | med | RESOLVED #208 | `Billing/CreditMeter.php:79` throws only on `cost < 0`; a free action reserves a zero row (`:45,64`). |
| Revoked subscription keeps allowance | med | RESOLVED #204 | `Billing/Handlers/SubscriptionRevokedHandler.php:16,53` `expireAllowance`. |
| AI preferences | med | RESOLVED #203 | `Services/Ai/Prompts/PreferencesPromptFragment.php`, used by the Optimize, Faq, GenerateMeta and Readability prompts, keyword research, audit and brief. |
| Optimize language (#41) | low | OPEN, not in remediation | connect #41 is still OPEN (milestone 1.0.0). |
| Charged when plugin drops content | low | RESOLVED #201 (Q25) | `routes/api.php:153-155` `POST /v1/jobs/{id}/unapplied`. Trust gap: see the owner review list. |
| Rank keyword limit in account | low | RESOLVED #198 | `Api/AccountController.php:67`. Follow-up: `TrackedKeyword::scopeDueForDailyCheck` still reads `rankings.plan_limits` directly. |
| Plan tiers / openapi | low | RESOLVED #209 | `docs/api/openapi.yaml:65,197,2111` list payg; `enterprise` 0 hits. The `subscription_status` enum and billing fields are still out of date (follow-up). |
| Refund reversals | low | OPEN, not in remediation | `PolarEvent.php` has no refund-reverted type (refunds are handled by `OrderRefundedHandler`). |
| Billing links anchors | low | RESOLVED #209, #213 | `Billing/AccountBilling.php:19-20` `open=plans` / `open=top-up` survive sign-in. |
| Idempotency, shared customer | low | OPEN, not in remediation | `Billing/Handlers/CustomerUpdatedHandler.php:50` still matches with `first()`. |
| Untrack on payg | low | RESOLVED #209 | `routes/api.php:212-215` untrack sits outside the gate. |
| Zero-balance gate | low | PARTIAL #208 | Free actions pass (`Http/Middleware/RequireCredits.php` checks `isFree`). Cached results are still refused at balance <= 0 before the cache lookup. |
| Webhook ports | low | RESOLVED #207 (Q10) | `Support/WebhookUrlValidator.php:18-43` applies the SafeHttpClient rule (`SafeHttpClient.php:159-162`) at approve: `ConnectApproveAuthorizationController.php:120`. |
| (#184 optimize rewritable, fixed before the audit) | high | RESOLVED #185 | Not counted above. |

Known low items carried from the run notes (rate limits per request, base64 in context, FAQ grounding by prompt, unswept settle/OG failures, 180-min sweep on dispatch throw) were not part of #228 and were not re-checked. The jobs_log context growth among them is now bounded by the 30-day payload clear (#205).

### Owner questions (section 4)

| Q | Verdict | Evidence / decision |
|---|---|---|
| 1 Credit farming | RESOLVED connect #206, #213 | `FreeBonusCredits.php:22-33`: one bonus per verified user, unique grant key; webhook and console orgs get none. #213 keeps the bonus out of failed connects. Residual: deleting the account and registering again gets a new bonus. |
| 2 Refund unusable results | DECIDED-NO-CHANGE | Already done. |
| 3 Trial credits expire at first renewal | DECIDED-NO-CHANGE | Kept. |
| 4 No upgrade difference during trial | DECIDED-NO-CHANGE | Kept. |
| 5 "Ends <date>" | RESOLVED connect #209, seo #253 | `AccountBilling.php:77` `ends_at`; the plugin meter shows the end date. |
| 6 Billing owner only changes plan | DECIDED-NO-CHANGE | Kept. |
| 7 past_due daily rank checks | DECIDED-NO-CHANGE | Kept. |
| 8 Rank check price, timeout, chunk | DECIDED-NO-CHANGE | Kept (env `RANKINGS_BATCH_CHUNK_SIZE=10` per section 3). |
| 9 402 trips breaker | RESOLVED connect #209 | `External/Providers/AbstractExternalProvider.php:101` `[401, 402, 403, 429]`. |
| 10 Webhook ports | RESOLVED connect #207 | Same rule at enrolment and delivery (see the Connect table). |
| 11 Redirecting Hub site_url | DECIDED-NO-CHANGE | Kept. |
| 12 Hub removal releases site | RESOLVED connect #207 | `Services/Hub/HubSiteRemover.php:25,81` revokes the tokens. Residual: Hub SiteSecret is not revoked on removal or move. |
| 13 Ownership challenge | RESOLVED connect #202 + seo #249 (+ connect #212 reclaim) | `Services/Oauth/SiteOwnershipChallenge.php`, `ConnectApproveAuthorizationController.php:18,46`; plugin `Cloud/OwnershipChallenge.php`. The pending connect now lasts 60 min (#256). |
| 14 Token endpoint 300/min | DECIDED-NO-CHANGE | Kept. |
| 15 No Hub GSC disconnect | DECIDED-NO-CHANGE | Kept. |
| 16 Webhook secret Rotate/Revoke | DECIDED-NO-CHANGE | Kept. |
| 17 Reservations at renewal | RESOLVED connect #204 | `CreditMeter.php:109,120` `allowance_resets`: refunds from before a reset return only their top-up part. |
| 18 Revoked keeps allowance | RESOLVED connect #204 | See the Connect table. |
| 19 Retention | RESOLVED connect #205 | `Services/Retention/DataRetentionService.php:86` `clearJobPayloads` (keeps the reservation ids), `:131` `purgeRemovedSites` (waits while a job is open; jobs_log rows are kept with `site_id` null), `:167` `pruneUntrackedPositions`. `config/statute.php:77` sets 30 days. It runs from `statute:prune-logs` (`routes/console.php:52-55`). The service has no ledger or polar_events pruning. |
| 20 Rank tracking and OG in free plugin | DECIDED-NO-CHANGE | Placement kept. |
| 21 billing-portal route | RESOLVED connect #209 | `billing-portal` has 0 hits in `routes/api.php`. |
| 22 Owner of N1/N2 | RESOLVED seo #244 | Owned by this run. |
| 23 JS translations | RESOLVED seo #252 | Shipped with the plugin (see an:67). |
| 24 Multisite uninstall | RESOLVED seo #254 | `uninstall.php:154-160` loops over `get_sites()` with `switch_to_blog`. |
| 25 Refund dropped optimize edits | RESOLVED seo #248 + connect #201 | See an:128. |
| 26 429 vs 402 | DECIDED-NO-CHANGE (documented) | Kept 429; `docs/api/openapi.yaml:59-60`. |

Not tracked by #228: the plugin-only notes questions listed only in Part A were not re-checked one by one (an:39 bulk cancel while unreachable, an:42 drawer reload hint, an:49 earlier-load job, an:62 top-up line wording, an:139 pre-#184 connections).

### Still open (by severity)

All remaining items are low; none is high or medium.
1. Connect: a cached result is still refused at balance 0 (`RequireCredits` runs before the cache lookup). This also leaves plugin an:18 partial.
2. Connect #41: optimize has no per-language word lists (still open, milestone 1.0.0).
3. Plugin an:21: rank tracking has no location/language setting. an:22: the local tracked-keyword list can drift (needs a Connect list endpoint).
4. Plugin an:81: the keyword research and brief failure text still promises a refund that may not happen.
5. Plugin N12: bulk meta still scans 200 and sends 50 (hint added, no paging).
6. Connect: refund reversals are not handled; `CustomerUpdatedHandler` still matches with `first()`.
7. Plugin N18 and an:55: dead `RealtimeController`/`RealtimeService` and the OG `RENDERING` branch remain.
8. Plugin N6: no AiActionButton unit test.

### Regressions and new risks in the changed areas

These come from the merge follow-ups and were re-checked where a file:line is given. None blocks the deploy, but item 1 changes who can connect.
- **Ownership challenge (#202/#249) changes who can connect.** Sites Connect cannot reach (local installs, private networks, basic-auth staging) can no longer connect. Connect #202 and plugin #249 must ship together; plugins older than #249 cannot connect.
- **Unapplied-edit refund trusts the site (#201).** A dishonest site can claim the content-edit refund once per job within 24 h for its own org.
- **Bulk meta lock (#243).** A request that dies while holding the lock blocks that selection for up to 2 minutes. Paging by offset skips rows that were decided until the user pages back or refreshes.
- **Script translations (#252).** Each handle inlines the whole bundle JSON, so edit.php carries two copies. The repo has no `readme.txt`, but `bin/wp-org-publish.sh:68-69` reads the Stable tag from it.
- **Capability narrowing (#254).**
  - The cloud audit REST route moved from `statute_seo_site_auditor` to `manage_options`, so editors who have the Site Auditor capability lose cloud audit.
  - The Site Auditor menu needs the seo-analysis module, so a fresh install shows the Dashboard AI card but no Site Auditor.
- **Optimize delivery (#248).** A queue failure inside `dispatch_safely` (`Cloud/WebhookReceiver.php:314-343`) can mark an already applied result as failed. A later refund does not refresh the open editor's balance.
- **Lock state (#246).** `CloudContext` reports the site as connected while `/v1/account` answers 423, so the lock only shows when an action runs.
- **Hub SiteSecret not revoked (#207/#212).** It survives both Hub removal and a reclaim move.
- **Reclaim event visibility (#212).** The `site_org_moved` event is filed under the new org, so the old org cannot see it.
- **Over-promised bonus copy (#198/#253).** `/v1/pricing` publishes `free_bonus_credits` to everyone. The plugin copy now says "a new account", which still over-promises to returning users.

### Coordinator decisions under "use my recommendations" for owner review

Owner questions:
- **Q1:** one free bonus per verified user; webhook and console orgs get none; no ledger backfill of old bonus keys.
- **Q5:** show "Ends <date>" for cancelled-not-revoked subscriptions.
- **Q9:** a 402 quota error trips the provider circuit breaker.
- **Q10:** a single port rule (HTTPS 443) at both enrolment and delivery.
- **Q12:** Hub removal revokes the site's tokens and releases its address.
- **Q13:** ownership challenge at approve. Also: a passed challenge reclaims a site from another org (move, revoke the old tokens, move notice); suspended sites stay suspended.
- **Q17/Q18:** pre-reset reservations refund only their top-up part; revoke expires the allowance.
- **Q19:** clear payloads after 30 days, purge removed Hub sites, prune untracked positions; never prune the ledger or polar_events.
- **Q21:** remove the billing-portal route.
- **Q22:** this run owns the Dashboard and Site Auditor AI entry points.
- **Q23:** ship the PHP and JS translations with the plugin.
- **Q24:** a network uninstall loops over every site.
- **Q25:** dropped optimize edits are reported and refunded once within 24 h. This opens the trust question above.
- **Q26:** keep 429 `credits_exhausted` and document it.
- **Kept with no change:** Q2, Q3, Q4, Q6, Q7, Q8, Q11, Q14, Q15, Q16, Q20.

Other decisions:
- **2FA journey blocker:** billing, top-up, subscribe and account pages open without two-factor; Hub site management still requires it.
- **AI language precedence:** a per-request choice wins, then the saved preference, then the site locale. Briefs send the saved preferences, and the locale only picks the search results language (#256).
