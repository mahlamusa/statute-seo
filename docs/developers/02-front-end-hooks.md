---
title: Filter titles, robots and head output
slug: front-end-hooks
category: developers
category_title: Developers
tags: [hooks, titles, robots]
order: 2
excerpt: Use statute_seo_head and statute_seo_robots_directives, plus the core title filters, to add tags to the head, change the document title and add robots directives.
plan: free
screenshots: []
updated: 2026-11-14
---

Two Statute SEO hooks control what it prints in the page head: an action that wraps all head output and a filter for robots directives. The document title goes through the core WordPress title filters. Add the examples below to a small plugin or your theme's `functions.php`.

## statute_seo_head (action)

```php
do_action( 'statute_seo_head' );
```

- **Since:** 1.0.0
- **Parameters:** none.
- **Fires:** on every front-end page, from `wp_head` at priority 1. It also fires from `amp_post_template_head` (AMP plugin, Reader mode with the classic templates, while the AMP module is on) and from `web_stories_story_head` at priority 99 (Web Stories), so tags you add here appear on those pages too.

Statute SEO's own output is attached to this action at these priorities: robots fallback 1 (WordPress older than 5.7 only), JSON-LD 10, meta description, canonical and verification tags 20, Open Graph 25, Twitter cards 30, `hreflang` 90. Pick a priority to place your tag between them.

### Errors in head output

Head output is printed after the response headers are sent, so an uncaught error there would end the page with a 200 status right after the half-printed tag. To prevent that, Statute SEO collects the output before printing it:

- Everything printed on `statute_seo_head`, including your callbacks, is buffered as one block. If any callback throws an exception or error, the whole block is dropped, so none of the Statute SEO head tags are printed on that request, and the rest of the page renders normally.
- The JSON-LD block is buffered on its own too, so an error while building the schema graph drops only the JSON-LD.
- The error is written to **Statute SEO > Status & Tools > Logs** with the action `head_output`, status `error`, and the message, file and line. The same error is logged at most once an hour.

Fatal errors PHP cannot catch (running out of memory, a parse error in a file being replaced during a deploy) still end the request, so deploy plugin files atomically. Because one failing callback removes all Statute SEO head tags on that page, catch your own exceptions inside your callback if its output is optional.

### Example: add a tag after the Open Graph tags

```php
add_action(
    'statute_seo_head',
    function () {
        if ( is_singular( 'post' ) ) {
            printf(
                '<meta property="article:publisher" content="%s" />' . "\n",
                esc_url( 'https://www.facebook.com/example' )
            );
        }
    },
    26
);
```

### Example: remove a block of Statute SEO output

Statute SEO's callbacks are methods on objects the plugin creates itself, so you cannot pass the same object to `remove_action()`. Remove them by priority instead:

```php
add_action(
    'wp_head',
    function () {
        global $wp_filter;

        // Drop everything Statute SEO prints at priority 30 (Twitter cards).
        if ( isset( $wp_filter['statute_seo_head'] ) ) {
            $wp_filter['statute_seo_head']->remove_all_filters( 30 );
        }
    },
    0
);
```

## Change the document title

Statute SEO has no title filter of its own (there is no `statute_seo_title_parts` filter): it uses the core WordPress title filters, so use those too.

- **`pre_get_document_title`.** Statute SEO sets the whole title here at priority 999 whenever it has a title for the page: an SEO title written in the SEO drawer, the homepage title, the post type title template from **Settings > Titles & Meta** (used by every post, page and custom post type without an SEO title of its own), or an archive, search, 404 or integration template such as the WooCommerce product title format. To change the final title on every such page, filter `pre_get_document_title` at a priority higher than 999.
- **`document_title_parts`.** WordPress builds the title from its parts only when `pre_get_document_title` returned nothing, that is when Statute SEO has no title of its own for the page (for example a category archive without an SEO title, or a post type whose title template is empty). Statute SEO applies **Capitalize titles** to the parts at priority 999; filter at a lower priority to change the parts before that.

The **Title separator** setting is applied through the core `document_title_separator` filter at priority 999. Nothing is changed when **Settings > Titles & Meta > Rewrite title** is off.

### Example: shorten archive titles

```php
add_filter(
    'document_title_parts',
    function ( $parts ) {
        if ( is_category() ) {
            // Show "Category name" without the tagline.
            unset( $parts['tagline'] );
        }
        return $parts;
    }
);
```

### Example: change the final title everywhere

```php
add_filter(
    'pre_get_document_title',
    function ( $title ) {
        if ( is_singular( 'product' ) && '' !== $title ) {
            return $title . ' | Free delivery';
        }
        return $title;
    },
    1000
);
```

## statute_seo_robots_directives (filter)

```php
return (array) apply_filters( 'statute_seo_robots_directives', array_values( $directives ) );
```

- **Since:** 1.0.0
- **Parameters:**
  - `$directives` (string[]) Directives Statute SEO has worked out for the current page, for example `array( 'noindex', 'nofollow' )` or `array( 'max-snippet:-1' )`. They come from the global robots settings (replaced on the front page by the homepage robots setting when it is set), the advanced robots settings, the robots fields on the post, term or author, and the automatic rules (search results, paginated pages, empty taxonomies, BuddyPress pages). Duplicates and empty values are already removed.
- **Returns:** (string[]) The directives.
- **Fires:** once per page while WordPress builds the robots meta tag (core `wp_robots` filter, priority 10). On WordPress older than 5.7 it fires while Statute SEO prints its own robots tag on `statute_seo_head`.

Each directive you return is added to the core robots array as `directive => true`. The filter adds directives; it cannot remove ones WordPress core or another plugin set elsewhere (for example the `noindex` WordPress adds when **Settings > Reading > Discourage search engines** is ticked). To remove those, filter `wp_robots` at a later priority.

Statute SEO's own integrations use this filter: WooCommerce adds `noindex` to cart, checkout and account pages, bbPress to member profiles, topic tags and forums you choose.

### Example: noindex a custom post type's archive

```php
add_filter(
    'statute_seo_robots_directives',
    function ( $directives ) {
        if ( is_post_type_archive( 'event' ) ) {
            $directives[] = 'noindex';
        }
        return $directives;
    }
);
```

### Example: stop search engines showing a cached copy of private-area pages

```php
add_filter(
    'statute_seo_robots_directives',
    function ( $directives ) {
        if ( is_page( 'members' ) ) {
            $directives[] = 'noarchive';
        }
        return $directives;
    }
);
```

A directive with a value, such as `max-snippet:50`, is printed as written. WordPress already adds `max-image-preview:large` to public pages, so do not add that one again.

## Related

- [Developer overview](01-developer-overview.md)
- [Change or extend the JSON-LD graph](03-schema-graph-filter.md)
- [Title and meta description templates](../titles-meta-and-schema/01-title-and-meta-templates.md)
- [Robots meta and noindex rules](../titles-meta-and-schema/04-robots-meta-and-noindex.md)
