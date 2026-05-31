# 055 — PageSpeed Core Web Vitals Integration (Free)

> **Priority:** P2 — Post–statute-seo 1.0
> **Effort:** Medium | **Est.:** 4–5 days
> **Tier:** Free
> **Status:** Not started
> **Depends on:** Statute Connect spec `C15-pagespeed-proxy` (PSI proxy), `C17-unified-audit-enrichment` (enriched audit webhook)
> **Extends:** spec `039-saas-engine-and-audit-v2` (`AuditEngine` + `SiteAuditEngine`, enrichment action hook), spec `005-site-auditor` (site audit admin UI)

---

## 0. Cross-repo contract alignment (2026-05-29)

This spec is the **consumer** half of the PageSpeed feature; statute-connect
`C15-pagespeed-proxy` is the **producer**. The two were aligned field-by-field
on 2026-05-29. The canonical contract — identical in both specs — is:

- **Submit (to Connect):** `POST /v1/jobs/pagespeed-analyze` — body
  `{ url, strategies: ["mobile","desktop"], post_id }`, sent by
  `ApiClient::pagespeed_analyze( string $url, int $post_id )`. The
  pending-job `type` stored locally is `pagespeed_analyzed`.
- **Webhook `type` received:** `pagespeed_analyzed` (the string
  `WebhookReceiver::dispatch()` switches on). Connect's internal job
  name `pagespeed_analyze` never appears on the wire.
- **Webhook envelope:** `{ job_id, type: "pagespeed_analyzed", post_id,
  url, result }`, error variant `{ …, error: { code, message } }`.
- **`result` shape (the model):** `{ analyzed_at, mobile: <per-strategy>,
  desktop: <per-strategy> }`. Connect always delivers **both**
  strategies. Per-strategy keys are defined by C15 §4 and stored
  verbatim — no renames. See §5.
- **Storage:** `_statute_seo_cwv_data` mirrors the producer and stores
  **both** strategies (§5). The drawer and auditor render `mobile`;
  `desktop` is retained for the Pro toggle.
- **Two delivery paths, one shape:** the direct `pagespeed_analyzed`
  webhook delivers `result`; C17's enriched audit delivers the same
  shape under `result.enrichments.pagespeed` with an added top-level
  `status`. `PageSpeedModule::persist_cwv()` accepts both (status
  optional). See §6.
- **429 forwarded verbatim:** `{ code: 'pagespeed_daily_limit_reached',
  message, retry_after, limit, plan }` (§11).

Status stays **Not started** — this is a pre-implementation alignment
pass, not the build.

---

## 0. Design tenet

**CWV are part of the audit, not a separate feature.**
Core Web Vitals (LCP, CLS, INP) are Google ranking signals. They belong
in the SEO audit result alongside title optimization and schema validity.
This spec wires PageSpeed Insights data — delivered by Connect's C17
enriched audit webhook — into the existing audit score and renders it
in the site auditor and editor drawer with the same visual language as
every other criterion.

CWV data is stored separately from the on-site audit result so that the
two lifecycles are independent: a re-run of the on-site audit does not
invalidate the 24-hour-cached PSI result, and the CWV display panel
can render even when no cloud audit has been triggered.

---

## 1. Problem

Statute SEO's on-site audit (spec 039) scores every on-page SEO signal
but has zero visibility into performance. Users who check the audit and
see a 90 score can have pages that are failing on Core Web Vitals and
have no indication of it in the plugin. Competing tools (Ahrefs Site
Audit, SEMrush Site Audit, Moz) all surface CWV data prominently.

Connect's C15 and C17 specs provide the data layer. This spec is the
free plugin's consumer: it submits enriched audit jobs, receives and
persists the CWV payload, adds CWV criteria to the audit score, and
renders them in the editor drawer and site auditor.

---

## 2. Goals

- When Statute Cloud is connected, audit job submissions automatically
  request the `"pagespeed"` enrichment from C17 (no user action
  required).
- The `AuditJobHandler` detects the `enrichments.pagespeed` block in
  the webhook and persists it to a dedicated post meta key.
- Three new audit criteria are added to `AuditEngine`'s criterion set
  (§4): `cwv_lcp_pass`, `cwv_cls_pass`, `cwv_inp_pass`.
- The editor drawer's audit panel renders a "Core Web Vitals" section
  showing score + individual metrics when data is available.
- The site auditor page shows a CWV column/badge per post row.
- A standalone "Refresh PageSpeed" button lets users trigger an
  on-demand C15 job (single-URL, not an enriched audit) from the
  editor drawer and the site auditor post row.
- CWV data older than 7 days is visually flagged as stale and the
  refresh button is prominently surfaced.
- The feature degrades gracefully when Cloud is not connected: the CWV
  section renders a "Connect Statute Cloud to analyse Core Web Vitals"
  prompt, consistent with the pattern for all cloud-gated features.

---

## 3. Non-goals

- Running PageSpeed Insights locally without Statute Cloud (requires
  the user's own API key, which spec 039 explicitly removed from the
  plugin).
- Batch-refreshing all posts from the site auditor (the site-wide
  audit already triggers enrichments for each post; an explicit batch
  action is a future `061-bulk-cwv-refresh` spec).
- Historical CWV trend charts (v1 stores latest result only, consistent
  with spec 053's per-post meta overwrite pattern).
- Mobile vs. desktop toggle in the drawer (v1 shows mobile by default,
  desktop data is stored and accessible via filter for Pro extension).
- Google Search Console field data display (that belongs in the GSC
  module, spec 046; this spec covers Lighthouse lab data only).

---

## 4. New audit criteria

Three criteria added to `AuditEngine`. They follow the same
`CriterionInterface` contract established in spec 039.

| Criterion ID | Weight | Section | Pass condition |
|---|---|---|---|
| `cwv_lcp_pass` | 8 | `technical` | Lab data `lcp_ms ≤ 2500` (Good) |
| `cwv_cls_pass` | 7 | `technical` | Lab data `cls ≤ 0.10` (Good) |
| `cwv_inp_pass` | 7 | `technical` | Lab data `inp_ms ≤ 200` (Good) |

**Status logic per criterion:**

| Lab value | Status | Note text |
|---|---|---|
| LCP ≤ 2 500 ms | `pass` | "LCP is {value} ms — Good." |
| LCP 2 501–4 000 ms | `warning` | "LCP is {value} ms — Needs improvement (target: < 2 500 ms)." |
| LCP > 4 000 ms | `fail` | "LCP is {value} ms — Poor (target: < 2 500 ms)." |
| CLS ≤ 0.10 | `pass` | "CLS is {value} — Good." |
| CLS 0.11–0.25 | `warning` | "CLS is {value} — Needs improvement (target: ≤ 0.10)." |
| CLS > 0.25 | `fail` | "CLS is {value} — Poor (target: ≤ 0.10)." |
| INP ≤ 200 ms | `pass` | "INP is {value} ms — Good." |
| INP 201–500 ms | `warning` | "INP is {value} ms — Needs improvement (target: ≤ 200 ms)." |
| INP > 500 ms | `fail` | "INP is {value} ms — Poor (target: ≤ 200 ms)." |

**`na` fallback:** When no CWV data is stored for the post, all three
criteria return `status = 'na'` with note "No PageSpeed data available
yet — run a cloud audit to analyse Core Web Vitals." `na` criteria are
excluded from the score formula (spec 039 §1.1), so missing CWV data
does not penalise the score.

**Data source:** Criteria read the mobile strategy's lab data —
`_statute_seo_cwv_data['mobile']['lab_data']` (`lcp_ms`, `cls`,
`inp_ms`) — from post meta (§5). They do **not** trigger a PSI fetch
themselves — that is the job system's concern.

**Thresholds are filterable:**

```php
apply_filters( 'statute_seo_cwv_thresholds', [
    'lcp_good_ms'     => 2500,
    'lcp_warning_ms'  => 4000,
    'cls_good'        => 0.10,
    'cls_warning'     => 0.25,
    'inp_good_ms'     => 200,
    'inp_warning_ms'  => 500,
] );
```

---

## 5. Post meta storage

**Key:** `_statute_seo_cwv_data`

**Value** (stored as serialized array). It mirrors Connect's `result`
object (C15 §4): a top-level envelope plus **both** strategies, each
using the per-strategy shape verbatim — same keys, no renames:

```php
[
    'analyzed_at' => '2026-05-28T10:00:00Z',  // ISO-8601, from webhook result
    'received_at' => '2026-05-28T10:00:05Z',  // current_time('mysql', true)
    'mobile'  => [ /* per-strategy shape (below) */ ],
    'desktop' => [ /* per-strategy shape (below) */ ],
]
```

**Per-strategy shape** (identical for `mobile` and `desktop`, mirrors
C15 §4):

```php
[
    'performance_score' => 72,
    'lab_data'  => [
        'lcp_ms'         => 3200,
        'cls'            => 0.08,
        'inp_ms'         => 180,
        'fcp_ms'         => 1800,
        'ttfb_ms'        => 620,
        'speed_index_ms' => 3100,
    ],
    'field_data' => [
        'available'   => true,
        'lcp_p75_ms'  => 3800,
        'cls_p75'     => 0.09,
        'inp_p75_ms'  => 210,
        'fcp_p75_ms'  => 2100,
    ],
    'opportunities' => [
        [ 'id' => 'render-blocking-resources', 'title' => '...', 'savings_ms' => 450, 'display_value' => '...' ],
    ],
]
```

- **Both strategies are stored** (Connect always delivers both). The
  editor drawer and site auditor render `mobile` by default; `desktop`
  is retained for the Pro mobile/desktop toggle. This resolves the
  earlier §3 ↔ §5 mismatch ("desktop data is stored").
- The CWV audit criteria (§4) read `_statute_seo_cwv_data['mobile']
  ['lab_data']`.
- Connect's `diagnostics[]` array (C15 §4) is **not** persisted in v1 —
  the consumer UI does not use it (documented, intentional divergence;
  all other keys are stored verbatim).
- Value is overwritten on each fresh webhook delivery (no versioning in
  v1 — consistent with spec 053's approach for external audit meta).
- All fields are sanitized on write:
  - Numeric fields: `absint()` or `floatval()` and range-validated.
  - String fields: `sanitize_text_field()`.
  - The `opportunities` array is size-limited to 5 items (top
    opportunities only).
- Meta is deleted if the post is trashed or permanently deleted (hooked
  on `wp_trash_post` and `before_delete_post`).

---

## 6. Webhook handling

Both delivery paths converge on a single sink,
`PageSpeedModule::persist_cwv( int $post_id, array $block )`, which writes
the §5 meta (both strategies). The two paths differ only in where the
normalized block comes from:

- **Direct path (§6.2):** `$block = $payload['result']` — shape
  `{ analyzed_at, mobile, desktop }` (no `status`).
- **Enriched path (§6.1):** `$block = $result['enrichments']['pagespeed']`
  — the same shape plus a top-level `status`.

`persist_cwv()` treats `status` as optional, copies `mobile` + `desktop`
verbatim (sanitized per §5), and stamps `received_at`.

### 6.1 Enriched audit path (C17)

When `AuditJobHandler::handle()` receives a webhook with
`result['enrichments']['pagespeed']`, it:

1. Extracts the pagespeed enrichment block.
2. Validates `status === 'complete'`.
3. Sanitizes and writes `_statute_seo_cwv_data` via
   `PageSpeedModule::persist_cwv( $post_id, $pagespeed_block )`.
4. Fires `do_action( 'statute_seo_cwv_data_updated', $post_id )` so
   the editor drawer can refresh its state if open.

This is the coordinated change noted in C17 §9. `AuditJobHandler`
dispatches `statute_seo_audit_enrichments_received` and
`PageSpeedModule` hooks it at priority 10.

If `status` is not `'complete'` (`'timeout'`, `'error'`, `'skipped'`):
- Log at `info` level: "PageSpeed enrichment {status} for post {id}."
- Do **not** overwrite existing meta — a stale result is better than no
  result.
- Do **not** surface an error in the admin UI for a non-critical
  enrichment failure.

### 6.2 On-demand path (C15 direct)

A standalone `pagespeed_analyzed` webhook type is added to
`WebhookReceiver::dispatch()`:

```php
case 'pagespeed_analyzed':
    $handler = new PageSpeedAnalyzedHandler();
    $result  = $handler->handle( $job_type, $payload, $pending_job );
    break;
```

`PageSpeedAnalyzedHandler` follows the same pattern as
`ExternalAuditHandler` (spec 053): validates payload, resolves post,
persists meta, fires `statute_seo_cwv_data_updated`, returns bool.

This path is used when the user clicks "Refresh PageSpeed" from the
editor drawer (§7) without re-running a full audit.

---

## 7. Editor drawer UI

A new "Core Web Vitals" section is added to the SEO editor drawer,
rendered below the existing audit score section.

### 7.1 Connected + data available

```
┌─────────────────────────────────────────────────────────┐
│  Core Web Vitals             Mobile  ·  Analysed 2h ago  │
├─────────────────────────────────────────────────────────┤
│  Performance Score  ██████████░░░░   72 / 100  Needs imp │
├──────────────────────┬──────────────┬───────────────────┤
│  LCP  3.2 s  ⚠ Warn │ CLS  0.08 ✓  │  INP  180 ms  ✓   │
├─────────────────────────────────────────────────────────┤
│  ▸ Top opportunities                                    │
│    • Eliminate render-blocking resources  ~450 ms       │
│    • Serve images in modern formats  ~320 KiB           │
└──────────────────────────────────────────────┤ Refresh ↺│
```

- Score bar uses `--color-success` (90–100), `--color-warning`
  (50–89), `--color-error` (0–49) design tokens (from spec 038).
- Individual metric badges follow the same token mapping.
- "Refresh ↺" button submits `POST /v1/jobs/pagespeed-analyze` via
  `ApiClient` and shows a spinner; re-renders on `statute_seo_cwv_data_updated`
  event.
- "Analysed {n}h ago" timestamp shown in the header. When data is
  > 7 days old, shown as "Analysed 7d ago — may be stale" in
  `--color-warning` and the Refresh button is highlighted.
- The section is collapsible (same disclosure pattern as other drawer
  sections).

### 7.2 Connected, no data yet

```
┌─────────────────────────────────────────────────────────┐
│  Core Web Vitals                                         │
├─────────────────────────────────────────────────────────┤
│  No performance data yet.                               │
│  [Analyse PageSpeed ↺]                                  │
└─────────────────────────────────────────────────────────┘
```

### 7.3 Not connected

```
┌─────────────────────────────────────────────────────────┐
│  Core Web Vitals                                         │
├─────────────────────────────────────────────────────────┤
│  Connect Statute Cloud to analyse Core Web Vitals.      │
│  [Connect →]                                            │
└─────────────────────────────────────────────────────────┘
```

"Connect →" links to `admin.php?page=statute-seo-cloud` (same cloud
connection link used by all cloud-gated drawers).

---

## 8. Site auditor integration

### 8.1 CWV column in the posts table

The site auditor's posts table (spec 005) gains a "CWV" column rendered
as a compact badge:

| Badge | Condition |
|---|---|
| `✓ Good` (green) | All three metrics pass |
| `⚠ Issues` (amber) | One or more metrics in warning |
| `✗ Poor` (red) | One or more metrics failing |
| `—` (grey) | No data |

The column is visible by default but hideable via Screen Options.

### 8.2 Refresh action

A "Refresh PageSpeed" bulk action is added to the site auditor posts
table. It queues individual `pagespeed-analyze` jobs for each selected
post (via `ApiClient::pagespeed_analyze( $url, $post_id )`). A
progress notice counts how many have returned. This is scoped to
single-post submission (N individual C15 jobs, not a batch C17
enrichment), so it does not re-run the on-site audit.

### 8.3 Site-level CWV summary card

A summary card is added to the site auditor overview screen
(above the posts table), showing:

- % of posts with Good CWV (all three pass)
- % with Issues
- % with Poor
- % with No data

Data is computed from stored `_statute_seo_cwv_data` meta across all
audited posts — no API call on render.

---

## 9. Cloud audit job submission changes

`ApiClient::audit( $post_id, $context )` is extended to include
the enrichment request when Cloud is connected:

```php
$body = [
    'post_id'      => $post_id,
    'content_hash' => $content_hash,
    'context'      => $context,
    'enrichments'  => [ 'pagespeed' ],   // Always requested when connected
];
```

This is the only change to the submission method. No UI is needed — the
enrichment is always requested and the plugin handles the case where
it's unavailable (§6.1 non-complete status).

**Backward compat:** When the plugin talks to the WP dev-mock (statute-
connect plugin), the mock's `POST /v1/jobs/audit` handler may not yet
understand `enrichments`. The mock should ignore unknown fields and the
plugin should treat a missing `enrichments` block in the webhook
response as equivalent to `status: 'skipped'`.

---

## 10. New classes

| Class | Location | Purpose |
|---|---|---|
| `PageSpeedModule` | `src/PHP/Modules/PageSpeedModule.php` | Module entry point; hooks `statute_seo_audit_enrichments_received`; registers `PageSpeedAnalyzedHandler` in WebhookReceiver; registers new REST endpoint for on-demand refresh |
| `PageSpeedAnalyzedHandler` | `src/PHP/Cloud/Jobs/PageSpeedAnalyzedHandler.php` | Handles `pagespeed_analyzed` webhook; validates, sanitizes, persists CWV meta |
| `CwvLcpPass` | `src/PHP/Audit/Criteria/CwvLcpPass.php` | LCP audit criterion |
| `CwvClsPass` | `src/PHP/Audit/Criteria/CwvClsPass.php` | CLS audit criterion |
| `CwvInpPass` | `src/PHP/Audit/Criteria/CwvInpPass.php` | INP audit criterion |

`PageSpeedModule` is registered in the plugin's module registry
(alongside `GscModule`, `BrokenLinkModule`, etc.) so it can be
enabled/disabled as a module toggle. When disabled, the drawer section
is hidden and no CWV meta is written.

---

## 11. REST endpoint for on-demand refresh

```
POST /wp-json/statute-seo/v1/posts/{id}/pagespeed-refresh
```

- Requires `statute_seo_edit_post` capability.
- Calls `ApiClient::pagespeed_analyze( get_permalink($id), $id )`.
- Returns `202` with `{ "job_id": "...", "status": "queued" }` on
  success.
- Returns `400 cloud_not_connected` if Cloud is not connected.
- Returns `429` if the C15 rate limit response is forwarded from
  Connect — the body is passed through verbatim:
  `{ code: 'pagespeed_daily_limit_reached', message, retry_after, limit,
  plan }` (C15 §3).

The editor drawer's "Refresh ↺" button calls this endpoint. The site
auditor's bulk refresh uses the same endpoint per-post.

---

## 12. Acceptance criteria

1. Submitting a cloud audit job (when Cloud connected) includes
   `"enrichments": ["pagespeed"]` in the request body.
2. Receiving an `audit_complete` webhook with
   `result.enrichments.pagespeed.status = 'complete'` persists correct
   CWV data to `_statute_seo_cwv_data` on the target post, storing
   **both** `mobile` and `desktop` strategies with field names identical
   to Connect's C15 §4 result (no renames; `diagnostics` excluded per §5).
3. The three CWV criteria (`cwv_lcp_pass`, `cwv_cls_pass`,
   `cwv_inp_pass`) return `pass`, `warning`, or `fail` based on stored
   meta, and `na` when no meta exists.
4. `na` criteria do not alter the overall audit score.
5. The editor drawer renders the CWV section correctly in all three
   states: data available, no data, not connected.
6. Stale data (> 7 days) is visually flagged in the drawer.
7. The `POST /v1/posts/{id}/pagespeed-refresh` endpoint submits a
   `pagespeed-analyze` job to Connect and returns 202.
8. The `pagespeed_analyzed` webhook updates `_statute_seo_cwv_data`
   on the correct post.
9. The site auditor CWV column renders correct badges; bulk refresh
   action queues N individual jobs.
10. When Cloud is disconnected, the drawer section renders the connect
    prompt; no errors, no missing-function fatals.
11. phpcs green; phpunit green; no fatals on WP 6.x / PHP 8.x.

---

## 13. Risk areas

- **C17 not yet implemented.** Until Connect ships C17, audit jobs do
  not return enrichments. The plugin must handle missing `enrichments`
  key in the webhook payload without fatal (treat as `skipped`).
  Implementation can proceed and be tested against the dev-mock with a
  manually crafted webhook fixture.
- **PSI rate limits on site-wide audits.** The site auditor triggers
  one enriched audit per post (on the Action Scheduler queue). For
  sites with many posts this may hit the C15 per-plan daily limit. In
  v1, the SiteAuditEngine respects the existing `posts_per_batch`
  config and does not add any CWV-specific throttling beyond what C15
  enforces server-side.
- **Stale-data UX.** PSI data is valid for 24 hours on Connect's side
  but is persisted indefinitely on the plugin side. The 7-day stale
  flag (§7.1) is a UX heuristic, not a technical expiry. Consider a
  `wp_cron` monthly sweep that deletes `_statute_seo_cwv_data` rows
  older than 30 days to prevent orphaned meta accumulation.
- **Backward compat with dev-mock.** The mock's audit endpoint must
  not choke on the new `enrichments` field. Add a note to the mock
  spec to ignore unknown keys.

---

## 14. Deliverables

- `src/PHP/Modules/PageSpeedModule.php`
- `src/PHP/Cloud/Jobs/PageSpeedAnalyzedHandler.php`
- `src/PHP/Audit/Criteria/CwvLcpPass.php`
- `src/PHP/Audit/Criteria/CwvClsPass.php`
- `src/PHP/Audit/Criteria/CwvInpPass.php`
- Changes to `src/PHP/Cloud/ApiClient.php` — add `enrichments: ['pagespeed']` to `audit()` body.
- Changes to `src/PHP/Cloud/WebhookReceiver.php` — add `pagespeed_analyzed` dispatch case.
- Changes to `src/PHP/Cloud/Jobs/AuditJobHandler.php` — detect and dispatch enrichments.
- Changes to the editor drawer Vue component — add CWV section.
- Changes to the site auditor admin page — add CWV column + summary card + bulk refresh.
- REST route registration for `pagespeed-refresh`.
- PHPUnit: CWV criteria (pass/warning/fail/na), `PageSpeedAnalyzedHandler` (success, error payload, missing post, malformed payload), enrichment dispatch in `AuditJobHandler`, `pagespeed-refresh` endpoint (connected, disconnected, rate-limited).
