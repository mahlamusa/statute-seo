---
title: Add your own sitemap
slug: sitemap-providers
category: developers
category_title: Developers
tags: [hooks, sitemap]
order: 5
excerpt: Register an extra XML sitemap in the Statute SEO sitemap index with statute_seo_sitemap_providers, and change individual sitemap entries with statute_seo_sitemap_url_entry and statute_seo_sitemap_namespaces.
plan: free
screenshots: []
updated: 2026-11-14
---

Statute SEO's sitemap index (`/sitemap_index.xml`) lists one sitemap per post type, taxonomy and, optionally, authors. Three filters let you go further: register a whole sitemap of your own that is listed in the index, add XML namespaces, and change or drop single URL entries.

All three need the **Sitemap** module. It is on by default on a new install; if a site owner switched it off, switch it back on in **Statute SEO > Modules**. Without it, no sitemap URL is served and none of these filters run.

## statute_seo_sitemap_providers (filter)

```php
$providers = apply_filters( 'statute_seo_sitemap_providers', array() );
```

- **Since:** 1.0.0
- **Parameters:**
  - `$providers` (array) Map of `slug => provider`. Empty unless an add-on has registered one.
- **Returns:** (array) The map with your provider added.
- **Fires:** when the sitemap index is built and when a provider sitemap URL is requested.

Each provider is an array:

| Key | Type | Required | Meaning |
|---|---|---|---|
| `generate` | callable | yes | Returns the full sitemap XML as a string (from `<?xml` to `</urlset>`). Return anything other than a string to send a 404. |
| `is_enabled` | callable | no | Returns `true` when the sitemap should exist. Missing means always enabled. When it returns `false`, the sitemap leaves the index and its URL returns a 404. |
| `lastmod` | callable | no | Returns the `<lastmod>` value for the index entry (W3C date, for example `gmdate( 'c' )`). Missing or empty means the current time. |

The slug becomes the URL: a provider registered as `events` is served at `/events-sitemap.xml` and listed in the index under that address. Slugs must be lowercase letters, numbers, `-` or `_` (exactly what `sanitize_key()` returns); others are dropped, as are providers without a callable `generate`.

Statute SEO already has a rewrite rule for `/{slug}-sitemap.xml`, so you do not need to flush rewrite rules when you add a provider. With plain permalinks the provider is served, and listed in the index, at `/?statute_seo_sitemap_provider={slug}` instead. The sitemap is sent with `Content-Type: application/xml` and `X-Robots-Tag: noindex, follow`.

**Caching.** The XML your `generate` callback returns is cached for 12 hours, like the built-in sitemaps. The cache is cleared whenever a post, term or user is saved or deleted, and when any plugin is activated or deactivated. `is_enabled` is checked before the cache, so switching a provider off takes effect straight away.

### Example: a sitemap for events stored in a custom table

```php
add_filter(
    'statute_seo_sitemap_providers',
    function ( $providers ) {
        $providers['events'] = array(
            'generate'   => 'my_events_sitemap_xml',
            'is_enabled' => function () {
                return (bool) get_option( 'my_events_enabled', true );
            },
            'lastmod'    => function () {
                return gmdate( 'c', (int) get_option( 'my_events_last_change', time() ) );
            },
        );
        return $providers;
    }
);

function my_events_sitemap_xml() {
    $events = my_get_public_events(); // Your own query: array of [ 'url' => ..., 'updated' => timestamp ].

    $xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
    foreach ( $events as $event ) {
        $xml .= "\t<url>\n";
        $xml .= "\t\t<loc>" . esc_url( $event['url'] ) . "</loc>\n";
        $xml .= "\t\t<lastmod>" . gmdate( 'c', $event['updated'] ) . "</lastmod>\n";
        $xml .= "\t</url>\n";
    }
    $xml .= '</urlset>';

    return $xml;
}
```

The index then contains `https://example.com/events-sitemap.xml`. If your events are a normal public post type, you do not need a provider: tick the post type in **Statute SEO > Settings > Optimization > Post types** and it gets its own sitemap.

## statute_seo_sitemap_url_entry (filter)

```php
$url = apply_filters( 'statute_seo_sitemap_url_entry', $url, $context );
```

- **Since:** 1.0.0
- **Parameters:**
  - `$url` (array) The entry about to be written:
    - `loc` (string) Page URL.
    - `lastmod` (string) Last modified date, ISO 8601.
    - `images` (array, optional) Present when **Include images** is on: list of `array( 'loc' => string, 'title' => string )`; `title` is only set for the featured image.
    - `alternates` (array, optional) Present when a supported translation plugin is active: map of `locale => URL`, written as `xhtml:link` elements.
    - `type`, `object_id`, `taxonomy` Same as in `$context`.
  - `$context` (array) `type` (`post`, `term` or `author`), `object_id` (int, the post, term or user ID) and `taxonomy` (string, terms only, otherwise empty).
- **Returns:** (array) The entry. Return a non-array, or an array without `loc`, to leave the URL out.
- **Fires:** for every URL in the built-in post type, taxonomy and author sitemaps, when that sitemap is generated (not on every request, because of the 12-hour cache). It does not run for provider sitemaps; those write their own XML.

Statute SEO's multilingual support uses this filter to add the `alternates` key.

### Example: leave out posts in a "members only" category

```php
add_filter(
    'statute_seo_sitemap_url_entry',
    function ( $url, $context ) {
        if ( 'post' === $context['type'] && has_category( 'members-only', $context['object_id'] ) ) {
            return false;
        }
        return $url;
    },
    10,
    2
);
```

For one-off exclusions, site owners can use the **Exclude posts** and **Exclude terms** settings or the per-post sitemap switch instead; noindexed posts are left out automatically.

## statute_seo_sitemap_namespaces (filter)

```php
$namespaces = apply_filters( 'statute_seo_sitemap_namespaces', $namespaces );
```

- **Since:** 1.0.0
- **Parameters:**
  - `$namespaces` (array) Map of `prefix => namespace URI` added to the `<urlset>` tag of the built-in sitemaps. Contains `image` when **Include images** is on, and `xhtml` when a supported translation plugin is active.
- **Returns:** (array) The map. Entries with an empty prefix or URI are skipped.
- **Fires:** each time a built-in post type, taxonomy or author sitemap is generated.

Adding a namespace only declares it. The built-in sitemaps write only `loc`, `lastmod`, image and `xhtml:link` elements, so extra keys you add to an entry with `statute_seo_sitemap_url_entry` are not printed. For a sitemap with other elements (news, video), register a provider and write the XML yourself.

### Example

```php
add_filter(
    'statute_seo_sitemap_namespaces',
    function ( $namespaces ) {
        $namespaces['xsi'] = 'http://www.w3.org/2001/XMLSchema-instance';
        return $namespaces;
    }
);
```

## Related

- [Set up XML sitemaps](../sitemaps-and-indexing/01-xml-sitemaps.md)
- [Leave content out of your sitemap](../sitemaps-and-indexing/02-exclude-from-sitemap.md)
- [Multilingual, Cloud, jobs, email and admin hooks](07-integration-hooks.md)
