# Handoff: SEO Console — WordPress SEO Plugin Admin UI

## Overview
SEO Console is a WordPress SEO plugin admin interface — a control panel that lives inside `wp-admin`. It covers five top-level areas: a **Dashboard** with site health score and action items, a **Site Auditor** with expandable findings, a **Modules** library (10 built-in modules + integrations), a **Titles & Settings** deep-dive with 15 sub-pages and a live SERP preview, and **Status & Tools** with 7 utility screens (Site Auditor runner, Instant Indexing, 404 Monitor, robots.txt editor, Plugin Migrations, Logs, Scheduled Actions).

The visual language stays close to WordPress admin conventions — a wp-admin parent menu strip, a flat plugin submenu like Yoast/RankMath/AIOSEO, and standard form layouts — while pushing the typography and information density a notch higher than typical SEO plugins.

## Files
- `SEO Console.html` — entry point. React app, top-level nav, Tweaks panel.
- `styles.css` — design tokens (3 theme variants) + component classes.
- `icons.jsx` — inline SVG icon set (16px viewBox, 1.5 stroke).
- `components.jsx` — shared primitives: Ring, Bar, Spark, Pill, Toggle, Field, Avatar, Tag, etc.
- `data.jsx` — mock data: scores, action items, posts table, modules list, audit findings, integrations, logs, scheduled actions.
- `tweaks-panel.jsx` — prototype tweaks UI; **strip from production**.
- `screens/dashboard.jsx` — hero, health score ring, action items, score & traffic chart, posts-by-score table.
- `screens/audit.jsx` — full audit run: health score, critical/warning/info findings (expandable).
- `screens/modules.jsx` — module toggles + integrations (SureRank, Yoast, RankMath, AIOSEO).
- `screens/settings.jsx` — sidebar with 15 settings sub-pages, Titles & Meta with live SERP preview, llms.txt output config.
- `screens/tools.jsx` — Site Auditor, Instant Indexing, 404 Monitor, robots.txt editor, Plugin Migrations, Logs, Scheduled Actions.

## Fidelity
**High-fidelity.** Final colors, typography, spacing, and interactions are settled. The developer should recreate the UI pixel-close using the existing plugin's libraries and patterns. Three theme variants are included (Warm / Blue / Dark); ship Blue first as the default — it's the closest to wp-admin defaults.

## How to view it
Open `SEO Console.html` in a browser. Use the left rail to navigate between screens. The Tweaks panel (bottom-right when toggled on in the prototype host) lets you switch themes, accent colors, heading fonts, and density — useful for picking a variant.

## Design Tokens (Blue theme — recommended default)

### Colors
- `--bg: #f4f5f8` — page background
- `--surface: #ffffff` — card background
- `--surface-2: #f7f8fb` — inset surface (toggles, code blocks)
- `--ink: #0a0a14` — primary text
- `--ink-2: #4a4f5c` — secondary text
- `--ink-3: #7d8290` — tertiary text / hints
- `--line: #e3e6ed` — borders
- `--line-2: #eef0f5` — subtle dividers
- `--accent: #2d4ef5` — primary brand (buttons, links, focus, score arcs)
- `--green: #1f8a5b` — success / good score
- `--gold: #c89020` — warning / ok score
- `--red: #c83a3a` — error / poor score
- `wp-admin parent`: `#1e1e1e` (top menu strip, only present in the design preview — see Implementation note 3)

### Typography
- Sans: system-ui stack (`-apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif`)
- Heading display: same stack with optional italic emphasis (`<em>`) in accent color
- Mono: ui-monospace stack — used for scores, post counts, code blocks
- Sizes: h-display 56px / h1 32px / h2 20px / body 14.5px / small 12.5px / tiny 11px

### Spacing & radius
- 4 / 8 / 12 / 16 / 20 / 24 / 32 / 48 px scale
- `--radius: 10px` (cards, inputs), `--radius-sm: 6px` (pills, tags), `--radius-lg: 16px` (hero blocks)
- Card padding: 20–24px; section gaps: 32px

### Components
- **Ring** — circular progress with center label. Used for site health score (150px) and audit score (110px).
- **Bar** — thin horizontal progress; color-coded by score band.
- **Spark** — inline sparkline for score history.
- **Pill** — small status tag (`green / gold / red / accent / neutral`).
- **Toggle** — iOS-style switch for modules and settings.
- **Field** — label + hint + control row for settings forms.
- **Avatar** — circular initials chip with hashed gradient.

## Implementation Notes for the Developer
1. **Bootstrap as a WP plugin**: register an admin page via `add_menu_page`, enqueue a built React bundle on that page only, and mount into `<div id="seo-console-root">`.
2. **Settings persistence**: use the WordPress REST API. Namespace routes under `seo-console/v1/...` and gate every endpoint with `manage_options` capability checks.
3. **WP parent menu strip**: this is purely visual context in the prototype so designers can see how the plugin sits inside wp-admin. In production the real wp-admin sidebar will already be there — **do not render your own**.
4. **wp-admin accent**: you may swap `#2d4ef5` for WordPress's native `#2271b1` for tighter integration. The blue accent is a design choice, not a hard constraint.
5. **Tweaks panel is prototype infrastructure** — strip it (the file and its mount) from production. The theme/accent/density tweaks should be exposed (if at all) inside the plugin's Settings → Appearance section, not as a floating dev panel.
6. **SERP preview in Titles & Meta is real value** — keep it. It updates live as the user edits the title/description templates and shows truncation at Google's pixel limits.
7. **Icons**: all inline SVG in `icons.jsx`. Names: home, audit, spark, tools, grid, plug, settings, globe, image, shield, link, map, tag, bolt, warn, code, refresh, log, chevron-right, wand, trash, search.
8. **No external assets**: replace the "S" logo placeholder in the rail with the plugin's real mark.
9. **The data in `data.jsx` is mock data only** — wire each screen to the plugin's real models. Action items come from the audit results table, the score is computed in the SEO scoring engine, etc.

## Screen-by-screen

### App Shell
- **Left rail** (248px, sticky): wp-admin parent menu (dark strip, icon-only) → plugin brand → flat submenu (Dashboard / Site Auditor / Modules / Titles & Settings / Status & Tools) → Content AI promo card → user footer.
- **Topbar** (sticky, blurred bg): breadcrumb (SEO Console › current page) → global search (⌘K hint) → Sync button → primary "Submit URLs" CTA.

### Dashboard
- **Hero**: site overview headline, last-24h audit summary, two CTAs (Run new audit / View audit).
- **Score card**: 150px Ring (site health 72/100), three stat cells (Optimized / Need meta / No keyword) with mini bars.
- **Action items**: 4 issue cards by priority, each with severity icon, title, count pill, "Fix" button.
- **Score & traffic chart**: dual-axis area chart with week/month tabs; +6 points and +18% callouts.
- **Pages-by-score table**: sortable, color-coded score column, focus keyword, trend sparkline, row actions.

### Site Auditor
- **Score card**: site health 29/100 (red), HTTPS + title issues callout.
- **Stats**: average post score (mini sparkline), pages audited count, last-run timestamp.
- **Findings list**: critical / warning / info groups, each row expandable to show affected pages and recommended fix.

### Modules
- **Header**: kicker + headline + description.
- **Built-in modules grid**: 10 cards, each with icon, name, description, plan badge (Free/Pro), enable toggle.
- **Integrations row**: SureRank, Yoast, RankMath, AIOSEO — each with logo, status pill, and import/configure button.

### Titles & Settings
- **Left sub-sidebar**: 15 sub-pages grouped (General, Titles & Meta, Sitemap, Schema, AI, Tools, Advanced).
- **Titles & Meta page**: live SERP preview (Google desktop result mockup), template editors for homepage / posts / pages / archives / taxonomies, variable picker, character counters.
- **Other pages**: standard Field-based forms with toggles, selects, and tag inputs.

### Status & Tools
- **Tool sidebar**: 7 utilities (Site Auditor / Instant Indexing / 404 Monitor / Robots.txt / Migrations / Logs / Scheduled Actions).
- **Each tool**: dedicated panel with primary action and result/log surface. Robots.txt is a code editor; Migrations shows detected source plugins with import buttons; Logs and Scheduled Actions are filterable tables.
