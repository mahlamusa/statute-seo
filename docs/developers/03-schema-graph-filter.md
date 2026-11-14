---
title: Change or extend the JSON-LD graph
slug: schema-graph-filter
category: developers
category_title: Developers
tags: [hooks, schema]
order: 3
excerpt: Statute SEO prints all its structured data as one JSON-LD @graph. The statute_seo_schema_graph filter lets you add, change or remove nodes.
plan: free
screenshots: []
updated: 2026-11-14
---

Statute SEO prints all of its structured data in a single `<script type="application/ld+json">` block that holds one `@graph` array. Every node, from the WebSite node to Product schema, passes through one filter before it is printed, so you can add your own nodes, edit Statute SEO's or remove them.

## statute_seo_schema_graph (filter)

```php
return (array) apply_filters( 'statute_seo_schema_graph', $graph );
```

- **Since:** 1.0.0
- **Parameters:**
  - `$graph` (array[]) A list (numeric array) of schema nodes. Each node is an associative array with at least `@type`, and usually `@id`. Do not add `@context`; Statute SEO wraps the list as `{ "@context": "https://schema.org", "@graph": [...] }`.
- **Returns:** (array[]) The list of nodes. Return an empty array to print no JSON-LD at all.
- **Fires:** once per front-end page, on `statute_seo_head` at priority 10 (see [Filter titles, robots and head output](02-front-end-hooks.md)).

The output is encoded with `wp_json_encode()` using `JSON_UNESCAPED_SLASHES`, `JSON_HEX_TAG` and `JSON_HEX_AMP`, so values cannot break out of the script tag. Pass plain text, not HTML, in string values.

## What is in the graph before your filter

Statute SEO builds the core nodes, then its own features add theirs through this same filter at the default priority 10 (the FAQ node at priority 20). To see and change every node, including those, hook in at priority 21 or later.

| Node | `@id` | When |
|---|---|---|
| WebSite (name and URL, no SearchAction) | `{home}/#website` | Every page |
| Organization or Person | `{home}/#organization` or `{home}/#person` | Every page; type from **Settings > Titles & Meta > Knowledge graph type**. Organization uses the Site Icon as `logo`, and the Facebook page and X (Twitter) profile from the Social settings as `sameAs`. |
| WebPage | `{canonical}#webpage` | Singular pages |
| Article, BlogPosting, NewsArticle or TechArticle | `{canonical}#article` | Every single post (Article, or the type chosen in the SEO drawer while the Rich Snippet module is on; none when the post's type is set to None). Other post types when an article type is chosen for them with the Rich Snippet module on. Web Stories when **Enable Article schema for stories** is on. |
| BreadcrumbList | `{current URL}#breadcrumb` | Any page whose breadcrumb trail has two or more items, while **Breadcrumbs** is on in **Settings > General** |
| Rich Snippet types (Recipe, HowTo, Course, Event, Review, Person, LocalBusiness, SoftwareApplication and others) | `{permalink}#{type}` | Posts with that schema type chosen in the SEO drawer, Rich Snippet module on |
| FAQPage | `{permalink}#faq` | Posts that contain the FAQ group Statute SEO inserts |
| LocalBusiness (or the chosen subtype) | `{home}/#localbusiness` | Local SEO module on and a business name set |
| Product, ItemList | `{permalink}#product`, `{page URL}#productlist` | WooCommerce module on: product pages, shop and product archives |
| QAPage | | bbPress module on: single topics |
| ProfilePage, Group | | BuddyPress module on: member and group pages |

Article schema for posts is core output: it stays when the Rich Snippet module is off. The WebSite node has no SearchAction, because Google retired the sitelinks search box it powered.

## Examples

### Add a node

```php
add_filter(
    'statute_seo_schema_graph',
    function ( $graph ) {
        if ( is_page( 'contact' ) ) {
            $graph[] = array(
                '@type'    => 'ContactPage',
                '@id'      => get_permalink() . '#contactpage',
                'url'      => get_permalink(),
                'name'     => 'Contact us',
                'isPartOf' => array( '@id' => home_url( '/#website' ) ),
            );
        }
        return $graph;
    }
);
```

Link your node to Statute SEO's nodes by `@id`, as `isPartOf` does above, so search engines read the graph as one connected description of the page.

### Change a property on an existing node

```php
add_filter(
    'statute_seo_schema_graph',
    function ( $graph ) {
        foreach ( $graph as $i => $node ) {
            if ( isset( $node['@type'] ) && 'Organization' === $node['@type'] ) {
                $graph[ $i ]['sameAs'] = array(
                    'https://www.linkedin.com/company/example',
                    'https://www.youtube.com/@example',
                );
            }
        }
        return $graph;
    },
    21
);
```

### Remove a node type

```php
add_filter(
    'statute_seo_schema_graph',
    function ( $graph ) {
        return array_values(
            array_filter(
                $graph,
                function ( $node ) {
                    return ! ( isset( $node['@type'] ) && 'BreadcrumbList' === $node['@type'] );
                }
            )
        );
    },
    21
);
```

Keep the result a list (`array_values()`), otherwise the JSON encodes `@graph` as an object.

### Switch off Statute SEO's JSON-LD on one post type

```php
add_filter(
    'statute_seo_schema_graph',
    function ( $graph ) {
        return is_singular( 'landing_page' ) ? array() : $graph;
    },
    99
);
```

## Tips

- Test the result with Google's Rich Results Test or the Schema Markup Validator after any change.
- The breadcrumb trail used for BreadcrumbList is the same one the breadcrumb shortcode prints, so changes made with `statute_seo_breadcrumbs_items` show in both. See [Breadcrumbs template tag and filter](04-breadcrumbs-for-developers.md).

## Related

- [Structured data Statute SEO adds](../titles-meta-and-schema/08-structured-data-overview.md)
- [Choose a schema type for a post](../titles-meta-and-schema/09-schema-types-per-post.md)
- [Filter titles, robots and head output](02-front-end-hooks.md)
