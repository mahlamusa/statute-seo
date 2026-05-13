# 042 — Crawl Optimization

> **Priority:** P1
> **Effort:** Easy | **Est.:** 1–2 days
> **Status:** Not started

---

## 1. Problem

WordPress adds several meta tags, scripts, and HTTP headers to every page that are unnecessary for most sites and create crawl waste. Tags like RSD/WLW links, WordPress version generators, shortlink tags, and emoji scripts add bloat. Competitors (SureRank, Rank Math, SEOPress) all offer these cleanups free. Statute SEO currently lacks any crawl optimization controls.

## 2. Goals

- Provide toggleable HTML head cleanup options to reduce page bloat.
- Remove unnecessary meta tags, scripts, and HTTP headers that waste crawl budget.
- Expose settings under a new "Crawl Optimization" group in the Settings page.

## 3. Non-Goals

- Category base removal (already exists in `CategoryBase`).
- Robots.txt editing (already exists in `RobotsTxtEditor`).
- Advanced crawl controls like defer/async scripts (Pro feature territory).

## 4. Feature List

Based on research of SureRank's `crawl-optimization.php`, Rank Math's crawl settings, and SEOPress's advanced options:

| # | Toggle | WP Action/Filter Removed | Default |
|---|--------|--------------------------|---------|
| CO-1 | Remove shortlinks | `wp_shortlink_wp_head`, shortlink HTTP header | Off |
| CO-2 | Remove RSD link | `rsd_link` | Off |
| CO-3 | Remove WLW manifest link | `wlwmanifest_link` | Off |
| CO-4 | Remove WordPress generator | `wp_generator` | Off |
| CO-5 | Remove emoji scripts & styles | `print_emoji_detection_script`, `print_emoji_styles`, `wp_staticize_emoji` | Off |
| CO-6 | Remove REST API link | `rest_output_link_wp_head`, REST Link HTTP header | Off |
| CO-7 | Remove oEmbed discovery links | `wp_oembed_add_discovery_links` | Off |
| CO-8 | Remove adjacent post links | `adjacent_posts_rel_link_wp_head` | Off |
| CO-9 | Remove feed links | `feed_links`, `feed_links_extra` | Off |
| CO-10 | Remove DNS prefetch for s.w.org | `wp_resource_hints` (filter s.w.org) | Off |
| CO-11 | Remove global styles inline CSS | `wp_enqueue_global_styles`, `wp_footer global-styles-inline-css` | Off |

## 5. Functional Requirements

- **FR-1:** Each cleanup is independently toggleable via a boolean setting.
- **FR-2:** All toggles default to **off** (non-breaking for existing installs).
- **FR-3:** Cleanups run early in `wp_head` (priority 1) and in `init` for HTTP header removals.
- **FR-4:** A "Recommended" button in the UI enables CO-1 through CO-8 (safe defaults).
- **FR-5:** Cleanups apply only on the frontend, never in wp-admin.

## 6. Security

No new capabilities needed — controlled by existing `statute_seo_settings` cap via the settings system.
