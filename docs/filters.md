# SEO Maestro — Extension filters

Use these `apply_filters` hooks to customise SEO Maestro behaviour from a theme or companion plugin.

All filters are defined in `src/PHP/`. Citations below point at the canonical use site so you can read surrounding context.

## Front-end output

### `seo_maestro_title_parts`
**Filters:** the array of title parts (`title`, `site`, `separator`) before they are joined to produce the `<title>` tag.
**Site:** `src/PHP/Frontend/MetaOutput.php:69`
**Use case:** localise the separator, add a category prefix, or remove the site name on specific templates.
```php
add_filter( 'seo_maestro_title_parts', function ( $parts ) {
    if ( is_singular( 'product' ) ) {
        unset( $parts['site'] );
    }
    return $parts;
} );
```

### `seo_maestro_robots_directives`
**Filters:** the list of directives the plugin contributes to the `wp_robots` filter (e.g. `noindex`, `nofollow`).
**Site:** `src/PHP/Frontend/RobotsOutput.php:176`
**Use case:** force `noindex` on staging environments, or strip `noimageindex` from images you actually want indexed.

### `seo_maestro_schema_graph`
**Filters:** the entire JSON-LD graph (an array of `@type` entries) right before it is emitted as `<script type="application/ld+json">`.
**Site:** `src/PHP/Frontend/SchemaOutput.php:100`
**Use case:** append a custom schema type (e.g. `LocalBusiness`) or strip a default one. Lets your code remove `WebSite` schema entirely if you'd rather emit it yourself.

### `seo_maestro/breadcrumbs/items`
**Filters:** the list of breadcrumb items (`[ 'name', 'url' ]`) before rendering as HTML or used inside `BreadcrumbList` JSON-LD.
**Site:** `src/PHP/Frontend/Breadcrumbs.php:271`
**Use case:** insert a custom intermediate crumb (e.g. a parent category that isn't in the hierarchy), or strip an entry on specific templates.
```php
add_filter( 'seo_maestro/breadcrumbs/items', function ( $items ) {
    if ( is_singular( 'product' ) ) {
        array_splice( $items, 1, 0, array(
            array(
                'name' => 'Shop',
                'url'  => home_url( '/shop/' ),
            ),
        ) );
    }
    return $items;
} );
```

## Content / audit

### `seo_maestro_post_content`
**Filters:** the raw post content string sent to OpenAI when optimising a post, and the content evaluated by `AuditService`.
**Sites:** `src/PHP/Services/OpenAIService.php:109`, `AuditService` via the `seo_maestro_post_content` filter chain.
**Use case:** append ACF / Meta Box / Pods field text to the analysed content. The bundled `AcfIntegration` already does this for ACF fields.

### `seo_maestro/audit/sentiment_words`
**Filters:** the word list used to score "sentiment" / emotional pull of titles and content.
**Site:** `src/PHP/Services/AuditService.php:271`
**Use case:** replace the English defaults with your locale's words.

### `seo_maestro/audit/power_words`
**Filters:** the word list used to score "power" / persuasive words in titles.
**Site:** `src/PHP/Services/AuditService.php:281`
**Use case:** same as above — localise or expand.

## Integration / scheduling

### `seo_maestro_ai_audit_allow_callback`
**Filters:** boolean — whether the current REST request is allowed to trigger an AI audit. Returns `false` by default; admins already pass via the cap check.
**Site:** `src/PHP/REST/ContentController.php:626`
**Use case:** allow a custom service-account header to trigger audits from CI without granting it `manage_options`.

### `seo_maestro_content_ai_webhook_url`
**Filters:** the webhook URL the Content AI audit job POSTs to.
**Site:** `src/PHP/Jobs/RunAuditJob.php:108`
**Use case:** point at a staging endpoint, or proxy through your own infrastructure.

### `seo_maestro_rich_snippet_post_types`
**Filters:** the list of post types where the Rich Snippet meta box appears.
**Site:** `src/PHP/Admin/RichSnippetMetaBox.php:51`
**Use case:** enable rich snippet authoring for a custom post type (e.g. `recipe`, `event`).

## Conventions

- Two naming conventions are in use: dotted (`seo_maestro_title_parts`) and slashed (`seo_maestro/breadcrumbs/items`). New filters should prefer the underscored form to match WordPress idioms.
- All filters above are `apply_filters` calls — return the same shape you received; don't transform array to scalar or vice-versa.
