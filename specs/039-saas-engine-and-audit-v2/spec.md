# 039 — On-Site Audit Redesign + SaaS Engine Extraction

Two intertwined initiatives shipped together as part of the 1.0.0 release:

1. **On-Site Audit Redesign** — Replace `AuditService` and `SiteAuditService`
   to fix the crude scoring, add modern SEO criteria, support non-English
   content, and meet a performance target on large sites (10K posts in
   under 10 minutes with incremental re-audit).
2. **SaaS Engine Extraction** — Remove the embedded AI/OpenAI integration from
   the plugin. AI content optimization, AI-driven audit scoring, external audit
   aggregation (Ahrefs/SEMrush/Moz), and keyword research move to a **hosted
   SaaS backend** ("Statute Cloud") that the plugin talks to over OAuth-authed
   REST with async webhook callbacks. The on-site audit continues to run
   100% locally — Statute Cloud is an optional upgrade that unlocks AI-only
   features.

These ship as **two separate WordPress plugins**:

- **`statute-seo`** (free, distributed on wp.org) — redesigned on-site audit,
  meta editing, sitemap, schema, redirections, 404 monitor, instant indexing,
  Local SEO module, plus a bundled **Statute Cloud Connector** that any user
  can connect to unlock AI features (free credits at signup).
- **`statute-seo-pro`** (paid) — adds **external audit aggregation**
  (Ahrefs/SEMrush/Moz) routed through Statute Cloud. Pro is intentionally
  narrow at 1.0.0; the free plugin + cloud credits covers most users.

The connector code lives in **one place only — inside the free plugin**.
Pro declares `Requires Plugins: statute-seo` so the free plugin is always
loaded before pro, and pro's code simply `use`s the `StatuteSeo\Cloud\`
classes that free exposes. No bundling into pro, no single-source autoload
gymnastics, no class-redeclaration risk.

---

## Decisions (locked with user)

| Decision | Value |
|---|---|
| Free distribution | wp.org repository |
| Pro distribution | Paid, sold via your site |
| Connector packaging | Lives in free plugin only. Pro `Requires Plugins: statute-seo` and uses free's classes directly — no bundling, no autoload coordination. |
| Pro v1 scope | Only external audit aggregation (Ahrefs/SEMrush/Moz) |
| Free w/ cloud credits | Can use AI bulk optimize, AI content gen, AI audit, keyword research |
| Engine v1 capabilities | AI content optimization, AI audit scoring, external audit aggregation, keyword research / bulk content gen |
| Authentication | OAuth 2.0 account connection (no copy-paste API keys) |
| Free behavior without cloud | Fully functional offline — sitemap, meta, on-site audit, schema, redirections, 404 monitor, instant indexing, Local SEO all work standalone |
| Disconnected UX | AI buttons visible but disabled, tooltip explains "Connect Statute Cloud to use this" |
| BYOK removal | **Hard cutover** — `OPENAI_API_KEY` env, `STATUTE_SEO_OPENAI_KEY` constant, and `api.openai_api_key` setting all removed before 1.0.0 ships. No dual codepath. |
| Shared connector state | Single `wp_option` (`statute_seo_cloud_account`) holds account_id, email, plan, encrypted access_token, encrypted refresh_token, encrypted webhook_secret, token_expires_at. **NOT credits — cloud is the source of truth.** |
| Credit enforcement | Cloud-side only. Plugin never caches `credit_balance`. AI calls succeed if cloud accepts (cloud debits + responds 200/2xx); fail with 402/403 if insufficient. Plugin surfaces the cloud error verbatim. |
| On-site audit scoring | Per-criterion severity-weighted (pass=1.0, warning=0.5, fail=0.0, info excluded). Weights filterable. |
| New audit criteria | Schema/JSON-LD validity, canonical/robots/hreflang/OG sanity, image weight + per-image alt, broken internal links + orphaned content |
| Multilingual heuristics | Per-locale word lists (en/es/fr/de/pt/it) with English fallback; unsupported locales mark these criteria as `info` (excluded from score) |
| Site audit performance target | 10K posts in under 10 min, incremental re-audit (only posts with `post_modified > last_audit`) |
| Cloud API transport | REST + async jobs with webhook callback to WP |
| Webhook authentication | HMAC-SHA256 signature with per-site secret; secret rotates on every OAuth token refresh; replay protection via nonce + timestamp |
| Cloud privacy | Post content sent per-call only; zero retention beyond response; no training on user data |
| API versioning | `Statute-API-Version: 1` request header; cloud responds with same header; cloud maintains last 2 major versions |
| Cloud outage behavior | Fail-closed for AI actions with explicit error in UI ("Statute Cloud unreachable — retry in 5 min"). Local features keep working. |
| Multisite | Out of scope for 1.0.0 |
| White-label / reseller | Out of scope for 1.0.0 |
| Self-host backend | Out of scope for 1.0.0 — Statute Cloud is hosted-only |
| Plugin version | `1.0.0` (this work lands in the pre-release 1.0.0 development branch) |
| Cloud API version | `v1` (URL path + `Statute-API-Version: 1` header) |
| Version for `@since` | `1.0.0` |

---

## Goals

1. The on-site audit is **honest, useful, and at parity with the best free
   SEO plugins** (RankMath, SureRank, Yoast). Weighted scoring matches the
   real severity of each issue, modern signals (schema validity, canonical,
   image weight, broken links) are checked, Yoast-style readability
   heuristics (transition words, Flesch, passive voice) are included, and
   non-English content isn't penalized for missing English power words.
   No user should need to install another free SEO plugin alongside this
   one for a fuller audit.
2. The site-wide audit **scales to 10K-post sites** with incremental re-audit
   so day-to-day re-runs are fast (only changed posts re-process).
3. AI features are **off the WP server entirely**. No `OPENAI_API_KEY` lives
   in `wp_options`, no LLM calls originate from the WP instance. Statute
   Cloud is the only path for AI optimization, AI audit, keyword research,
   and bulk generation.
4. The free plugin is **wp.org-compliant**: works fully offline; cloud is
   opt-in with clear consent screen and privacy disclosure; no required
   phone-home behavior; no hidden tracking.
5. The free plugin + Statute Cloud credits gives most users a complete AI
   SEO experience. Pro is a small upsell for the 5% of users who want
   Ahrefs/SEMrush/Moz data inside the same dashboard.
6. The connector code lives in **exactly one place** (free plugin). Pro
   depends on free via `Requires Plugins: statute-seo` and consumes the
   same `StatuteSeo\Cloud\` classes directly. No bundling, no
   class-redeclaration risk, no version drift.

---

## Non-Goals

- **Complete refactor. No backwards compatibility of any kind.** Every
  local AI engine/service file is deleted outright — no shims, no aliases,
  no deprecated wrappers, no parallel codepaths. Plugin has no public
  release yet, so there are no users to migrate. Existing dev/test
  installs are wiped at upgrade the same way spec 038 (rebrand) treats
  orphaned `seo_maestro_*` rows: ignored, then deleted.

  Files deleted in full:
  - `src/PHP/Services/OpenAIService.php`
  - `src/PHP/Services/AiAuditMapper.php`
  - `src/PHP/Services/AuditService.php` (replaced by `Audit/AuditEngine.php`)
  - `src/PHP/Services/SiteAuditService.php` (replaced by `Audit/SiteAuditEngine.php`)
  - `src/PHP/Services/Audit/AuditClientInterface.php`
  - `src/PHP/Services/Audit/AuditServiceFactory.php`
  - `src/PHP/Services/Audit/AhrefsClient.php`
  - `src/PHP/Services/Audit/SemrushClient.php`
  - `src/PHP/Services/Audit/MozClient.php`
  - `src/PHP/Services/Audit/RateLimiter.php`
  - `src/PHP/Services/Audit/ResultNormalizer.php`
  - `src/PHP/Jobs/OptimizeContentJob.php`
  - The `POST /statute-seo/v1/posts/{id}/ai-audit` REST route registration
    and `ContentController::receive_ai_audit()` + `check_ai_audit_permission()`
    methods.

  Constants, env vars, and settings deleted:
  - `OPENAI_API_KEY` env var lookup (`getenv()` call removed).
  - `STATUTE_SEO_OPENAI_KEY` PHP constant lookup removed.
  - `api.openai_api_key`, `api.openai_model`, `api.rate_limit`,
    `api.ahrefs_api_key`, `api.semrush_api_key`, `api.moz_api_key`,
    `audit.audit_service` settings-schema entries removed.
  - `statute_seo_openai_key_encrypted` option deleted on activation.

  Pro plugin does NOT reimplement the deleted vendor clients. Statute
  Cloud calls vendor APIs server-side and returns already-normalized
  results to the plugin. There is no `ResultNormalizer` in pro.
- **No multisite/network admin support** in 1.0.0. Plugin will be flagged as
  single-site only via `Network: false`.
- **No white-label, agency reseller, or sub-account hierarchy** in 1.0.0.
- **No self-host option** for Statute Cloud. It's hosted-only.
- **No Local SEO module redesign** — spec 031 stays as-is; this spec does
  not touch the LocalBusiness schema work.
- **No code reuse from spec 014.** The Ahrefs/SEMrush/Moz integration in
  the pro plugin is built fresh on top of Statute Cloud — no clients,
  no normalizer, no rate-limiter carried over. Spec 014 is effectively
  superseded by this one.
- **The post-meta keys `_statute_seo_title`, `_statute_seo_meta_description`,
  `_statute_seo_focus_keywords`, etc. stay unchanged.** Only
  `_statute_seo_audit_data` is rewritten to the shape in section 1.7;
  pre-existing rows are deleted by the cleanup routine.

---

## Architecture

### Current state (today)

```
statute-seo/  (single plugin)
├── src/PHP/Services/
│   ├── AuditService.php         ← on-site per-post audit (4 sections)
│   ├── SiteAuditService.php     ← on-site site-wide crawl (uses AuditService)
│   ├── OpenAIService.php        ← BYOK, calls OpenAI directly, key in wp_options
│   ├── AiAuditMapper.php        ← maps webhook AI audit JSON → audit criteria
│   └── Audit/                   ← external clients (Ahrefs/SEMrush/Moz, partly built)
│       ├── AuditServiceFactory.php
│       ├── AuditClientInterface.php
│       ├── AhrefsClient.php
│       ├── SemrushClient.php
│       └── MozClient.php
└── src/PHP/REST/ContentController.php
    └── POST /statute-seo/v1/posts/{id}/ai-audit  ← un-authed webhook (filter-gated)
```

### Target state (1.0.0)

Three components:

```
Statute Cloud  (hosted SaaS, your infra — out of scope for this spec)
├── /v1/jobs/audit         ← POST: enqueue AI audit job
├── /v1/jobs/optimize      ← POST: enqueue content optimization
├── /v1/jobs/bulk-optimize ← POST: enqueue bulk job
├── /v1/jobs/keyword-research
├── /v1/external/ahrefs    ← proxied external audit
├── /v1/external/semrush
├── /v1/external/moz
├── /oauth/authorize        ← OAuth 2.0 authorization endpoint
├── /oauth/token            ← OAuth 2.0 token endpoint
├── /oauth/revoke
├── /v1/account             ← GET: account info, plan, credit balance
└── (callbacks → POST {site_url}/wp-json/statute-seo/v1/cloud-callback/{job_id})

statute-seo (free plugin, wp.org)
├── src/PHP/
│   ├── Audit/                  ← NEW (entire dir built fresh; old Services/AuditService gone)
│   │   ├── AuditEngine.php           ← per-post audit entry point, weighted scoring
│   │   ├── SiteAuditEngine.php       ← site-wide crawl, incremental
│   │   ├── ScoreCalculator.php       ← weighted scoring math
│   │   ├── Criteria/                 ← one class per criterion
│   │   │   ├── CriterionInterface.php
│   │   │   ├── FocusKeywordInTitle.php
│   │   │   ├── SchemaValidJsonLd.php
│   │   │   ├── CanonicalSanity.php
│   │   │   ├── ImageWeightAndAlt.php
│   │   │   ├── BrokenInternalLinks.php
│   │   │   └── … (one per criterion in section 1.2)
│   │   └── Locale/
│   │       ├── PowerWords.php        ← per-locale lists
│   │       ├── SentimentWords.php
│   │       └── TocDetector.php
│   └── Cloud/                  ← NEW (built fresh; bundled into pro too)
│       ├── Connector.php            ← entry point, version-gated autoload
│       ├── OAuthClient.php          ← OAuth 2.0 with PKCE
│       ├── ApiClient.php            ← REST calls with version header, async-job return
│       ├── WebhookReceiver.php      ← HMAC-verified callback endpoint
│       ├── CredentialStore.php      ← reads/writes statute_seo_cloud_account option
│       ├── Account.php              ← account model (plan, credits, scopes)
│       └── Jobs/                    ← AS handlers for webhook payloads
│           ├── AuditJobHandler.php      ← receives AI audit result, writes meta
│           ├── OptimizeJobHandler.php   ← receives optimize result, writes meta
│           ├── BulkOptimizeHandler.php
│           └── KeywordResearchHandler.php

statute-seo-pro (paid plugin)
├── src/PHP/
│   └── ExternalAudit/          ← NEW (built fresh; no code reused from spec 014)
│       ├── Aggregator.php           ← uses StatuteSeo\Cloud\ApiClient from free
│       └── SourceSelector.php       ← UI-bound dropdown wiring
└── (no Cloud/ directory — pro consumes free's Cloud namespace directly via Requires Plugins: statute-seo)
```

**Deleted from the free plugin in this refactor** (full list, no aliases left behind):

- `src/PHP/Services/OpenAIService.php`
- `src/PHP/Services/AiAuditMapper.php`
- `src/PHP/Services/AuditService.php`
- `src/PHP/Services/SiteAuditService.php`
- `src/PHP/Services/Audit/` (entire directory: `AhrefsClient`, `SemrushClient`, `MozClient`, `AuditClientInterface`, `AuditServiceFactory`, `RateLimiter`, `ResultNormalizer`)
- `src/PHP/Jobs/OptimizeContentJob.php`
- `ContentController::receive_ai_audit()` and `check_ai_audit_permission()` methods plus the `/posts/{id}/ai-audit` route registration.
- All Vue components that read the deleted REST endpoints or the legacy audit-meta shape, updated in the same PR.

### Connector ownership and access from pro

The connector lives **only in the free plugin** at `src/PHP/Cloud/`. There
is no bundled copy in pro and no autoload coordination logic.

The pro plugin declares `Requires Plugins: statute-seo` in its plugin
header. WordPress 6.5+ enforces this — pro cannot be activated without
free being active and loaded first. Pro's own classes therefore consume
the same `StatuteSeo\Cloud\ApiClient`, `StatuteSeo\Cloud\Account`, etc.
that free declares.

Pro should defensively check on its own `plugins_loaded` (priority `>=10`)
that the expected free classes exist (`class_exists( ApiClient::class )`);
if not, it shows an admin notice and bails. This guards against unusual
load orders or future WP versions where the `Requires Plugins` header
isn't enforced.

### Shared connector state

A single `wp_option` named `statute_seo_cloud_account` holds:

```php
[
    'connected'        => true,
    'account_id'       => 'acc_xxx',
    'email'            => 'user@example.com',
    'plan'             => 'free',          // free | starter | pro
    'access_token'     => '...',           // encrypted via Encryption::encrypt()
    'refresh_token'    => '...',           // encrypted
    'token_expires_at' => 1740000000,
    'webhook_secret'   => '...',           // HMAC signing secret, encrypted
    'api_version'      => 1,
]
```

**Credit balance is intentionally absent.** The cloud is the source of
truth for credits. Caching it locally creates drift bugs (cancellations,
refunds, multi-site spend, admin adjustments) and a false confidence
about whether a call will succeed. The plugin makes the API call; cloud
debits and returns 200 if credits exist or 402/403 if not. The connector
surfaces the cloud's error to the user with a link to top up.

The `Settings → Statute Cloud` panel calls `ApiClient::get_account()` on
render to display the live balance — no caching. One extra HTTP call on
settings page load is acceptable.

`CredentialStore` is the only class that reads/writes this option.

---

## Phase 1: On-Site Audit Redesign

### 1.1 New scoring model

Each criterion has:

- `id` (e.g., `focus_keyword_in_title`)
- `section` (`basic_seo` | `additional` | `title_readability` | `content_readability` | `technical` | `media` | `links`)
- `weight` (1–10, default 5, filterable per criterion)
- `status` (`pass` | `warning` | `fail` | `info` | `na`)
- `message` (human text)

Score formula:

```
status_factor = { pass: 1.0, warning: 0.5, fail: 0.0 }
score = round(
    sum(weight * status_factor) over { criteria where status in [pass, warning, fail] }
    / sum(weight) over { same criteria }
    * 100
)
```

`info` and `na` criteria are excluded from both numerator and denominator,
so they neither help nor hurt the score (used for "set a focus keyword" hints
and locale-unsupported criteria).

### 1.2 Default criterion weights

| Criterion | Weight | Section |
|---|---|---|
| `focus_keyword_in_title` | 10 | basic_seo |
| `focus_keyword_in_meta_description` | 8 | basic_seo |
| `focus_keyword_in_url` | 7 | basic_seo |
| `focus_keyword_beginning_content` | 6 | basic_seo |
| `focus_keyword_in_content` | 8 | basic_seo |
| `content_min_600_words` | 6 | basic_seo |
| `meta_description_length` | 7 | basic_seo |
| `seo_title_length` | 7 | basic_seo |
| `focus_keyword_in_subheadings` | 5 | additional |
| `image_alt_focus_keyword` | 4 | additional |
| `keyword_density` | 6 | additional |
| `url_length` | 4 | additional |
| `external_links` | 4 | additional |
| `internal_links` | 5 | additional |
| `focus_keyword_beginning_title` | 6 | title_readability |
| `title_sentiment` | 2 | title_readability |
| `title_power_word` | 2 | title_readability |
| `title_contains_number` | 2 | title_readability |
| `short_paragraphs` | 4 | content_readability |
| `rich_media` | 4 | content_readability |
| `table_of_contents` | 3 | content_readability |
| **NEW: `schema_jsonld_valid`** | 7 | technical |
| **NEW: `canonical_self_referential`** | 6 | technical |
| **NEW: `robots_not_noindex`** | 9 | technical |
| **NEW: `hreflang_valid_or_absent`** | 4 | technical |
| **NEW: `og_image_present`** | 5 | technical |
| **NEW: `twitter_card_present`** | 3 | technical |
| **NEW: `image_weight_under_threshold`** | 4 | media |
| **NEW: `all_images_have_alt`** | 6 | media |
| **NEW: `no_broken_internal_links`** | 8 | links |
| **NEW: `not_orphaned`** | 5 | links |

All weights filterable: `statute_seo/audit/criterion_weights` returns a
`[criterion_id => int]` map merged over defaults.

### 1.3 New criteria detail

#### `schema_jsonld_valid`
- Render the post on a test URL (using `wp_remote_get` against the post permalink
  with a query arg `?statute_seo_audit=1` to bypass page caches via a filter).
- Parse `<script type="application/ld+json">` blocks.
- Validate each is well-formed JSON.
- `pass` if all blocks parse and ≥1 schema block exists.
- `warning` if blocks exist but one is malformed.
- `fail` if no schema output.

#### `canonical_self_referential`
- Extract `<link rel="canonical">` from rendered post HTML.
- `pass` if canonical matches the post's permalink (or differs only by trailing slash / query strip).
- `warning` if canonical points elsewhere but to a known internal URL (intentional consolidation).
- `fail` if canonical is missing or points off-site.

#### `robots_not_noindex`
- Read post-level robots meta from `_statute_seo_robots` and site-level from settings.
- `pass` if final effective robots contains `index, follow`.
- `fail` if `noindex` is set (unless post type explicitly excluded in settings).

#### `hreflang_valid_or_absent`
- If no hreflang tags emitted: `pass` (single-language sites don't need them).
- If hreflang tags emitted: validate language codes (ISO 639-1 / BCP 47).
- `fail` only if invalid codes or unreachable URLs.

#### `og_image_present` / `twitter_card_present`
- Check post's effective Open Graph image (post meta → featured image → site default).
- `pass` if image URL resolves (HEAD request, 200 status).
- `warning` if image is set but >2MB (slow social previews).
- `fail` if no image.

#### `image_weight_under_threshold`
- For each `<img>` in post content, HEAD the `src` URL.
- `pass` if all images are <500KB.
- `warning` if any image is 500KB–1MB.
- `fail` if any image is >1MB.
- Threshold filterable: `statute_seo/audit/image_weight_threshold`.

#### `all_images_have_alt`
- Count `<img>` tags missing `alt=""` or with empty alt.
- `pass` if all images have non-empty alt.
- `warning` if ≤1 image missing alt.
- `fail` if >1 image missing alt.

#### `no_broken_internal_links`
- For each `<a href>` pointing to same domain, HEAD the URL.
- Cache results for 24h via transient.
- `pass` if all internal links return 2xx or 3xx.
- `fail` if any returns 4xx/5xx.

#### `not_orphaned`
- Query: count posts whose content contains a link to this post's permalink.
- `pass` if count ≥1.
- `warning` if count == 0 and post is published >30 days.
- `info` (excluded) for posts <30 days old (new posts often haven't been linked yet).

### 1.3a Parity with RankMath, SureRank, and Yoast (free)

The free plugin's on-site audit must be **at parity with or exceed the free
tiers of RankMath, SureRank, and Yoast**. The user must never feel the need
to install one of those plugins alongside us for a more thorough free audit.

The mapping below is the audit-coverage commitment. Anything in the
"Statute SEO covers" column must be present in the free plugin's on-site
audit (no cloud account required). Where a column shows `+`, this spec
adds the criterion (it wasn't present in the pre-redesign code).

| Competitor check | RankMath | SureRank | Yoast | Statute SEO covers |
|---|---|---|---|---|
| Focus keyword in SEO title | ✓ | ✓ | ✓ | `focus_keyword_in_title` |
| Focus keyword in meta description | ✓ | ✓ | ✓ | `focus_keyword_in_meta_description` |
| Focus keyword in URL/slug | ✓ | ✓ | ✓ | `focus_keyword_in_url` |
| Focus keyword in first 10% of content | ✓ | — | ✓ | `focus_keyword_beginning_content` |
| Focus keyword in body content | ✓ | ✓ | ✓ | `focus_keyword_in_content` |
| Content length ≥ 600 words | ✓ | ✓ | ✓ | `content_min_600_words` |
| SEO title length 50–60 chars | ✓ | ✓ | ✓ | `seo_title_length` |
| Meta description length 120–160 chars | ✓ | ✓ | ✓ | `meta_description_length` |
| Focus keyword in subheadings | ✓ | — | ✓ | `focus_keyword_in_subheadings` |
| Focus keyword in image alt | ✓ | — | ✓ | `image_alt_focus_keyword` |
| Keyword density ~1% | ✓ | — | ✓ | `keyword_density` |
| URL length ≤ 60 | ✓ | ✓ | — | `url_length` |
| External links present | ✓ | — | ✓ | `external_links` |
| DoFollow external links present | ✓ | — | — | `dofollow_external_links` |
| Internal links present | ✓ | — | ✓ | `internal_links` |
| Focus keyword set | ✓ | ✓ | ✓ | `focus_keyword_set` |
| Focus keyword near start of title | ✓ | — | ✓ | `focus_keyword_beginning_title` |
| Title contains sentiment word | ✓ | — | — | `title_sentiment` |
| Title contains power word | ✓ | — | — | `title_power_word` |
| Title contains number | ✓ | — | — | `title_contains_number` |
| Short paragraphs | ✓ | — | ✓ | `short_paragraphs` |
| Rich media (images/video) | ✓ | — | ✓ | `rich_media` |
| Table of contents | ✓ | — | — | `table_of_contents` |
| Schema/JSON-LD validity | partial | partial | partial | `schema_jsonld_valid` **+** |
| Canonical sanity | partial | partial | partial | `canonical_self_referential` **+** |
| Robots noindex check | partial | partial | partial | `robots_not_noindex` **+** |
| hreflang validity | — | — | — | `hreflang_valid_or_absent` **+** |
| OG image present | partial | ✓ | partial | `og_image_present` **+** |
| Twitter card present | partial | ✓ | — | `twitter_card_present` **+** |
| Image weight check | — | — | — | `image_weight_under_threshold` **+** |
| All images have alt | partial | — | partial | `all_images_have_alt` **+** |
| Broken internal links | — | — | — | `no_broken_internal_links` **+** |
| Orphaned content | — | — | — | `not_orphaned` **+** |
| Featured image set | — | ✓ | partial | `featured_image_set` **+** |
| Single H1 tag | partial | — | — | `single_h1` **+** |
| Heading hierarchy (no skips) | — | — | partial | `heading_hierarchy` **+** |
| Transition words (Yoast trademark) | — | — | ✓ | `transition_words` **+** |
| Flesch reading ease | — | — | ✓ | `flesch_reading_ease` **+** |
| Passive voice (Yoast trademark) | — | — | ✓ | `passive_voice` **+** |
| Consecutive sentences start with same word | — | — | ✓ | `sentence_start_variety` **+** |
| Sentence length ≤ 20 words | — | — | ✓ | `sentence_length` **+** |
| Subheading distribution (every ~300 words) | — | — | ✓ | `subheading_distribution` **+** |

The five Yoast-trademark readability checks (`transition_words`,
`flesch_reading_ease`, `passive_voice`, `sentence_start_variety`,
`sentence_length`, `subheading_distribution`) close the gap that today
forces serious content writers to install Yoast alongside other SEO
plugins. They run **locally** (no cloud) using locale word lists.

### 1.3b Additional criteria added in this redesign (detail)

#### `seo_title_length`
- Effective SEO title (custom or post title) character count.
- `pass` if 50–60 chars.
- `warning` if 30–49 or 61–70.
- `fail` if <30 or >70.

#### `meta_description_length`
- Effective meta description character count.
- `pass` if 120–160 chars.
- `warning` if 50–119 or 161–200.
- `fail` if <50 or >200, or empty.

#### `featured_image_set`
- Check `has_post_thumbnail()`.
- `pass` if a featured image is set.
- `fail` if no featured image (warning for post types where featured image is not registered).

#### `single_h1`
- Count `<h1>` tags in the rendered content (some themes render the post
  title as `<h1>` outside the content; if so, `<h1>` in content is an
  additional H1, which is bad).
- `pass` if exactly one H1 exists on the rendered page (post title only).
- `fail` if zero or more than one.

#### `heading_hierarchy`
- Parse heading levels in post content.
- `pass` if no level is skipped (H2 → H4 without H3 is a skip).
- `warning` if one skip exists.
- `fail` if multiple skips.

#### `transition_words`
- Yoast-style: percentage of sentences containing a transition word
  (e.g., "however", "therefore", "furthermore"). Per-locale list.
- `pass` if ≥30% of sentences have transition words.
- `warning` if 20–29%.
- `fail` if <20%.
- Locale-unavailable → `na`.

#### `flesch_reading_ease`
- Compute Flesch–Kincaid Reading Ease for English; per-locale formula
  variant (Fernández–Huerta for Spanish, Kandel–Moles for French, etc.)
- `pass` if score ≥60 (plain English).
- `warning` if 30–59.
- `fail` if <30 (very hard to read).
- Locale-unavailable → `na`.

#### `passive_voice`
- Per-locale heuristic: detect passive constructions (English: forms of
  "to be" + past participle; "by [agent]" patterns; etc.).
- `pass` if ≤10% of sentences are passive.
- `warning` if 10–25%.
- `fail` if >25%.
- Locale-unavailable → `na`.

#### `sentence_start_variety`
- No more than 2 consecutive sentences start with the same word.
- `pass` if no group of 3+ found.
- `warning` if exactly one group of 3.
- `fail` if any group of 4+ or multiple groups of 3.

#### `sentence_length`
- Percentage of sentences with >20 words.
- `pass` if ≤25% over the threshold.
- `warning` if 25–35%.
- `fail` if >35%.

#### `subheading_distribution`
- Every ~300 words should have a subheading.
- `pass` if no run of 300+ words without a subheading.
- `warning` if one run of 300–500 words without subheading.
- `fail` if any run of 500+ words, or multiple runs of 300+.

These nine criteria are added to the weight table in section 1.2 with
the following defaults (also filterable):

| Criterion | Weight | Section |
|---|---|---|
| `seo_title_length` | 7 | basic_seo |
| `meta_description_length` | 7 | basic_seo |
| `featured_image_set` | 4 | media |
| `single_h1` | 6 | technical |
| `heading_hierarchy` | 4 | technical |
| `transition_words` | 3 | content_readability |
| `flesch_reading_ease` | 4 | content_readability |
| `passive_voice` | 3 | content_readability |
| `sentence_start_variety` | 2 | content_readability |
| `sentence_length` | 3 | content_readability |
| `subheading_distribution` | 3 | content_readability |

### 1.4 Multilingual handling

- Default locale word lists in `src/PHP/Audit/Locale/`:
  - `PowerWords/{en,es,fr,de,pt,it}.php`
  - `SentimentWords/{en,es,fr,de,pt,it}.php`
  - `TransitionWords/{en,es,fr,de,pt,it}.php`
  - `PassiveVoicePatterns/{en,es,fr,de,pt,it}.php`
- `TocDetector` uses locale-aware regex (English "Table of Contents", Spanish "Tabla de Contenidos", etc.).
- `FleschCalculator` has per-locale formula variants:
  - `en` → Flesch–Kincaid Reading Ease
  - `es` → Fernández–Huerta
  - `fr` → Kandel–Moles
  - `de` → Wiener Sachtextformel
  - others → fallback to English formula, criterion marked `info`
- When `get_locale()` is none of the above, the relevant criteria
  (`title_sentiment`, `title_power_word`, `table_of_contents`,
  `transition_words`, `flesch_reading_ease`, `passive_voice`) return
  `status: na` with message "Heuristic not available for {locale}". They
  are excluded from scoring.
- Filterable: `statute_seo/audit/power_words/{locale}`,
  `statute_seo/audit/transition_words/{locale}`, etc.

### 1.5 SiteAuditEngine — incremental re-audit

New behavior compared to today's `SiteAuditService`:

- Add `last_audit_at` timestamp to each post's `_statute_seo_audit_data` meta.
- On crawl start:
  - Default mode: select posts where `post_modified > last_audit_at` OR no audit data exists.
  - "Force full re-audit" button: select all posts (current behavior).
- Adaptive batch size: start at 20, increase if wp-cron is keeping up,
  decrease if any batch exceeds 30s.
- Streaming progress: REST endpoint `/site-audit/stream` returns Server-Sent
  Events so frontend sees results trickle in without polling.

### 1.6 Performance target

- **10K posts, full re-audit, in <10 minutes** on a t3.medium-class host.
- **10K posts, incremental re-audit with ~5% changed, in <1 minute.**
- Verification: spin up a Playground instance, seed 10K posts via WP-CLI,
  run audit, record duration. Documented in `tests/perf/site-audit-bench.md`.

### 1.7 Data shape

`_statute_seo_audit_data` meta — clean shape, no legacy keys:

```php
[
    'score'           => 78,           // 0–100 weighted score
    'criteria'        => [ /* section => list of criteria */ ],
    'audited_at'      => 1740000000,
    'engine_version'  => '1.0.0',
    'score_breakdown' => [
        'by_section'     => [ 'basic_seo' => 85, 'technical' => 60, /* ... */ ],
        'total_weight'   => 142,
        'earned_weight'  => 110.5,
    ],
]
```

Vue admin pages, REST controllers, and any other readers are updated to
match this exact shape in the same PR. There are no fallback paths for
the old shape — pre-existing meta rows in dev installs are overwritten
on first re-audit. A one-shot delete of all `_statute_seo_audit_data`
rows is part of the cleanup routine to guarantee no stale shape leaks
into the new engine.

---

## Phase 2: SaaS Engine Extraction (Statute Cloud Connector)

### 2.1 OAuth 2.0 flow (Authorization Code with PKCE)

1. Admin clicks "Connect Statute Cloud" in plugin settings.
2. Plugin generates `code_verifier` and `code_challenge` (PKCE).
3. Browser redirects to `https://connect.statuteseo.com/oauth/authorize?
   response_type=code&client_id=statute-wp&redirect_uri=https://{wp-site}/wp-admin/admin.php?page=statute-seo&statute_cloud_oauth=1&code_challenge={...}&code_challenge_method=S256&state={nonce}`.
4. User logs in / signs up at connect.statuteseo.com.
5. Cloud redirects back to WP with `?code=...&state=...`.
6. Plugin POSTs to `/oauth/token` with `code` + `code_verifier`, receives:
   - `access_token` (24h TTL)
   - `refresh_token` (90d TTL)
   - `webhook_secret` (HMAC signing key)
   - `account_id`, `email`, `plan`
7. All stored in `statute_seo_cloud_account` option; tokens + webhook_secret
   are encrypted. `credit_balance` is NOT stored — cloud is the authority.
8. On token expiry, `ApiClient` auto-refreshes using `refresh_token`.
9. Token refresh **also rotates the `webhook_secret`** (cloud sends both new
   `access_token` and new `webhook_secret`). Old secret stays valid for 5
   minutes to handle in-flight callbacks.

**Why PKCE instead of confidential-client OAuth:** WP plugins can't keep a
`client_secret` secret (anyone can extract it from the plugin zip). PKCE
removes the need for a client secret entirely.

### 2.2 API client surface

```php
namespace StatuteSeo\Cloud;

final class ApiClient {
    public function audit_post(int $post_id, array $context): JobReceipt;
    public function optimize_post(int $post_id, array $context): JobReceipt;
    public function bulk_optimize(array $post_ids, array $options): JobReceipt;
    public function keyword_research(string $seed, array $options): JobReceipt;
    public function external_audit(string $service, array $params): JobReceipt; // pro
    public function get_job(string $job_id): JobStatus;
    public function get_account(): Account;
}

final class JobReceipt {
    public string $job_id;
    public string $status; // queued | processing | done | failed
    public ?int $eta_seconds;
}
```

All POSTs are async — they return a `JobReceipt` immediately and the cloud
calls back when done. No 30-second-blocking calls.

### 2.3 Webhook receiver

Endpoint: `POST /wp-json/statute-seo/v1/cloud-callback/{job_id}`

**Replaces** the existing un-authed `/posts/{id}/ai-audit` endpoint.

Authentication:

```
X-Statute-Signature: sha256=hex(hmac_sha256(webhook_secret, "{timestamp}.{body}"))
X-Statute-Timestamp: 1740000000
X-Statute-Nonce: 0a1b2c3d4e5f...
```

`WebhookReceiver` validates:

1. `timestamp` is within ±5 minutes of `time()` (replay protection).
2. `nonce` has not been seen in the last 10 minutes (transient cache).
3. HMAC signature matches one of:
   - Current `webhook_secret`
   - Previous `webhook_secret` (only valid for 5 min post-rotation)
4. `job_id` matches a job receipt the plugin has stored (`_statute_seo_pending_jobs` option).

Once validated, payload is dispatched to the appropriate job handler
(`OptimizeJobHandler`, `AuditJobHandler`, etc.) which updates post meta
and broadcasts via the existing `RealtimeService` so the open editor
sidebar updates live.

### 2.4 API versioning

Every request includes `Statute-API-Version: 1`. Cloud responds with the
same header confirming which version it handled the call under. If the
cloud only supports a newer major version, it responds 426 Upgrade Required;
the connector surfaces an "Update Statute SEO" notice in WP admin.

Cloud maintains **last 2 major versions** (e.g., v1 + v2). When v3 ships,
v1 is sunset with 90-day deprecation notice.

### 2.5 Cloud unreachable behavior

`ApiClient` failures (network error, 5xx, 4xx auth):

1. Mark cloud as "unreachable" in a 5-minute transient.
2. AI buttons in editor show error icon with tooltip:
   "Statute Cloud unreachable — retry in {N}m. Check status at status.statuteseo.com."
3. On-site audit, sitemap, meta editing, schema output, redirections, 404
   monitor, instant indexing, Local SEO module — **all continue to work
   normally**.
4. Failed AI calls are **not** queued for retry. User must retry manually
   from the UI. This is intentional — silent retry of LLM calls can burn
   credits unpredictably.

### 2.6 Disconnected UX

When `statute_seo_cloud_account.connected !== true`:

- AI buttons in editor sidebar render but with `disabled` attribute.
- Hovering shows tooltip: "Connect Statute Cloud to use this feature.
  Free 100 credits at signup → [Connect]".
- Tooltip's [Connect] link triggers the OAuth flow.
- Settings page surfaces a single banner: "AI features require a Statute
  Cloud account. [Connect Statute Cloud — free credits at signup]".

### 2.7 Privacy contract

Disclosed in `readme.txt`, plugin settings page, and OAuth consent screen:

- When you use AI features, the post's title, excerpt, and content are
  sent to Statute Cloud.
- Statute Cloud processes the request and returns the result.
- **Input and output are deleted from Statute Cloud within 24 hours.**
- Your content is never used to train AI models.
- Statute Cloud is operated by [your company] in [region]; see Privacy
  Policy at connect.statuteseo.com/privacy.
- You can disconnect at any time from Plugin Settings → Statute Cloud.
- On disconnect, the plugin revokes the OAuth token, but Statute Cloud
  retains your account record + billing history per its privacy policy.

---

## Phase 3: Pro Plugin (statute-seo-pro)

### 3.1 Scope

The pro plugin adds **one user-facing feature**: external audit aggregation
(Ahrefs, SEMrush, Moz) inside the Site Auditor screen.

It does **not** bundle the connector. The free plugin owns
`StatuteSeo\Cloud\`; pro's `ExternalAudit\Aggregator` uses it directly
via `Requires Plugins: statute-seo` dependency enforcement.

### 3.2 External audit selector

In the Site Auditor page (when pro is active):

- "Audit source" dropdown: Built-in (default) | Ahrefs | SEMrush | Moz.
- Selecting an external source triggers `ApiClient::external_audit('ahrefs', $params)` etc.
- Cloud proxies to the third-party service using **the cloud's API keys**
  (user never enters their own Ahrefs/SEMrush/Moz key).
- Credit cost for external calls is higher than AI calls (passed through
  from Statute Cloud's third-party costs).
- Results normalized to the same shape as built-in audit by `ResultNormalizer`.

### 3.3 What moves from free to pro

**Nothing.** Every file in `src/PHP/Services/Audit/` is deleted from the
free plugin (see Non-Goals). The pro plugin does **not** reimplement any
of them. Statute Cloud is the only place that talks to Ahrefs/SEMrush/Moz;
it owns the API keys, rate limiting, and result normalization. The pro
plugin only sends `ApiClient::external_audit('ahrefs', $params)` and
renders the response.

### 3.4 Pro license validation

Pro plugin checks license server-side via cloud:

- On activation, GET `/v1/account` with current access token.
- Plan must be `pro`. If `free` or `starter`, pro features show a banner:
  "Upgrade to Pro at connect.statuteseo.com/upgrade".
- Plan cached for 1 hour; refreshed automatically.

---

## Phase 4: Pre-1.0.0 Cleanup

There is **no public v1 release**, so this is not a user-facing migration —
it's a cleanup of code, options, and settings that exist in dev/test
installs of the in-flight 1.0.0 branch. Following spec 038's pattern,
orphaned rows in `wp_options` are deleted on upgrade with no preservation.

### 4.1 What's removed

| Removed | Replacement |
|---|---|
| `getenv('OPENAI_API_KEY')` lookup | Statute Cloud |
| `STATUTE_SEO_OPENAI_KEY` constant | Statute Cloud |
| `api.openai_api_key` settings field | Statute Cloud OAuth |
| `api.openai_model` settings field | Statute Cloud (model selection cloud-side) |
| `api.rate_limit` settings field | Statute Cloud rate limits |
| `statute_seo_openai_key_encrypted` option | Deleted in upgrade routine |
| `Services\OpenAIService` class | `Cloud\ApiClient::optimize_post()` |
| `Services\AiAuditMapper` class | Moved into `Cloud\Jobs\AuditJobHandler` |
| `POST /posts/{id}/ai-audit` REST route | `POST /cloud-callback/{job_id}` (auth'd) |
| `Services\Audit\*` (Ahrefs/SEMrush/Moz clients) | Removed from free; pro proxies via cloud |
| `audit.audit_service` setting field | Pro plugin's source dropdown |

### 4.2 Cleanup routine

`Activate::cleanup_legacy_ai_options()` runs on plugin activation.
Idempotent — safe to re-run.

1. Delete `statute_seo_openai_key_encrypted` option.
2. Strip `api.openai_api_key`, `api.openai_model`, `api.rate_limit`,
   `api.ahrefs_api_key`, `api.semrush_api_key`, `api.moz_api_key`,
   `audit.audit_service` from the settings option if present.
3. Cancel any pending Action Scheduler actions for the removed
   `OptimizeContentJob` handler.
4. Delete all `_statute_seo_audit_data` post-meta rows (force re-audit
   with the new engine; eliminates stale shape).
5. No admin notice — there are no public users to notify.

### 4.3 Editor / UI

- Editor sidebar: remove "AI Optimize" button when disconnected (replaced
  by "Connect Statute Cloud" CTA in the sidebar header).
- Settings → API tab: remove all OpenAI/Ahrefs/SEMrush/Moz key fields.
  Add a single "Statute Cloud" panel:
  - If disconnected: "Connect Statute Cloud" button.
  - If connected: account email, plan, credit balance, "Disconnect" link.

### 4.4 Existing audit data (dev/test installs)

- All pre-redesign `_statute_seo_audit_data` rows are **deleted** by the
  cleanup routine (step 4 above).
- The plugin shows "Not yet audited" for every post until re-audit runs.
- No bulk re-audit job — re-audit happens organically as users open posts
  or run the site auditor.

---

## Security

### Tokens at rest

- `access_token`, `refresh_token`, `webhook_secret` all stored encrypted
  via existing `Utils\Encryption` (uses `wp-config.php` `AUTH_KEY` salt).
- Never returned in REST responses. The `/v1/account` REST endpoint (admin-only)
  returns plan + balance + connection state, never the tokens.

### Salt rotation forces re-auth

If an admin rotates WP salts (`AUTH_KEY` changes), encrypted tokens
become unreadable. The connector detects this on the next API call:

- `CredentialStore::get_access_token()` attempts to decrypt; on failure
  (PHP `openssl_decrypt` returns false), it clears the
  `statute_seo_cloud_account` option entirely.
- The plugin re-enters the disconnected state — AI buttons disabled,
  banner reads "Statute Cloud connection was reset (WP salts rotated).
  [Reconnect]".
- No silent failures, no broken AI calls. User reconnects via the
  standard OAuth flow.

### OAuth state CSRF

`state` parameter is a 32-byte random hex, stored in a 10-minute transient
and checked on the redirect back. Mismatch aborts with explicit error.

### Webhook replay

`X-Statute-Nonce` stored in a 10-minute transient. Repeated nonce within
window → 409 Conflict, signature not even validated.

### Webhook signature

HMAC-SHA256 over `{timestamp}.{raw_body}`. Constant-time comparison via
`hash_equals()`.

### Capability checks

- OAuth connect flow: `manage_options` only.
- Disconnect: `manage_options` only.
- `/v1/account` GET: `manage_options` only.
- `/v1/cloud-callback/{job_id}`: `permission_callback` returns true only if
  **both** conditions hold:
  1. `statute_seo_cloud_account` option exists with `connected => true`
     (no connected account → endpoint refuses all calls, no signature check
     even attempted).
  2. HMAC-SHA256 signature, timestamp window (±5 min), and nonce replay
     check all pass against the stored `webhook_secret`.
  A logged-in WP user is **not** required (the cloud calls this
  server-to-server with no session). `manage_options` does not apply
  here — the connected-account + HMAC pair is the auth.

---

## Performance

### On-site audit

- New criteria require HTTP HEAD/GET requests (schema validation, canonical
  check, image weight, broken link check). These can be slow.
- Mitigation:
  - All HTTP results cached in a 24-hour site transient keyed by URL.
  - HEAD-only where possible.
  - In bulk crawl, deduplicate URLs across batches (same image referenced
    in 50 posts → 1 HEAD request).
  - 5-second timeout per request; on timeout, criterion returns `info`
    (excluded from score) with message "Could not reach {url} to check".

### Connector

- All ApiClient calls async — no blocking on cloud round-trips.
- Token refresh happens in a single AS job; concurrent requests during
  refresh wait on a transient lock.

---

## Testing

### Phase 1 (on-site audit)

- Unit tests per criterion class in `tests/unit/Audit/Criteria/*Test.php`.
- ScoreCalculator unit tests cover edge cases: all-info, all-fail,
  mixed weights, all-na.
- Integration test: spin up a Playground site, seed 100 posts via fixtures,
  run full audit, assert score per fixture matches expected.
- Performance benchmark: 10K-post Playground site, full audit, must complete
  <10 min; incremental (5% changed) must complete <1 min.

### Phase 2 (connector)

- Unit tests for `OAuthClient` with mocked HTTP.
- Unit tests for `WebhookReceiver` signature verification (positive +
  every failure mode).
- Integration test: connector talks to a local mock cloud (PHP server in
  `tests/mocks/cloud.php`) implementing the full OAuth + job + webhook
  flow.
- Manual test: full OAuth flow against staging cloud.

### Phase 3 (pro)

- Verify the `Requires Plugins: statute-seo` header prevents pro from
  activating when free isn't active (WP shows a dependency notice).
- Verify pro's defensive `class_exists(ApiClient::class)` check fires the
  expected admin notice when free is deactivated while pro is still
  active (edge case where WP didn't enforce the dependency).
- Verify pro's `ExternalAudit\Aggregator` uses the free plugin's
  `ApiClient` instance (via `\ReflectionClass(ApiClient::class)->getFileName()`
  resolving to the `statute-seo/src/PHP/Cloud/` path).

### Cleanup routine

- Test fixture: WP install seeded with the pre-redesign options
  (`statute_seo_openai_key_encrypted`, `api.openai_api_key`, etc.) and
  old-shape audit meta.
- Run `Activate::cleanup_legacy_ai_options()`.
- Assert removed options are gone, audit meta is still readable, no fatal
  errors when loading editor sidebar.
- Re-run the cleanup routine and assert no errors (idempotency).

---

## Implementation Phases

Ordered for incremental shipping. Each phase has a verification gate
before moving on.

### Phase A — On-site audit redesign (no cloud changes)

1. Delete `src/PHP/Services/AuditService.php`,
   `src/PHP/Services/SiteAuditService.php`, the entire
   `src/PHP/Services/Audit/` directory, and `src/PHP/Jobs/RunAuditJob.php`'s
   call sites. Delete the old `tests/Unit/AuditServiceTest.php` and any
   other tests that target the deleted classes — they have no value
   against the new design.
2. Build `src/PHP/Audit/Criteria/` from scratch — one class per criterion
   implementing `CriterionInterface::evaluate(WP_Post $post, Context $ctx): CriterionResult`.
   Each class is small, isolated, and unit-tested independently.
   - Verify: per-criterion PHPUnit tests cover pass/warning/fail/info/na
     for every criterion in section 1.2.
3. Build `ScoreCalculator` with the weighted formula from section 1.1.
   - Verify: unit tests cover all-pass, all-fail, all-info, mixed-weight,
     and zero-criterion edge cases.
4. Build per-locale word lists under `src/PHP/Audit/Locale/` (English +
   ES, FR, DE, PT, IT) and wire `title_sentiment`, `title_power_word`,
   and `table_of_contents` to use `get_locale()`-based lookup with
   `na` fallback for unsupported locales.
   - Verify: Spanish/French/German fixtures score correctly; Japanese
     fixture shows `na` for these three criteria with explanatory message.
5. Build the new technical / media / link criteria classes (section 1.3) —
   schema validity, canonical/robots/hreflang/OG/Twitter sanity, image
   weight + alt, broken internal links, orphaned content.
   - Verify: per-criterion unit tests + integration test against
     fixtures with deliberately broken schema, oversized images, dead
     internal links, and orphan posts.
5a. Build the RankMath/SureRank/Yoast parity criteria (section 1.3a/1.3b)
    — `seo_title_length`, `meta_description_length`, `featured_image_set`,
    `single_h1`, `heading_hierarchy`, plus the six Yoast-style readability
    criteria (`transition_words`, `flesch_reading_ease`, `passive_voice`,
    `sentence_start_variety`, `sentence_length`, `subheading_distribution`).
    - Verify: per-criterion unit tests covering pass/warning/fail thresholds
      from section 1.3b for at least three locales (en/es/de). Non-supported
      locale (e.g., ja) returns `na` for locale-dependent criteria.
    - Verify: install RankMath and SureRank on a Playground site, score
      five reference posts on each plugin, compare against our score on
      the same posts. Our criteria coverage must include every check the
      competitors flag; our score for the same post should not be wildly
      lower (within ±15 points is acceptable; large gaps mean a tuning
      bug).
6. Build `AuditEngine` (per-post entry point) and `SiteAuditEngine`
   (incremental site-wide crawler with adaptive batch size and SSE
   streaming).
   - Verify: seed 10K posts in a Playground instance, run full audit,
     time it (target <10 min). Mutate 5% of posts, re-run, time
     incremental pass (target <1 min).
7. Update all REST controllers and Vue views to the new
   `_statute_seo_audit_data` shape (section 1.7) and the new REST
   response shape. Run `npm run build`; full E2E in Playground.
   - Verify: full PHPUnit suite, phpcs, phpstan, Vue type-check all
     green. Site auditor page renders correctly. Per-post audit drawer
     renders correctly.

**Gate:** Phase A merges into the 1.0.0 development branch. Real-site
testing on a 10K-post staging site confirms the perf target.

### Phase B — Cloud connector (free plugin only)

1. Delete `src/PHP/Services/OpenAIService.php`,
   `src/PHP/Services/AiAuditMapper.php`,
   `src/PHP/Jobs/OptimizeContentJob.php`, the
   `/statute-seo/v1/posts/{id}/ai-audit` REST route registration in
   `ContentController`, and the related methods
   (`receive_ai_audit`, `check_ai_audit_permission`).
   - Verify: phpcs/phpstan clean. No remaining references to deleted
     class names (grep is empty).
2. Build `src/PHP/Cloud/` from scratch per Architecture section 2.
   - Verify: unit tests for `OAuthClient` (PKCE flow with mocked HTTP),
     `CredentialStore` (encryption roundtrip), `WebhookReceiver`
     (positive case + every failure mode: bad signature, stale timestamp,
     replayed nonce, unknown job_id).
3. (Removed — no bundling. Pro depends on free via `Requires Plugins`
   header; no autoload coordination needed.)
4. Wire AI features in the editor sidebar and Vue dashboard to
   `ApiClient` calls. Show disabled state with tooltip when
   disconnected (section 2.6).
   - Verify: end-to-end against staging Statute Cloud: connect via
     OAuth, run AI optimize on a post, see result land via webhook,
     editor sidebar updates live via `RealtimeService`.
5. Cleanup routine `Activate::cleanup_legacy_ai_options()` per
   section 4.2.
   - Verify: dev install seeded with old options + old audit meta;
     run activation; assert all 7 legacy option keys are gone, all
     pre-redesign audit meta rows deleted, idempotent on second run.
6. Privacy disclosure: update `readme.txt`, plugin Settings → Cloud
   panel, and the OAuth consent screen copy.

**Gate:** Phase B merges into 1.0.0. Free credits at signup make this
immediately useful for early users. Statute Cloud must be live with the
job/oauth/webhook endpoints before this gate opens.

### Phase C — Pro plugin

1. Confirm pro plugin (`../statute-seo-pro/`) declares
   `Requires Plugins: statute-seo` in its header so WP enforces free as a
   dependency.
   - Verify: attempting to activate pro without free shows WP's standard
     dependency notice and pro does not activate.
2. Build `src/PHP/ExternalAudit/Aggregator.php` that imports
   `StatuteSeo\Cloud\ApiClient` from the free plugin and calls
   `ApiClient::external_audit('ahrefs'|'semrush'|'moz', $params)`.
3. Add defensive `class_exists( StatuteSeo\Cloud\ApiClient::class )` check
   on pro's `plugins_loaded` (priority `>=10`). If false, show admin notice
   and bail without registering any pro features.
4. Add "Audit source" dropdown to the Site Auditor screen (only visible when
   pro is active and the user is on the pro plan per `Account::get_plan()`).
5. Pro license check on activation — call `ApiClient::get_account()` and
   require `plan === 'pro'`; otherwise display "Upgrade to Pro" banner but
   still allow activation (graceful downgrade so free users who buy pro can
   activate before their account upgrades).

**Gate:** Pro 1.0.0 ships. Statute Cloud must support the
`/v1/external/{service}` endpoints before this gate opens.

---

## Open Questions

All resolved during the spec interview — kept here as a record:

1. ✅ **Cloud hostname:** `connect.statuteseo.com`.
2. ✅ **Free signup credits:** 100.
3. ✅ **WP salt rotation:** force re-OAuth (see Security → "Salt rotation
   forces re-auth").
4. **Webhook IP allowlist (defense-in-depth):** Not required for 1.0.0;
   HMAC signature + connected-account check is sufficient. Revisit if
   abuse patterns emerge.
5. ✅ **Pro feature creep:** Pro stays narrow at 1.0.0 (external audit
   aggregation only). Additional pro features deferred to a later spec.
6. ✅ **`permission_callback` for `/v1/cloud-callback/{job_id}`:** Returns
   true iff (a) `statute_seo_cloud_account.connected === true` AND (b)
   HMAC + timestamp + nonce all validate. `manage_options` does not apply
   — it's a server-to-server callback with no WP user session. See
   Security → Capability checks for the exact rule.
