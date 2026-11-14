---
title: Breadcrumbs template tag and filter
slug: breadcrumbs-for-developers
category: developers
category_title: Developers
tags: [hooks, breadcrumbs]
order: 4
excerpt: Print Statute SEO breadcrumbs with statute_seo_breadcrumbs() or the [statute_seo_breadcrumbs] shortcode, style the markup, and change the trail with the statute_seo_breadcrumbs_items filter.
plan: free
screenshots: []
updated: 2026-11-14
---

Statute SEO builds one breadcrumb trail per page and uses it twice: for the visible breadcrumbs your theme prints, and for the BreadcrumbList node in the JSON-LD graph. This article covers the template function, the shortcode, the HTML they print and the filter that changes the trail.

Breadcrumbs need no module. They are on by default; site owners switch them off under **Statute SEO > Settings > General > Breadcrumbs**, and set the separator, the home URL and the home label there.

## statute_seo_breadcrumbs() (template function)

```php
function statute_seo_breadcrumbs( $echo_output = true )
```

- **Since:** 1.0.0
- **Parameters:**
  - `$echo_output` (bool) Optional. `true` (default) prints the HTML and also returns it; `false` only returns it.
- **Returns:** (string) The breadcrumb HTML, or an empty string when breadcrumbs are switched off in the settings or the trail has fewer than two items (for example on the front page).

Wrap the call in `function_exists()` so your theme keeps working if the plugin is deactivated:

```php
<?php if ( function_exists( 'statute_seo_breadcrumbs' ) ) : ?>
    <div class="site-breadcrumbs">
        <?php statute_seo_breadcrumbs(); ?>
    </div>
<?php endif; ?>
```

Return the HTML instead of printing it:

```php
$crumbs = function_exists( 'statute_seo_breadcrumbs' ) ? statute_seo_breadcrumbs( false ) : '';
```

## [statute_seo_breadcrumbs] (shortcode)

```
[statute_seo_breadcrumbs]
```

- **Since:** 1.0.0
- **Attributes:** none. The shortcode reads the same settings as the template function.
- **Output:** the same HTML as `statute_seo_breadcrumbs( false )`.

Use it in a Shortcode block, a classic widget, or a block theme template part. In PHP you can also run `echo do_shortcode( '[statute_seo_breadcrumbs]' );`, but the template function is simpler.

## The HTML

```html
<nav class="statute-seo-breadcrumbs" aria-label="Breadcrumbs">
    <a href="https://example.com/">Home</a>
    <span class="statute-seo-breadcrumbs-separator">-</span>
    <a href="https://example.com/category/news/">News</a>
    <span class="statute-seo-breadcrumbs-separator">-</span>
    <span class="statute-seo-breadcrumbs-current">Post title</span>
</nav>
```

The plugin ships no breadcrumb CSS. Style the three classes in your theme:

```css
.statute-seo-breadcrumbs { font-size: 0.875rem; margin-bottom: 1rem; }
.statute-seo-breadcrumbs-separator { margin: 0 0.4em; opacity: 0.6; }
.statute-seo-breadcrumbs-current { font-weight: 600; }
```

## How the trail is built

| Page | Trail |
|---|---|
| Front page | Home only, so nothing is printed |
| Post | Home > parent categories > primary category > post. The primary category is the one chosen in the SEO drawer (**Advanced** tab, **Primary category**) or imported from another SEO plugin, stored in `_statute_seo_primary_term_category`; without one, the first category is used. The same primary category is used for the `%category%` permalink tag (through the core `post_link_category` filter) and the `%primary_category%` template variable. |
| Page | Home > parent pages > page |
| Other post types | Home > post type archive (if it has one) > primary term (or the first term) of the first public hierarchical taxonomy, with its parents > parent posts (hierarchical post types) > item |
| Category, tag, taxonomy term | Home > parent terms > term |
| Post type archive | Home > archive |
| Author | Home > author's display name |
| Search results | Home > "Search: {query}" |
| 404, date archives | Home > "Not Found" or the date (with an empty `url`) |

An item's label comes from the **Breadcrumb title** saved on the post or term (meta key `_statute_seo_breadcrumb_title`) and falls back to its normal title.

## statute_seo_breadcrumbs_items (filter)

```php
$items = apply_filters( 'statute_seo_breadcrumbs_items', $items );
```

- **Since:** 1.0.0
- **Parameters:**
  - `$items` (array[]) The trail, in order from Home to the current page. Each item is `array( 'name' => string, 'url' => string )`. The last item is the current page; its `url` is used in the JSON-LD but not linked in the HTML.
- **Returns:** (array[]) The trail.
- **Fires:** once per request, the first time the trail is needed (by the JSON-LD, the template function or the shortcode). The result is cached for the rest of the request, so your filter must not depend on where it is called from.

Two things to know:

- The filter does not run on the front page; the trail there is always just Home.
- The filtered trail feeds both the visible breadcrumbs and the BreadcrumbList schema. When **Breadcrumbs** is switched off in **Settings > General**, no BreadcrumbList is printed either.

Labels are escaped on output, so pass plain text.

### Example: add a "Blog" item before post categories

```php
add_filter(
    'statute_seo_breadcrumbs_items',
    function ( $items ) {
        if ( is_singular( 'post' ) && count( $items ) > 1 ) {
            array_splice(
                $items,
                1,
                0,
                array(
                    array(
                        'name' => 'Blog',
                        'url'  => get_permalink( get_option( 'page_for_posts' ) ),
                    ),
                )
            );
        }
        return $items;
    }
);
```

### Example: shorten long product names in the trail

```php
add_filter(
    'statute_seo_breadcrumbs_items',
    function ( $items ) {
        $last = count( $items ) - 1;
        if ( is_singular( 'product' ) && $last > 0 ) {
            $items[ $last ]['name'] = wp_trim_words( $items[ $last ]['name'], 5, '…' );
        }
        return $items;
    }
);
```

## Related

- [Add breadcrumbs to your theme](../titles-meta-and-schema/11-breadcrumbs.md)
- [Change or extend the JSON-LD graph](03-schema-graph-filter.md)
- [Meta keys and options reference](08-data-reference.md)
