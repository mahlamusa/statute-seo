# 038 — Statute SEO Rebrand

Rebrand the plugin from **SEO Maestro** to **Statute SEO — The Standard of Search**.
This is a complete refactor: namespace, text-domain, slugs, hooks, REST namespace,
DB key prefixes, plugin folder, design tokens, typography, copy, and admin UI all
move to the new brand in a single PR. **No backwards compatibility, no data
migration, no deprecated aliases.** Existing installs are dev/test environments
only — orphaned `seo_maestro_*` rows in the DB are ignored, never read.

The visual identity shifts from "generic SaaS dashboard" to a legal/architectural
register: ivory paper, navy ink, gold accents, Playfair Display serif headings,
sharp 4px corners, the section symbol `§` as the brand mark.

## Decisions (locked with user)

| Decision | Value |
|---|---|
| Version for `@since` | `1.0.0` (rebrand happens before first release) |
| Backwards compatibility | None — clean rename of every surface |
| Data migration | None — orphan `seo_maestro_*` rows are ignored |
| Plugin folder | Rename `seo-maestro/` → `statute-seo/`; main file `statute-seo.php` |
| PHP namespace | `SeoMaestro\` → `StatuteSeo\` |
| PHP constants | `SEO_MAESTRO_*` → `STATUTE_SEO_*` |
| Text-domain | `seo-maestro` → `statute-seo` |
| REST namespace | `seo-maestro/v1` → `statute-seo/v1` |
| DB key prefix | `seo_maestro_` / `_seo_maestro_` → `statute_seo_` / `_statute_seo_` |
| Hook prefix | `seo_maestro_*` → `statute_seo_*` |
| Template-tag fn | `seo_maestro_breadcrumbs()` → `statute_seo_breadcrumbs()` |
| WP-admin menu icon | `dashicons-chart-line` → `dashicons-shield` |
| CSS scope class | `.seo-maestro-app-container` → `.statute-seo-app-container` |
| Vue mount IDs | `seo-maestro-*-mount` → `statute-seo-*-mount` |
| Theme variants | Remove `[data-direction="concerto"]` and `[data-direction="score"]`. Statute is the single theme at `:root`. |
| Visual scope | All admin screens get token + typography + copy pass (Dashboard + drawer get bespoke styling) |
| Gutenberg sidebar | Yes — same token + copy pass as the standalone admin |
| Fonts | Self-host Playfair Display, Inter, JetBrains Mono in `assets/fonts/` (WOFF2 subset, no Google CDN) |
| Translations | Regenerate `.pot` as `statute-seo.pot`; old translations are discarded |
| Activation | Treat as fresh install. Do not read or wipe leftover `seo_maestro_*` data. |
| Date format in DOCKET kicker | WP site setting (`get_option('date_format')`) |
| Phasing | Single PR — everything ships together |

## Goals

1. Every user-visible surface reads as **Statute SEO** (admin menu, page titles,
   wp-admin breadcrumb, Plugin row, Gutenberg panel, drawer header, dashboard
   hero, settings labels, error messages, i18n strings).
2. Every internal identifier (namespace, constants, slugs, hooks, REST routes,
   DB keys, CSS scope, mount IDs, file paths) moves to the new brand prefix.
3. The admin UI looks like the supplied design brief: ivory background, navy
   ink, gold accent, Playfair serif headings with italic-gold emphasis,
   4px corners, `§` brand mark, gold tab indicators.
4. The plugin still functions identically after the rebrand — no behavior or
   feature regressions. Only identifiers and presentation change.
5. PHPCS / phpstan / existing PHPUnit suite all pass against the renamed code.

## Non-Goals

- No backwards-compatibility shims, deprecated function wrappers, or data-migration jobs.
- No new features, no new screens, no new endpoints.
- No changes to component structure, props, emits, or store shape (see drawer/dashboard brief).
- No changes to the SERP preview's typography or color (`#1a0dab` stays).
- No corner-radius increase past 6px anywhere except `<ScoreChip>` (999px).
- No gradients introduced anywhere.
- No new icon library or icon swaps beyond shield/scale/columns/document/seal.
- No migration of Options API ↔ Composition API (each Vue file keeps its current style).
- No changes to PHP class structure, public method signatures, or REST response shapes.
- No update to Composer / npm dependency versions for unrelated packages.

## Brand Tokens

Replace the `:root` block in `assets/css/design-system.css`. The two existing
theme-variant blocks (`[data-direction="concerto"]` and `[data-direction="score"]`)
are deleted entirely along with any code that toggles `data-direction`.

```css
:root {
  /* --- Color ------------------------------------------------------------ */
  --bg:          #f5f3ee;   /* ivory page background */
  --surface:     #ffffff;   /* card background */
  --surface-2:   #ecebe5;   /* inset surface */
  --ink:         #002147;   /* Deep Navy — primary text + brand */
  --ink-2:       #2c3e5c;   /* secondary text */
  --ink-3:       #708090;   /* Slate Gray — tertiary text */
  --line:        #d8d4c8;   /* borders */
  --line-2:      #c4bfb1;   /* darker dividers */
  --accent:      #002147;   /* primary CTAs (Deep Navy) */
  --accent-ink:  #f5f3ee;   /* text ON accent */
  --accent-soft: #d6dbe4;
  --gold:        #D4AF37;   /* Gold Standard — secondary accent */
  --gold-soft:   #f3e6b8;
  --green:       #2d6a4f;
  --green-soft:  #d4e3d6;
  --red:         #8b1a1a;
  --red-soft:    #f1d5cf;
  --blue:        #1a3a6e;   /* tightened to fit the navy/gold palette */
  --blue-soft:   #d6dbe4;

  /* --- Radius ----------------------------------------------------------- */
  --radius:      4px;
  --radius-sm:   2px;
  --radius-lg:   6px;
  --radius-full: 9999px;     /* reserved for ScoreChip pill ONLY */

  /* --- Typography stacks ----------------------------------------------- */
  --serif: "Playfair Display", "Cinzel", Georgia, "Times New Roman", serif;
  --sans:  "Inter", -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
  --mono:  "JetBrains Mono", ui-monospace, Consolas, Menlo, monospace;

  /* (existing type scale, spacing, font weight, line height,
      transition, layout tokens stay as-is) */
}
```

### Typography rules (apply via existing helper classes / SFC styles)

- Display, h1, h2, card heads: Playfair Display 500, letter-spacing -0.018em
  to -0.02em.
- "Kicker" eyebrow above section heads: uppercase, 700, letter-spacing 0.2em,
  color `var(--gold)`, with a 24px × 1px gold horizontal rule before it.
- Plain "eyebrow" inside cards: uppercase, 700, letter-spacing 0.18em,
  color `var(--ink-3)`.
- Body: Inter, 14.5px / 1.5 (unchanged).
- Numbers (scores, counts): JetBrains Mono, `font-variant-numeric: tabular-nums`,
  letter-spacing -0.02em.
- `<em>` inside display headings: italic serif `var(--gold)` + 2px gold
  underline 0.05em below baseline via `::after`, `opacity: 0.55`.

### Self-hosted fonts

- Subset WOFF2 files placed in `assets/fonts/`:
  - `playfair-display-500.woff2`, `-600.woff2`, `-700.woff2`, `-italic-500.woff2`
  - `inter-400.woff2`, `-500.woff2`, `-600.woff2`, `-700.woff2`
  - `jetbrains-mono-400.woff2`, `-500.woff2`, `-600.woff2`
- `@font-face` declarations at the top of `design-system.css` with
  `font-display: swap` and absolute URLs built from `STATUTE_SEO_URL`.
  Font URLs cannot use plain CSS `url(...)` because PSR-4 file paths are
  unknown at CSS authoring time — emit them via a small PHP `wp_add_inline_style()`
  call in `Admin.php` that injects the font-face block with the resolved URL.

## File-by-file changes

### Plugin entry & loader

| Old | New |
|---|---|
| `seo-maestro/seo-maestro.php` | `statute-seo/statute-seo.php` |
| `Plugin Name: SEO Maestro` | `Plugin Name: Statute SEO` |
| `Description: AI-powered SEO optimization for WordPress content` | `Description: Statute SEO — The Standard of Search. AI-powered SEO authority for WordPress.` |
| `Text Domain: seo-maestro` | `Text Domain: statute-seo` |
| `SEO_MAESTRO_VERSION` | `STATUTE_SEO_VERSION` (value stays `1.0.0`) |
| `SEO_MAESTRO_DIR` | `STATUTE_SEO_DIR` |
| `SEO_MAESTRO_URL` | `STATUTE_SEO_URL` |
| `SEO_MAESTRO_BASENAME` | `STATUTE_SEO_BASENAME` |
| Function `seo_maestro_init` | `statute_seo_init` |
| Function `seo_maestro_activate` | `statute_seo_activate` |
| Function `seo_maestro_deactivate` | `statute_seo_deactivate` |
| Function `seo_maestro_breadcrumbs` | `statute_seo_breadcrumbs` |
| Hook `seo_maestro_hourly_maintenance` | `statute_seo_hourly_maintenance` |
| Action-scheduler hook `seo_maestro_migrate_plugin` | `statute_seo_migrate_plugin` |
| `use SeoMaestro\Plugin;` etc. | `use StatuteSeo\Plugin;` etc. |

### `composer.json`

```json
{
  "name": "statute-seo/plugin",
  "description": "Statute SEO — The Standard of Search. AI-powered SEO authority for WordPress.",
  "autoload":     { "psr-4": { "StatuteSeo\\": "src/PHP/" } },
  "autoload-dev": { "psr-4": { "StatuteSeo\\Tests\\": "tests/" } },
  "scripts": {
    "lint":     "phpcs --standard=phpcs.xml src/PHP/",
    "lint:fix": "phpcbf --standard=phpcs.xml src/PHP/"
  }
}
```
Then `composer dump-autoload -o`.

### `package.json`

```json
{
  "name": "statute-seo",
  "version": "1.0.0",
  "scripts": {
    "i18n:pot": "wp i18n make-pot . languages/statute-seo.pot --domain=statute-seo --exclude=node_modules,vendor,assets/dist",
    "i18n:po":  "wp i18n update-po languages/statute-seo.pot languages/"
  }
}
```

### PHP source — bulk renames

Every file under `src/PHP/`, `tests/`, `phpstan-bootstrap.php`, `uninstall.php`:

- `namespace SeoMaestro` → `namespace StatuteSeo`
- `use SeoMaestro\` → `use StatuteSeo\`
- `\SeoMaestro\` → `\StatuteSeo\` (FQN references in strings, hooks, etc.)
- `SEO_MAESTRO_VERSION|DIR|URL|BASENAME` → `STATUTE_SEO_*`
- `'seo-maestro'` (text-domain literal) → `'statute-seo'`
- `'seo-maestro/v1'` (REST namespace) → `'statute-seo/v1'`
- `'seo-maestro'` (menu parent slug) → `'statute-seo'`
- `'seo-maestro-*'` (submenu slugs: `-site-auditor`, `-modules`, `-settings`, `-status-tools`, `-onboarding`) → `'statute-seo-*'`
- `'seo_maestro_'` and `'_seo_maestro_'` (option/postmeta/usermeta key literals — 98 unique) → `'statute_seo_'` / `'_statute_seo_'`
- Capability `'seo_maestro_status_tools'` → `'statute_seo_status_tools'` (and any other custom caps)
- Hook do_action/apply_filters names — all `seo_maestro_*` → `statute_seo_*`
- Cron hook `'seo_maestro_hourly_maintenance'` → `'statute_seo_hourly_maintenance'`
- Action-scheduler hook `'seo_maestro_migrate_plugin'` → `'statute_seo_migrate_plugin'`
- User-facing strings in `__()` / `_e()` / `esc_html__()` etc.: replace `'SEO Maestro'`, `'SEO Console'`, `'Maestro'` literals → `'Statute SEO'` (with separate sweep for the copy-rewrite rules in the next section).
- Class docblocks `@package SeoMaestro` → `@package StatuteSeo`.
- Update any `@since` tag that we touch on a function/class/file — bump to `1.0.0` if it isn't already.

### Admin menu (`src/PHP/Admin.php`)

```php
add_menu_page(
    __( 'Statute SEO', 'statute-seo' ),
    __( 'Statute SEO', 'statute-seo' ),
    'manage_options',
    'statute-seo',
    array( $this, 'render_app' ),
    'dashicons-shield',
    25
);
```

All submenu parent slugs become `'statute-seo'`; submenu slugs become
`statute-seo-site-auditor`, `statute-seo-modules`, `statute-seo-settings`,
`statute-seo-status-tools`, `statute-seo-onboarding`.

Mount-element render:

```php
echo '<div id="' . esc_attr( $id ) . '" class="statute-seo-app-container"></div>';
```

`$page_apps['statute-seo']['mount_id']` etc. all become `statute-seo-*-mount`.

### `uninstall.php`

Update the wipe routine to delete `statute_seo_*` options/postmeta/usermeta and
the plugin's custom tables (whichever the current code already removes — match
the existing list, just renamed). Do **not** delete `seo_maestro_*` orphans.

### Vue / JS source — bulk renames

Every file under `assets/js/` and `assets/css/`:

- `seo-maestro` (kebab, in CSS class names, asset URLs, slugs) → `statute-seo`
- `seo_maestro` (snake, in REST URLs and DOM event names) → `statute_seo`
- `SeoMaestro` / `seoMaestro` (PascalCase / camelCase identifiers) → `StatuteSeo` / `statuteSeo`
- `'seo-maestro'` text-domain in `__('...', 'seo-maestro')` → `'statute-seo'`
- CSS scope `.seo-maestro-app-container` → `.statute-seo-app-container`
  (search-and-replace across `design-system.css`, `editor-seo-panel.css`, `drawer.css`)
- Mount-element selectors `#seo-maestro-*-mount` → `#statute-seo-*-mount`
- Custom-event names `seo-maestro:open`, `seo-maestro:saved`, etc. → `statute-seo:open`, `statute-seo:saved`
- REST `/seo-maestro/v1/...` paths in `api.js` and any `apiFetch({ path: ... })` → `/statute-seo/v1/...`
- Pinia store IDs containing `seo-maestro` or `seoMaestro` → renamed equivalents

### Vite (`vite.config.*`)

Update entry filenames if they contain `seo-maestro`. Adjust output path / chunk
naming to use the new slug. Verify build output drops into the same on-disk
location the PHP enqueue calls expect.

### Translations

- Delete `languages/seo-maestro.pot`.
- Run `npm run i18n:pot` (after package.json update) to generate
  `languages/statute-seo.pot`.

## Visual changes

### Dashboard (`assets/js/pages/Dashboard.vue`)

- Hero kicker: `§ DOCKET · {{ today }}` — `today` is a computed that returns a
  WP-date-format-formatted string (use `date_i18n` server-side via a localized
  string in `wp_localize_script`, OR a small JS helper that mirrors `wp_date`
  using `window.statuteSeo.dateFormat` exposed by `Admin.php`).
- Hero headline: render with a static template (no `v-html` on user input):
  ```html
  <h1 class="dh1">
    Your site is <em>in compliance.</em> A few clauses need attention.
  </h1>
  ```
  `.dh1 em` styled per typography rules above.
- Body copy substitutions:
  - `We audited` → `Statute reviewed`
  - `Overall health` → `Authority`
  - `posts` → `pages` or `records` (per readability)
  - `Site Health Score` → `Authority Score`
  - `Health` (ring label) → `Authority`
  - `tracked posts` → `tracked records`
- Pills/chips inside the dashboard reuse the new tokens automatically.
- Action items deep-link behavior unchanged.

### Brand rail (`assets/js/components/AppTopbar.vue` or wherever the rail lives — verify during impl)

- Replace the "S" tile with `§` in Playfair 700, 22px, `var(--gold)` on
  `var(--ink)` background, 2px radius, 38×38.
- Wordmark: "Statute" — Playfair 19px / 600.
- Tagline below: "THE STANDARD OF SEARCH" — 9.5px, uppercase,
  letter-spacing 0.22em, `var(--gold)`, weight 600.
- 36px × 2px gold rule under the brand block.

### Topbar breadcrumb prefix

`§ Statute › <current page>` — the section-symbol stands in for the icon
(no new icon font needed).

### Buttons (`assets/js/components/ui/` — `BaseButton` or button helpers in `App.vue`)

- Primary variant: `background: var(--accent); color: var(--gold); font-weight: 600; border-radius: 4px;`
- Hover: `filter: brightness(1.12)`. No background change.

### Post SEO drawer (`assets/js/seo-drawer/` and related templates)

- Drawer title:
  ```html
  <h2 class="drawer-title">Editing <em>{{ post.title }}</em></h2>
  ```
  italic Playfair, navy ink, gold `<em>` with underline accent.
- Score chip in header uses updated `<ScoreChip>`.
- Tab underline indicator: `var(--gold)`.
- `.dh2` card heads: Playfair 500.
- Footer "Save changes" CTA: navy bg, gold text, weight 600.
- SERP preview link colour stays `#1a0dab` (the brief is explicit).
- Drawer + scrim transitions stay Vue-idiomatic (`<Transition name="drawer">` + named CSS classes). No JS animation library.

### `<ScoreChip>` (`assets/js/components/ui/ScoreChip.vue`)

The contract already matches the brief. Update the `SCORE_BANDS` array to swap
the band tones to the new tokens:

```js
const SCORE_BANDS = [
  { min: 90, label: __( 'Excellent', 'statute-seo' ),  tone: 'var(--green)', soft: 'color-mix(in oklab, var(--green) 10%, transparent)' },
  { min: 70, label: __( 'Good', 'statute-seo' ),       tone: 'var(--green)', soft: 'color-mix(in oklab, var(--green) 8%, transparent)' },
  { min: 50, label: __( 'Needs work', 'statute-seo' ), tone: 'var(--gold)',  soft: 'color-mix(in oklab, var(--gold) 12%, transparent)' },
  { min: 30, label: __( 'Poor', 'statute-seo' ),       tone: '#b56a14',      soft: 'color-mix(in oklab, #b56a14 12%, transparent)' },
  { min: 0,  label: __( 'Critical', 'statute-seo' ),   tone: 'var(--red)',   soft: 'color-mix(in oklab, var(--red) 12%, transparent)' },
]
```
Number font becomes JetBrains Mono via the `.mono` helper class. Pill stays
`border-radius: 999px` — the only place in the UI that does.

### All other screens (Settings, Site Auditor, Modules, Onboarding, 404 Monitor, Logs, Migrations, Robots.txt, Role Manager, Scheduled Actions, Status Tools)

- Tokens cascade automatically — no per-screen CSS edit needed for colour/radius.
- Apply the typography rules: any `<h1>` / `<h2>` / card heading via design-system
  helper classes already picks up Playfair from `--serif`. Verify no inline
  `font-family` overrides exist that would block this.
- Copy substitutions (everywhere they appear, not just Dashboard):
  - `Maestro` / `SEO Console` → `Statute`
  - `site health` (user-facing prose) → `authority`
  - `post` (in dashboard table prose, not column header `Title`) → `record`
- All button instances use updated tokens by default.

### Gutenberg sidebar (`assets/js/editor-seo-panel.js` + `editor-seo-panel.css`)

- Panel title `'SEO Maestro'` → `'Statute SEO'`.
- Token swap propagates automatically once `editor-seo-panel.css` references
  the same `--ink` / `--gold` / etc. variables (verify; if it has its own
  hard-coded colors, replace them with var() references).
- No Playfair display heading inside the constrained sidebar — keep heading
  sans-serif (the brief allows judgement here; the sidebar is space-limited
  and Playfair at 13–15px reads poorly).

## Implementation order (single PR, but sequence matters)

1. **Rename folder + main file.** `git mv seo-maestro/ statute-seo/`,
   `git mv statute-seo/seo-maestro.php statute-seo/statute-seo.php`.
   Update plugin header in the new file.
2. **PHP rename pass.** Find/replace across `src/PHP/`, `tests/`,
   `phpstan-bootstrap.php`, `uninstall.php`:
   namespace, constants, text-domain, slugs, hook names, REST namespace,
   DB key prefixes, capabilities, function names, class refs in strings.
3. **`composer.json`** update + `composer dump-autoload -o`.
4. **`package.json`** update.
5. **JS/Vue rename pass.** Find/replace across `assets/js/` and `assets/css/`:
   text-domain, REST paths, custom-event names, scope class, mount IDs,
   Pinia store IDs, file imports.
6. **Vite config** entry/output rename to match.
7. **Token swap** in `assets/css/design-system.css` — replace `:root` block,
   delete `[data-direction="concerto"]` and `[data-direction="score"]` blocks,
   sharpen radii.
8. **Self-host fonts.** Drop WOFF2 files into `assets/fonts/`. Add font-face
   block via PHP-injected inline style (so URLs resolve through `STATUTE_SEO_URL`).
9. **Brand rail + topbar** — replace S tile with §, swap wordmark, tagline,
   gold rule. Update breadcrumb prefix.
10. **Dashboard hero** — kicker, headline with `<em>` highlight, body copy
    substitutions, right card label rename.
11. **Drawer header + tabs + footer CTA** — italic Playfair title, gold tab
    underline, navy/gold save button.
12. **`<ScoreChip>`** band-tone update + JetBrains Mono number.
13. **Buttons** — primary variant navy bg / gold text / 4px radius.
14. **All-screens copy sweep** — Maestro/SEO Console → Statute,
    site health → authority, post (prose only) → record.
15. **Gutenberg panel** title + token references.
16. **`uninstall.php`** key list rename.
17. **Translations** — delete old `.pot`, regenerate via
    `npm run i18n:pot`.
18. **Run `composer lint:fix`** then `composer lint` (zero warnings).
19. **Run `composer phpstan`** (no new errors above baseline).
20. **Run `composer test`** (full PHPUnit suite green).
21. **Run `npm run build`** (Vite build succeeds, output paths match
    PHP enqueue expectations).

## Verification (must all pass before PR)

### Identity rebrand checks

- [ ] `grep -rn "seo-maestro" --include='*.php' src/PHP/` returns nothing.
- [ ] `grep -rn "SEO_MAESTRO" --include='*.php'` returns nothing.
- [ ] `grep -rn "SeoMaestro" --include='*.php'` returns nothing.
- [ ] `grep -rn "seo_maestro_" --include='*.php' src/PHP/` returns nothing.
- [ ] `grep -rn "'seo-maestro'" --include='*.php' src/PHP/` returns nothing.
- [ ] `grep -rn "seo-maestro\|seoMaestro\|SeoMaestro\|seo_maestro" assets/js/ assets/css/` returns nothing.
- [ ] Plugin row in wp-admin → Plugins shows "Statute SEO".
- [ ] WP-admin sidebar shows the menu item "Statute SEO" with a shield icon at position 25.
- [ ] All submenu pages load without 404 (slugs migrated cleanly).
- [ ] Activating the plugin on a fresh install creates `statute_seo_*` options
      (verify with `wp option list --search='statute_seo_*'`).
- [ ] Activating the plugin on a site that has leftover `seo_maestro_*` data
      does not crash and does not read or modify those keys.

### Visual rebrand checks (manual, in disposable WP via wp-disposable-env if needed)

- [ ] Dashboard hero headline renders Playfair italic-gold "in compliance" with
      a 2px gold underline below the baseline.
- [ ] `<ScoreChip>` in the Pages-by-score table shows green/gold/red bands per
      the new mapping.
- [ ] Drawer tabs underline in gold (not navy).
- [ ] Primary buttons: navy bg, gold text, 4px radius. Hover brightens, no bg shift.
- [ ] No purple, pink, amber, or teal anywhere in the admin UI.
- [ ] Browser tab title on plugin pages includes "Statute SEO — The Standard of Search".
- [ ] Brand rail shows the `§` mark on navy bg with gold ink, then "Statute"
      wordmark, then "THE STANDARD OF SEARCH" tagline, then gold rule.
- [ ] Topbar breadcrumb starts with "§ Statute › ".
- [ ] No external requests to `fonts.googleapis.com` or `fonts.gstatic.com`
      from any plugin admin page (Network tab).
- [ ] SERP preview link still renders `#1a0dab`.
- [ ] Gutenberg sidebar panel title is "Statute SEO".
- [ ] All admin screens (Settings, Site Auditor, Modules, Onboarding, 404
      Monitor, Logs, Migrations, Robots.txt, Role Manager, Scheduled Actions,
      Status Tools) render without broken styling.

### Code quality checks

- [ ] `composer lint` passes (phpcs, zero warnings).
- [ ] `composer phpstan` passes (no new errors above baseline).
- [ ] `composer test` passes (full PHPUnit suite green).
- [ ] `npm run build` produces no warnings.
- [ ] Every PHPDoc on edited functions/classes has `@since 1.0.0` or is updated
      per CLAUDE.md PHPDoc rules.

## Risks

1. **Hidden string references.** Hard-coded `'seo-maestro'` could lurk in
   `wp_localize_script` data, action-scheduler stored payloads, REST nonce
   actions, AJAX action names, or test fixtures. The `grep` checklist above
   catches the obvious surface — review remaining matches manually.
2. **Action Scheduler queue.** Existing `as_schedule_*` calls reference
   `seo_maestro_*` hook names. After the rename, in-flight scheduled actions
   from the old code will silently drop on the floor (their hook callbacks
   no longer exist). Acceptable since this is a complete refactor on dev/test
   only — no production queue to drain.
3. **Vue mount IDs.** PHP renders `<div id="seo-maestro-*-mount">` while JS
   tries to mount on `#statute-seo-*-mount`. If only one side is updated, the
   app silently fails to mount and the page renders blank. Phase the rename
   so PHP and JS land in the same commit.
4. **CSS scope class on the page Tabs / Modal portals.** Ant Design Vue mounts
   modals/popovers/tabs at `document.body`. The current code likely scopes its
   styles via `.seo-maestro-app-container .ant-*`. When the scope class
   renames, those portal-mounted ant components fall back to default Ant
   styling. Either keep them scoped via a CSS-in-JS approach or apply the
   `.statute-seo-app-container` class to the portals via Ant's
   `getPopupContainer` / `transitionName` props.
5. **Self-hosted font URLs.** `@font-face src: url(...)` cannot be relative to
   the plugin URL if the CSS is served from a CDN-rewritten path. Use the
   PHP-injected inline style approach (described above) rather than baking URLs
   into `design-system.css`.
6. **Dashicons class change.** `dashicons-shield` exists in the WP dashicons
   set — verify before shipping (was last present as of WP 6.x).

## Open questions

- None blocking. If the brand rail isn't actually `AppTopbar.vue` (it's the
  most likely candidate but not confirmed), the implementer locates the
  correct SFC and applies the brief there.
