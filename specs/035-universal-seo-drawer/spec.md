# 035 — Universal SEO Drawer

Replace the React PluginSidebar, post metaboxes, and the per-block AI toolbar
button with a single Vue 3 side-drawer that opens from every admin surface
(post lists, term lists, user list, classic editor, block editor) and edits the
same SEO meta exposed by the WordPress REST API.

The drawer follows SureRank's "one mount, many triggers" architecture:
exactly one Vue app is mounted on the page; every trigger dispatches a DOM
`CustomEvent` carrying `{ id, type }` and the app handles the rest.

## Decisions (locked with user)

| Decision | Value |
|---|---|
| Version for `@since` | `1.0.0` |
| Presentation | Side drawer, slides in from the right |
| Stack | Pure Vue 3 + Pinia + ant-design-vue (no React shim) |
| In-editor triggers | Header icon only — `PluginDocumentSettingPanel` dropped |
| AI tab scope | Single "generate SEO copy" button per post (no per-field optimize) |
| Content Writer block toolbar button | Removed; AI folded into drawer |
| v1 surfaces | Block editor, classic editor, post lists, term lists, user list + user profile |
| Term + user data | Storage already registered; new `TermController` + `UserController` REST mirror `ContentController` shape |

## Architecture

```
                  ┌────────────────────────────────┐
                  │  Vue 3 App (one instance)      │
                  │  mounted into                  │
                  │  #seo-maestro-drawer-root      │
                  │                                │
                  │  Pinia store:                  │
                  │    isOpen, activeObject,       │
                  │    fields, dirty, score        │
                  └──────────────▲─────────────────┘
                                 │  CustomEvent('seo-maestro:open',
                                 │   {detail:{id,type}})
                                 │
   ┌─────────────────────────────┴─────────────────────────────┐
   │                                                            │
   ▼                ▼                ▼                ▼          ▼
Block editor   Classic editor   Post list rows   Term list rows  User list
trigger Vue    PHP-rendered     PHP-rendered     PHP-rendered    PHP-rendered
(MutationObs   button +         buttons +        buttons +       buttons +
 -mounted)     delegated JS     delegated JS     delegated JS    delegated JS
```

### Save flow

1. User edits → store marks field dirty.
2. Save button → POST to `/seo-maestro/v1/{posts|terms|users}/{id}`.
3. On success, dispatch `seo-maestro:saved` `{ detail: { id, type } }`.
4. PHP-rendered list columns (post/term/user) listen for that event via
   delegated JS and refresh their badges by re-querying the REST endpoint.

## Files

### New

```
assets/js/seo-drawer/
  main.js                       bootstrap + open/close event listeners
  App.vue                       drawer shell (a-drawer placement="right")
  store.js                      Pinia: isOpen, activeObject, fields, dirty, score
  api.js                        REST client (fetch + nonce)
  composables/
    useScore.js                 score fetch (post only)
    useOptimize.js              whole-post AI optimize call
  tabs/
    GeneralTab.vue              title, meta description, focus keywords
    SocialTab.vue               OG + Twitter fields + previews
    AdvancedTab.vue             canonical, robots, H1, geo, pillar
    SchemaTab.vue               schema type select + JSON-LD preview
    AiTab.vue                   single "generate SEO copy" button (post only)
  triggers/
    gutenberg.js                Vue micro-app, MutationObserver-mounted in editor header
    classic.js                  delegated click handler for classic edit screens
    list.js                     delegated click handler for list table rows

src/PHP/Admin/
  ClassicEditorTrigger.php      edit_form_after_title -> trigger button
  TermListTableColumns.php      manage_edit-{tax}_columns + custom column
  UserListTableColumns.php      manage_users_columns + show_user_profile

src/PHP/REST/
  TermController.php            GET/POST /seo-maestro/v1/terms/(?P<id>\d+)
  UserController.php            GET/POST /seo-maestro/v1/users/(?P<id>\d+)

specs/035-universal-seo-drawer/spec.md   this document
```

### Modified

```
src/PHP/Plugin.php              wire new triggers + REST controllers,
                                drop PostMetaBox/RichSnippetMetaBox
src/PHP/Admin.php               replace editor-seo-panel enqueue with
                                seo-maestro-drawer (loaded on listing/edit
                                screens + block editor)
src/PHP/Admin/PostListTableColumns.php
                                COL_DETAILS column renders trigger button
                                with data-id/data-type
vite.config.js                  drop 'editor-seo-panel' input,
                                add 'seo-drawer' input
```

### Deleted

```
src/PHP/Admin/PostMetaBox.php
src/PHP/Admin/RichSnippetMetaBox.php
assets/js/gutenberg/                  (entire directory — every file)
```

## REST API (additions)

| Method | Route | Reads | Writes |
|---|---|---|---|
| GET | `/seo-maestro/v1/terms/(?P<id>\d+)` | All registered term meta keys | — |
| POST | `/seo-maestro/v1/terms/(?P<id>\d+)` | — | All editable term meta keys |
| GET | `/seo-maestro/v1/users/(?P<id>\d+)` | All registered user meta keys | — |
| POST | `/seo-maestro/v1/users/(?P<id>\d+)` | — | All editable user meta keys |

Permission callbacks: `edit_term` for term routes, `edit_user` for user routes.

All existing `/seo-maestro/v1/posts/...` routes are unchanged.

## Trigger contract

Anywhere in the page:

```js
window.dispatchEvent(new CustomEvent('seo-maestro:open', {
    detail: { id: 123, type: 'post' | 'term' | 'user' }
}));
```

On save, the drawer dispatches:

```js
window.dispatchEvent(new CustomEvent('seo-maestro:saved', {
    detail: { id, type }
}));
```

## Localized config

`window.seoMaestroDrawer`:

```js
{
    restUrl: 'https://site.test/wp-json/seo-maestro/v1/',
    nonce: '...',
    allowedPostTypes: ['post', 'page'],
    allowedTaxonomies: ['category', 'post_tag'],
    titleMax: 60,
    descriptionMax: 160,
    schemaTypeOptions: [...],
    homeUrl: 'https://site.test/',
    siteName: 'Site',
}
```

## Out of scope (deferred)

- Per-field AI optimize buttons in GeneralTab (user picked "Single 'generate
  SEO copy' pane" — those buttons hit a route that doesn't exist anyway).
- Audit/score subscription to post-save events (the React hook polled twice
  with setTimeout — flaky pattern; the drawer fetches the score on open and
  on explicit "Run Audit" instead).
- Live SERP/social previews with image upload widget — show URL inputs only;
  the existing PHP frontend output reads the meta the same way.
- Admin-bar frontend trigger.
- WooCommerce product variations or other CPT-specific UI extensions.
