# 050 — Lazy SEO Evaluation Engine — Task Breakdown

> **Tier:** Free | **Est.:** 3–5 days

## Phase 1: Backend Evaluation Logic (Day 1–2)

- [x] **T1.1** Create `LazyEvaluationEngine.php` class.
- [x] **T1.2** Implement `resolve_global_templates()` to simulate SEO meta in memory.
- [x] **T1.3** Integrate `PostAnalyzer` with simulated data for DOMXPath evaluation.
- [x] **T1.4** Implement `persist_score()` to save calculated results to `_statute_seo_checks`.

### ✅ Acceptance
- [x] Engine accurately generates title/description via fallback.
- [x] Engine outputs correct standard SEO severity levels (`goodChecks`, `fairChecks`, `badChecks`).
- [x] Score is stored silently without generating persistent default meta arrays.

---

## Phase 2: REST API Endpoint (Day 2–3)

- [x] **T2.1** Create `LazyEvaluationController.php`.
- [x] **T2.2** Implement `POST /statute-seo/v1/checks/page` bulk route.
- [x] **T2.3** Add cache retrieval logic to bypass engine execution if `_statute_seo_checks` exists and is valid.
- [x] **T2.4** Register controller in `Plugin.php`.

### ✅ Acceptance
- [x] Endpoint successfully accepts array of `post_ids`.
- [x] Iterates through posts, skipping evaluated ones and calculating missing ones.
- [x] Returns structured JSON map of post ID to score results.

---

## Phase 3: Frontend Integration (Day 3–4)

- [x] **T3.1** Update PHP list table column output to inject `<span class="statute-seo-page-score" data-id="{post_id}"></span>`.
- [x] **T3.2** Create `AdminListTableScore` React application/component.
- [x] **T3.3** Implement batch aggregation of `data-id` attributes on page load.
- [x] **T3.4** Dispatch request to REST endpoint and update UI state per row.

### ✅ Acceptance
- [x] Placeholders appear properly in the SEO column.
- [x] Only one bulk API request is fired per list table load.
- [x] Rows update asynchronously with colored SEO score indicators.

---

## Phase 4: Testing & Polish (Day 4–5)

- [x] **T4.1** Implement cache invalidation upon post save/update.
- [x] **T4.2** Add unit tests for template resolution.
- [x] **T4.3** Test performance on list tables with 20+ unoptimized posts.
- [x] **T4.4** Verify out-of-the-box functionality (ensure plugin works magically like SureRank without migrations).

### ✅ Acceptance
- [x] Modifying a post clears its cached SEO score.
- [x] Performance remains acceptable without timeouts.
- [x] All unit and integration tests pass.
- [x] Plugin evaluates and displays scores for old posts magically without requiring background updates.
