# 048 — Content AI Suggestions — Task Breakdown

> **Tier:** Pro | **Est.:** 8–12 days

## Phase 1: Module Registration & API Client (Day 1–2)

- [ ] **T1.1** Add `content_ai` to `ModuleRegistry` with `tier: 'pro'`
- [ ] **T1.2** Add `content_ai` settings group (tone, language)
- [ ] **T1.3** Create `ContentAiService.php` with API client skeleton
- [ ] **T1.4** Implement content hashing for cache keys

### ✅ Acceptance
- [ ] Module only activates with valid Pro license
- [ ] API client sends authenticated requests to Cloud API

---

## Phase 2: Meta Generation (Day 2–4)

- [ ] **T2.1** Implement `generate_meta()` — send content, receive title/desc suggestions
- [ ] **T2.2** Implement caching per content hash
- [ ] **T2.3** Create REST endpoint `POST /ai/generate-meta`
- [ ] **T2.4** Build editor tab "AI Suggestions" with Generate Meta button

### ✅ Acceptance
- [ ] Button generates 3 title + 2 description options
- [ ] "Apply" button sets meta in editor fields
- [ ] Results cached — re-clicking doesn't re-call API

---

## Phase 3: Related Keywords (Day 4–6)

- [ ] **T3.1** Implement `suggest_keywords()` in service
- [ ] **T3.2** REST endpoint `POST /ai/keywords`
- [ ] **T3.3** Related keywords UI section with "Add" actions

### ✅ Acceptance
- [ ] Shows related, LSI, and question-format keywords
- [ ] "Add" inserts keyword into focus keywords list

---

## Phase 4: Readability Analysis (Day 6–8)

- [ ] **T4.1** Implement `analyze_readability()` in service
- [ ] **T4.2** REST endpoint `POST /ai/readability`
- [ ] **T4.3** Readability cards with paragraph-level suggestions

### ✅ Acceptance
- [ ] Shows sentence-level suggestions (length, passive voice, keyword usage)
- [ ] Paragraph highlights link to specific content locations

---

## Phase 5: Testing & Polish (Day 8–12)

- [ ] **T5.1** Unit tests for caching, hashing
- [ ] **T5.2** Integration tests with mocked API
- [ ] **T5.3** Pro gate verification — free users see upgrade prompt
- [ ] **T5.4** Loading/error state handling

### ✅ Acceptance
- [ ] All tests pass
- [ ] Free tier shows tasteful upgrade CTA, not errors
- [ ] API failures degrade gracefully with helpful messages
