# Statute SEO for Licensio Knowledge Base - Technical Specification

Status: ready for implementation. Interview held 2026-11-20.
Issues: statute-seo #455 (phase 1), #456 (phases 4 and 5); licensio-knowledge-base #151 (phases 2 and 3, milestone 1.1.0).
Repos: `conflated-solutions/statute-seo` (this spec) and `mahlamusa/licensio-knowledge-base`
(the extension API part is copied to `specs/002-extension-api/spec.md` there).

## Overview

Statute SEO and Licensio Knowledge Base (KB) are not integrated. Statute SEO
flags KB articles in its audit, but its fix links land on the KB Articles screen
where there is nothing to act on: no SEO columns, no SEO bulk actions, no SEO
filter and no drawer triggers.

Why, from the code:

1. **Two post type lists disagree.** With no saved post type list, the Site
   Audit sweeps every public post type, `licensio_article` included
   (`src/PHP/Audit/SiteAuditEngine.php` `resolve_audit_post_types()`). Columns,
   bulk actions, list filters, scores and the Dashboard read
   `TrackedPostTypes::get()`, whose defaults are `post`, `page` and
   `e-landing-page` (`src/PHP/TrackedPostTypes.php` `DEFAULTS`).
2. **KB replaces the core list.** KB's content manager swaps `edit.php`,
   `edit-tags.php` and `term.php` for three Vue apps (Articles, Categories,
   Tags) and redirects the core screens to them
   (`includes/admin/class-licensio-kb-content-manager.php` `maybe_redirect()`).
   The redirect keeps only status, search, category, tag, author, orderby and
   order (`article_list_redirect()`), so `seo_filter` is dropped.
3. **The KB apps have no extension points.** Statute SEO's list features hang on
   core list table hooks (`manage_{type}_posts_columns`,
   `bulk_actions-edit-{type}`, `manage_edit-{tax}_columns`, the `seo_filter`
   query var), which never run inside the KB apps. The apps' columns are a fixed
   list (`Licensio_KB_Articles_REST_Controller::COLUMNS`), and nothing lets
   another plugin add columns, filters, bulk actions or row actions.

## Goals

1. KB articles are tracked by Statute SEO by default when KB is active, so the
   audit, scores, sitemap, Dashboard and list features agree.
2. In the KB Articles app, owners get every Statute SEO list feature they have on
   the Posts list:
   - SEO columns: SEO Score, SEO Title, SEO Desc, SEO Details, Links.
   - Bulk actions: Optimize SEO, Generate SEO titles and descriptions, Run SEO
     Audit.
   - An SEO filter dropdown (missing focus keyword, missing meta description, low
     score, no SEO title).
   - Drawer triggers: the score chip and an "Edit SEO" row action open the SEO
     drawer in place.
3. In the KB Categories and Tags apps, owners get the same SEO column and
   "Edit SEO" drawer trigger as core term screens.
4. Every Statute SEO fix link for KB articles opens a screen where the problem is
   filtered and fixable.
5. KB gains a generic, documented extension API (KB 1.1.0) that any plugin can
   use; Statute SEO is its first consumer.

## Non-Goals

- No change to KB 1.0.0 as submitted to wp.org. The API ships in KB 1.1.0.
- No DOM injection into the KB apps from Statute SEO.
- No change to how the audit picks post types. Auto-tracking makes the two lists
  agree for KB; the audit's "all public types when nothing is saved" fallback
  stays as is.
- No new SEO features. This only brings existing Posts list and term list
  features to the KB apps.
- No Statute SEO module toggle. The integration is automatic.
- KB front-end SEO (meta, OpenGraph, Twitter, schema, breadcrumbs, archives,
  search) is in scope since 20 November 2026, but through its own `licensio_kb`
  front-end module and issues (#466 scaffold, #1, #467, #468), not through the
  KB extension API. See those issues for the requirements. Sitemaps and llms.txt
  stay out of scope.

## Decisions (from the interview)

| Topic | Decision |
|---|---|
| Approach | KB 1.1.0 adds a generic extension API; Statute SEO plugs into it. |
| Tracking | `licensio_article` joins the tracked defaults when KB is active and the owner has not saved a list. A saved list always wins. |
| Scope | Articles: columns, bulk actions, filters, drawer triggers. Categories and Tags: SEO column and drawer trigger. |
| KB timing | API in KB 1.1.0, after KB 1.0.0 is approved. |
| KB 1.0.0 sites | Require KB 1.1.0 (decided 21 November 2026). Fix links use the plain core URL `edit.php?post_type=licensio_article&seo_filter=<key>`; KB 1.1.0 maps it into its app (KB #154), and on KB 1.0.0 it lands unfiltered. The original `action=-1` fallback does not work, because KB 1.0.0 treats `-1` as no action and still redirects. |
| Switch | Automatic when KB is active; no module toggle. |
| Filter UI | A dropdown in the KB filter bar, preselected by fix links, clearable. |
| Bulk UX | The extension owns progress and results (Statute SEO's existing dialogs and notices); KB passes the selected IDs and refreshes rows when asked. |
| Default columns | SEO Score, SEO Title, SEO Desc, SEO Details and Links are all visible by default; owners can hide them in the KB column picker. |

## User Stories

### US1: KB articles are tracked by default
As a site owner with KB active, I want KB articles treated like posts and pages
without visiting settings.

- Given KB is active and `optimization.post_types` has never been saved,
  `TrackedPostTypes::get()` returns `post`, `page`, `e-landing-page` (when
  registered) and `licensio_article`.
- Given the owner saved their own list without `licensio_article`, KB articles are
  not tracked, and none of the features below appear for them.
- Settings > post types shows `licensio_article` checked by default when KB is
  active and the list was never saved.
- KB articles get scores, appear in the Dashboard issue counts and in the sitemap.

### US2: Fix links land on a filtered, fixable list
As an owner who clicks "Fix" on a Dashboard issue for KB articles, I want the list
filtered to the affected articles.

- KB 1.1.0+: the link opens the KB Articles app with the SEO filter dropdown set to
  the issue (for example "Missing meta description"), showing only matching
  articles.
- KB's classic screens setting on: the link opens the classic Articles list
  with the `seo_filter` applied and Statute SEO's columns, bulk actions and
  drawer triggers present.
- KB 1.0.0: the link lands in the KB Articles app unfiltered (accepted; the
  owner requires KB 1.1.0 for filtered fix links).
- The filtered count matches the count the Dashboard showed.

### US3: SEO columns in the KB Articles app
- The column picker lists SEO Score, SEO Title, SEO Desc, SEO Details and Links
  under a "Statute SEO" group, all on by default for users who have not saved
  column preferences; a user's saved choice is respected and persists through
  KB's preferences endpoint.
- Cells show the same content as the Posts list: the score chip, the resolved
  title and description, focus keyword and schema type, internal and external
  link counts.
- SEO Score is sortable.
- Users without the Statute SEO optimizer capability see the columns read-only
  (no drawer trigger), the same as on the Posts list.

### US4: SEO bulk actions in the KB Articles app
- The KB bulk bar lists Optimize SEO, Generate SEO titles and descriptions and Run
  SEO Audit for users allowed to run them (same capability checks as
  `BulkActions::add_bulk_actions()`).
- Optimize SEO opens the same optimize scope dialog as on the Posts list.
- Generate SEO titles and descriptions opens the same dialog (or the Connect
  dialog when the site is not connected) and the review flow.
- Run SEO Audit queues one audit job per selected article and shows the same
  notice text as the Posts list.
- After any of them finishes or is queued, the affected rows refresh.

### US5: SEO filter in the KB Articles app
- The filter bar has an "SEO" dropdown with: Missing focus keyword, Missing meta
  description, Low SEO score (under 40), No SEO title.
- Choosing one filters the list server side, works with search, status, category,
  tag and author filters, and keeps pagination counts right.
- The choice is in the app URL, so reload and back/forward keep it.

### US6: Drawer triggers in the KB Articles app
- Clicking the score chip, or the "Edit SEO" row action, opens the Statute SEO
  drawer for that article over the app, without navigating.
- After a save in the drawer, that row's SEO cells refresh.

### US7: SEO in the KB Categories and Tags apps
- Both apps show an "SEO" column with an "Edit SEO" button that opens the drawer
  for the term (type `term`), as on core term screens.
- Visible by default; hideable if the app has a column picker.

### US8: Other plugins can extend the KB apps
- The KB extension API is documented in KB's developer docs, with a minimal
  example plugin in the docs.
- A plugin can add columns, filters, bulk actions and row actions to each of the
  three apps without touching KB code.

## Technical Architecture

### Part A: Licensio KB 1.1.0 extension API

#### Detection
- Constant `LICENSIO_KB_EXTENSIONS_API` (int, starts at `1`). Consumers check it
  instead of the plugin version.

#### PHP registry
- Class `Licensio_KB_Extensions` (one per request), filled on the action
  `licensio_kb_register_extensions` (passes the registry; fires on `admin_init`
  and `rest_api_init`).
- Screens: `articles`, `categories`, `tags`.
- Methods (each validates and namespaces keys; a key is `{namespace}/{name}`):
  - `add_column( $screen, $key, array $args )`: `label`, `group`,
    `default_visible` (bool), `sortable` (bool), `position` (`after` a core
    column key, default end), `capability` (optional).
  - `add_filter( $screen, $key, array $args )`: `label`, `options`
    (value => label), `query_arg` (the URL arg core screens use, for example
    `seo_filter`, so the redirect can map it).
  - `add_bulk_action( $screen, $key, array $args )`: `label`, `capability`.
  - `add_row_action( $screen, $key, array $args )`: `label`, `capability`.
- The registry is localised into each app's config (`window.licensioKbArticles`,
  and the categories and tags equivalents) under `extensions`, filtered by the
  current user's capabilities.

#### REST changes
- Row data: articles controller `prepare_items()` runs
  `apply_filters( 'licensio_kb_article_extension_data', array(), WP_Post $post, array $column_keys )`
  per row and returns it as `extensions` (keyed by column key). It is called
  only for visible extension columns, and the controller offers a batch hook,
  `licensio_kb_article_extension_data_batch( array $data, WP_Post[] $posts, array $column_keys )`,
  so consumers can prime caches with one query per page.
- The same pair exists for terms: `licensio_kb_term_extension_data` and its
  `_batch` variant, used by the categories and tags controllers.
- Filters: the list endpoint accepts `ext_filters[{key}]=value` and runs
  `apply_filters( 'licensio_kb_articles_query_args', array $args, array $ext_filters, WP_REST_Request $request )`
  before `WP_Query`, so counts and pagination stay right.
- Sorting: `orderby` accepts sortable extension column keys; the consumer maps
  them in `licensio_kb_articles_query_args`.
- Preferences: column validation (`COLUMNS` / `DEFAULT_COLUMNS`) accepts
  registered extension column keys; defaults add the `default_visible` ones.
  Unknown keys in saved preferences (an extension was deactivated) are dropped
  silently.
- Single-row refresh: `GET /licensio-kb/v1/articles?include=1,2,3` (or the
  existing equivalent) returns just those rows.

#### Redirect
- `article_list_redirect()` maps each registered filter's `query_arg` (for
  example `seo_filter=missing_meta`) to the app's `ext_filters[...]` URL state,
  instead of dropping it.

#### JS extension registry
- Global `window.licensioKb.extensions` (created by a tiny shared script that
  the three apps depend on), with:
  - `register( screen, definition )`, where `definition` is
    `{ columns: { key: { render( el, row, ctx ) => cleanup? } }, bulkActions: { key: { run( ids, ctx ) } }, rowActions: { key: { run( row, ctx ) } } }`.
  - `ctx` gives `refresh( ids? )`, `clearSelection()`, `screen`, `rest` (nonce and
    root).
- Columns render into a plain container element the app owns; the app calls the
  cleanup when the row unmounts or re-renders.
- PHP declares labels and visibility; JS supplies behaviour. A column or action
  declared in PHP with no JS handler shows the cell's `extensions[key].text`
  fallback, or is hidden for actions.
- Extension scripts enqueue on `do_action( 'licensio_kb_enqueue_app_extensions', $screen, $hook_suffix )`,
  fired after the app's script is registered, so they can depend on it.
- Filter dropdowns are rendered by KB from the PHP declaration (no JS needed).

### Part B: Statute SEO integration

#### Tracking
- `TrackedPostTypes`: when KB is active (`post_type_exists( 'licensio_article' )`
  after init) and the stored list is the untouched default, `get()` adds
  `licensio_article`. `get_raw()` (pre-init) also adds it when KB's main class or
  constant is defined, so list table hooks register for it. The settings field
  default reflects the same list.
- Impact check required: the queue, scores, audit, sitemap, link counter, broken
  link scan, llms.txt and instant indexing all read this list.

#### Link targets
- New `src/PHP/Integrations/LicensioKb/ListUrls.php`: builds the list URL for a
  tracked post type and an `seo_filter` key:
  - Every type, KB articles included: `edit.php?post_type=<type>&seo_filter=<key>`.
    On KB 1.1.0+ KB's redirect maps the registered `seo_filter` query arg into
    its Articles app (KB #154); on KB 1.0.0 the link lands unfiltered. There is
    no version branching.
- The admin config exposes these per tracked type (`listUrls`), and
  `Dashboard.vue` `fixUrl()` uses them instead of building the URL itself.

#### Shared SEO filter query
- Move the meta query for each `seo_filter` key out of `PostListFilters` into a
  service (`src/PHP/Services/SeoFilterQuery.php`) used by both `PostListFilters`
  and the KB query args filter, so both lists filter identically.

#### KB 1.1.0 integration (only when `LICENSIO_KB_EXTENSIONS_API >= 1`)
- `src/PHP/Integrations/LicensioKb/LicensioKbIntegration.php`: registers on
  `licensio_kb_register_extensions` when `licensio_article` is tracked:
  - Articles: columns `statute-seo/score` (sortable), `statute-seo/title`,
    `statute-seo/desc`, `statute-seo/details`, `statute-seo/links`, all
    `default_visible`; filter `statute-seo/seo` with `query_arg` `seo_filter`
    and the four keys from `PostListFilters::filter_labels()`; bulk actions
    `statute-seo/optimize`, `statute-seo/meta`, `statute-seo/audit` with the
    `BulkActions` capability rules; row action `statute-seo/edit` ("Edit SEO").
  - Categories and Tags: column `statute-seo/seo` and row action
    `statute-seo/edit`, when the taxonomy has Statute SEO term meta.
- `ArticleExtensionData.php`: fills `licensio_kb_article_extension_data_batch`
  from the same sources as `PostListTableColumns`, `ScoreChipRenderer` and
  `LinkCountColumn` (one meta query per page; no per-row queries).
- `ArticleQueryArgs.php`: maps `ext_filters['statute-seo/seo']` through
  `SeoFilterQuery`, and `orderby=statute-seo/score` to the score meta sort used by
  `PostListTableColumns::handle_sort_by_score()`.
- Bulk audit: `BulkActions` queues `RunAuditJob` from a list table handler. Add a
  thin REST route (or reuse an existing one in `SiteAuditController`) that takes
  post IDs, checks the same capability and queues the same jobs, so the KB bulk
  action can call it.
- Assets: on `licensio_kb_enqueue_app_extensions`, enqueue the SEO drawer bundle
  (the same one core list screens get) and a new entry
  `assets/js/integrations/licensio-kb.js` that:
  - mounts `ScoreChip` and the title, desc, details and links cells into the
    column containers;
  - runs bulk actions through the existing `openBulkOptimize( ids )` /
    `openBulkMeta( ids )` / the bulk audit route, then `ctx.refresh( ids )`;
  - dispatches `statute-seo:open` `{ id, type: 'post' | 'term' }` for the
    score chip and row actions;
  - listens for `statute-seo:saved` and calls `ctx.refresh( [ id ] )`.
- Drawer styles: the KB apps mount outside `.statute-seo-app-container`; check
  every component used in cells renders correctly under
  `#statute-seo-drawer-root` and the KB app root (the score chip fix in #453 is
  the precedent).

## User Interface

- **KB Articles app:** five Statute SEO columns (grouped "Statute SEO" in the
  column picker), an "SEO" dropdown in the filter bar, three Statute SEO entries
  in the bulk bar, an "Edit SEO" row action, and the clickable score chip.
- **KB Categories and Tags apps:** an "SEO" column with an "Edit SEO" button.
- **Classic screens** (KB's classic screens setting on): Statute SEO's
  existing Posts-list style columns, bulk actions, filter and triggers.
- **Dashboard:** Fix links use the plain core URL; KB 1.1.0 carries the filter
  into its app.

## Security Considerations

- Every extension column, filter, bulk action and row action carries a
  capability; KB enforces it when localising and in REST; Statute SEO checks
  again in its own REST routes and data providers.
- `ext_filters` values are sanitised with `sanitize_key()` and must match a
  registered option; unknown values are ignored.
- Extension row data is escaped by the renderer (text fallback is
  text-only; JS renderers use text nodes or Vue).
- REST routes keep nonce auth; no new public routes.

## Performance Requirements

- Extension data loads in one batch per page (target: at most 3 extra queries
  per Articles page of 20 to 100 rows, whatever the row count).
- Extension data is computed only for visible extension columns.
- Single-row refresh after a drawer save fetches one row, not the page.
- No Statute SEO assets load on KB screens unless `licensio_article` is tracked.

## Implementation Phases

Each phase is shippable and tested before the next.

1. **Statute SEO: tracking and fix links.** Auto-track `licensio_article`;
   `ListUrls` with the plain core URL; `SeoFilterQuery` service; Dashboard uses
   `listUrls`. Verify: tracked by default when nothing is saved, a saved list
   wins, and Fix links use the plain URL.
2. **KB 1.1.0: extension API, Articles app.** Registry, localisation,
   `extensions` row data and batch hook, `ext_filters` and query args filter,
   sortable extension columns, preferences, redirect mapping, JS registry, the
   `licensio_kb_enqueue_app_extensions` action, docs and an example. Verify with
   the example extension and KB's Playwright tests.
3. **KB 1.1.0: Categories and Tags apps.** The same API for the two term apps.
4. **Statute SEO: Articles app integration.** Registration, data provider, query
   args, bulk audit route, the `licensio-kb.js` entry, drawer and refresh wiring.
   Verify every US3 to US6 criterion on a KB 1.1.0 site.
5. **Statute SEO: Categories and Tags integration** (US7).

## Testing Requirements

- **Statute SEO PHPUnit:**
  - `TrackedPostTypes` defaults with and without KB, and with a saved list.
  - `ListUrls` for every branch.
  - `SeoFilterQuery` keys.
  - The data provider (query count, capability), the query args mapping and the
    bulk audit route (capability, queued jobs).
- **Statute SEO Vitest:** `licensio-kb.js` registers the expected handlers;
  bulk actions call the existing dialogs; `statute-seo:saved` triggers
  `refresh`.
- **KB PHPUnit:**
  - Registry validation.
  - Capability filtering in localisation.
  - `ext_filters` sanitising and the query args filter.
  - Preferences with extension keys, including dropping a removed extension's
    keys.
  - Redirect mapping of a registered `query_arg`.
- **KB Playwright:** the example extension's column, filter, bulk action and row
  action in all three apps.
- **Manual, both plugins on an echowp site:**
  - KB 1.0.0 + Statute SEO: US1 and US2 through the classic fallback.
  - KB 1.1.0 + Statute SEO: US1 to US7, plus KB's classic screens setting on.
  - Statute SEO deactivated: the KB apps have no leftover columns, and saved
    preferences still load.

## Open Questions

- Whether `SiteAuditController` already has a route that queues per-post audits
  for given IDs; if so, reuse it instead of adding one (to confirm in phase 4).
