# 048 — Multilingual Support — Task Breakdown

## Phase 1: Providers & Architecture (Day 1)

- [ ] **T1.1** Create `src/PHP/Multilingual/ProviderInterface.php` (`get_translations`, `get_current_language`).
- [ ] **T1.2** Create `PolylangProvider.php` using `pll_get_post_translations()`.
- [ ] **T1.3** Create `WpmlProvider.php` using WPML's `icl_translations` hooks.
- [ ] **T1.4** Create `TranslatePressProvider.php` (may just return empty array if TP handles hreflang natively, just ensure compatibility).
- [ ] **T1.5** Create `MultilingualService.php` to detect the active plugin and instantiate the correct provider.

### ✅ Acceptance
- [ ] If Polylang is active, `MultilingualService::get_provider()` returns `PolylangProvider`.
- [ ] Calling `get_translations()` returns a clean array mapping `locale => url`.

---

## Phase 2: Frontend Meta Output (Day 2)

- [ ] **T2.1** In `MultilingualService`, hook into frontend `<head>` (e.g., `wp_head` or Statute's meta action).
- [ ] **T2.2** Fetch translations for the current singular post.
- [ ] **T2.3** Apply `statute_seo_hreflang_links` filter.
- [ ] **T2.4** Output `<link rel="alternate" hreflang="xx" href="..." />` including `x-default`.

### ✅ Acceptance
- [ ] Viewing a translated post shows hreflang links pointing to all other translations.
- [ ] No hreflang tags appear on `noindex` or non-canonical pages.

---

## Phase 3: Sitemap Integration (Day 3)

- [ ] **T3.1** Hook into the sitemap URL node generation filter.
- [ ] **T3.2** Add the `xmlns:xhtml="http://www.w3.org/1999/xhtml"` namespace to the sitemap XSL/XML root.
- [ ] **T3.3** For each translated URL, inject `<xhtml:link rel="alternate" hreflang="xx" href="..." />` inside the post's `<url>` element.

### ✅ Acceptance
- [ ] The XML sitemap is valid when validated against XML schemas.
- [ ] Posts with translations have `xhtml:link` nodes in the sitemap.
