---
title: Multilingual, Cloud, jobs, email and admin hooks
slug: integration-hooks
category: developers
category_title: Developers
tags: [hooks, multilingual, redirects]
order: 7
excerpt: Reference for the remaining Statute SEO hooks - hreflang and translation plugins, redirect matching, the Redirections screen JavaScript hooks, Statute Cloud, background jobs, email reports and the admin screens.
plan: free
screenshots: []
updated: 2026-11-22
---

This article covers the Statute SEO hooks that are not about head output, schema, breadcrumbs, sitemaps or SEO checks. All of them are **Since: 1.0.0**.

- [Multilingual and hreflang](#multilingual-and-hreflang)
- [Content used for analysis](#content-used-for-analysis)
- [Redirects (PHP)](#redirects-php)
- [Redirections screen (JavaScript)](#redirections-screen-javascript)
- [Statute Cloud](#statute-cloud)
- [Background jobs](#background-jobs)
- [Email reports](#email-reports)
- [Admin screens](#admin-screens)

## Multilingual and hreflang

Statute SEO detects one translation plugin per request and uses it for `hreflang` links in the head and `xhtml:link` alternates in the sitemaps. Supported plugins, in the order they are checked: WPML (`wpml`), Polylang (`polylang`), qTranslate-XT (`qtranslate-xt`), Bogo (`bogo`), TranslatePress (`translatepress`), Weglot (`weglot`), GTranslate (`gtranslate`), Linguise (`linguise`). TranslatePress, Weglot, GTranslate and Linguise print their own hreflang, so Statute SEO prints none when one of them is the active provider. MultilingualPress also prints its own hreflang, so Statute SEO does not detect it and prints none on its sites.

### statute_seo_multilingual_provider_priority (filter)

```php
$priority = apply_filters( 'statute_seo_multilingual_provider_priority', self::DEFAULT_PRIORITY );
```

- **Parameters:** `$priority` (string[]) Provider slugs in the order they are tried (the list above).
- **Returns:** (string[]) Slugs in your order. Slugs that are not in the default list are dropped; an empty or invalid result falls back to the default order.
- **Fires:** once per request, the first time the active provider is needed.

Use it when two translation plugins are active and the wrong one wins:

```php
add_filter(
    'statute_seo_multilingual_provider_priority',
    function ( $priority ) {
        return array_merge( array( 'polylang' ), array_diff( $priority, array( 'polylang' ) ) );
    }
);
```

### statute_seo_multilingual_active_provider (filter)

```php
$short_circuit = apply_filters( 'statute_seo_multilingual_active_provider', null );
```

- **Parameters:** `$short_circuit` (null) Always `null`.
- **Returns:** an object implementing `StatuteSeo\Multilingual\ProviderInterface` to use it as the provider for this request, or anything else to let Statute SEO detect one.
- **Fires:** once per request, before detection. The result is kept for the rest of the request.

This is how you connect a translation plugin Statute SEO does not support. Extending `StatuteSeo\Multilingual\AbstractProvider` leaves three methods to write: `is_active()`, `get_slug()` and `get_translations( int $post_id )`. Add `get_term_translations( int $term_id, string $taxonomy )` for term archives, and `get_post_type_archive_translations( string $post_type, int $min_posts )` for post type archives, listing only languages whose archive has at least `$min_posts` published posts (the base class returns no translations for either). Both return a map of BCP-47 locale (for example `fr-FR`) to `array( 'id' => int, 'url' => string )`, including the current language. If your plugin limits queries to the current language in a way an empty `lang` query var does not turn off, override `in_language( string $locale, callable $check ): bool` to run `$check` with your plugin switched to that locale's language; Statute SEO uses it to check whether page 2 and later of a term archive exist in each translation (the base class runs the check as is).

```php
use StatuteSeo\Multilingual\AbstractProvider;

final class My_Translations_Provider extends AbstractProvider {

    public function is_active(): bool {
        return function_exists( 'my_translations_get' );
    }

    public function get_slug(): string {
        return 'my-translations';
    }

    public function get_translations( int $post_id ): array {
        $out = array();
        foreach ( my_translations_get( $post_id ) as $locale => $translated_id ) {
            $out[ $this->normalize_locale( $locale ) ] = array(
                'id'  => (int) $translated_id,
                'url' => (string) get_permalink( $translated_id ),
            );
        }
        return $out;
    }
}

add_filter(
    'statute_seo_multilingual_active_provider',
    function ( $provider ) {
        $mine = new My_Translations_Provider();
        return $mine->is_active() ? $mine : $provider;
    }
);
```

Override `get_current_language()` and `get_default_language()` as well; the defaults return the site language, which also decides the `x-default` link.

### statute_seo_hreflang_links (filter)

```php
$translations = apply_filters( 'statute_seo_hreflang_links', $translations, $context );
```

- **Parameters:**
  - `$translations` (array) Map of `locale => URL` for the current post, term or post type archive. Translations that are noindexed or not publicly viewable are already removed. On page 2 and later of an archive, each URL is already that page of the translation, and translations whose archive has fewer pages are already removed.
  - `$context` (array) `object_id` (int, 0 on a post type archive), `object_type` (`post`, `term` or `post_type_archive`), `provider_slug` (string), and `post_type` (string) on a post type archive.
- **Returns:** (array) The map. Return an empty array to print no hreflang links.
- **Fires:** on `statute_seo_head` at priority 90, on singular pages, term archives and post type archives (post type archives with WPML and Polylang only), when a provider is active, does not print its own hreflang, and the page is not noindexed, including page 2 and later of an archive when paginated pages are noindexed. On page 2 and later it does not fire when no other language has that page. Statute SEO then prints one `<link rel="alternate" hreflang>` per entry and an `x-default` link.

This filter changes the head links only, not the sitemap alternates.

```php
add_filter(
    'statute_seo_hreflang_links',
    function ( $translations, $context ) {
        // Do not advertise the draft German site yet.
        unset( $translations['de-DE'] );
        return $translations;
    },
    10,
    2
);
```

## Content used for analysis

### statute_seo_post_content (filter)

```php
$content = apply_filters( 'statute_seo_post_content', $content, $post_id );
```

- **Parameters:** `$content` (string) The post content Statute SEO is about to analyse; `$post_id` (int) The post ID.
- **Returns:** (string) The content to analyse.
- **Use:** add text that lives outside the post body, for example in custom fields, so the SEO checks take it into account. It applies to the content the audit and content analysis read (the SEO score and the Site Auditor); the AI tools, such as Optimize with AI, work on the post content only and do not see it. The ACF module uses this filter to append the text of ACF fields.

```php
add_filter(
    'statute_seo_post_content',
    function ( $content, $post_id ) {
        $summary = get_post_meta( $post_id, 'product_summary', true );
        return is_string( $summary ) && '' !== $summary ? $content . "\n\n" . $summary : $content;
    },
    10,
    2
);
```

## Redirects (PHP)

Statute SEO checks redirects on `template_redirect` at priority 1, on the front end only, when the Redirections module is on and **Enable redirections** is ticked. Built-in matching is exact: the request path is compared with each active rule's source, ignoring case, the trailing slash and the query string. The first matching rule by Position wins.

Each redirect row passed to these filters is an associative array from the `{prefix}statute_seo_redirections` table: `id`, `source_url`, `target_url`, `header_code` (301, 302, 307, 410 or 451), `status` (`active`), `position`, and the extension fields `is_regex`, `conditions` and `group_id`. Statute SEO itself stores and returns the extension fields but does not act on them; that is left to add-ons using these filters.

If the filters run, the plugin class constant `StatuteSeo\Services\RedirectionService::HAS_REDIRECT_EXTENSION_FILTERS` is `true`. Check it before relying on them.

### statute_seo_redirect_pre_process (filter)

```php
$row = apply_filters( 'statute_seo_redirect_pre_process', $row, $uri );
```

- **Parameters:** `$row` (array) A rule whose source matched the request exactly; `$uri` (string) The request path.
- **Returns:** the row (changed or not) to use it, or a falsy value to skip it and keep looking at the next matching rule.
- **Fires:** for each exactly matching rule, in Position order, until one is accepted.

```php
// Only redirect logged-out visitors from /members/.
add_filter(
    'statute_seo_redirect_pre_process',
    function ( $row, $uri ) {
        if ( '/members' === untrailingslashit( strtolower( $row['source_url'] ) ) && is_user_logged_in() ) {
            return false;
        }
        return $row;
    },
    10,
    2
);
```

### statute_seo_redirect_match (filter)

```php
$match = apply_filters( 'statute_seo_redirect_match', $match, $uri, $redirects );
```

- **Parameters:**
  - `$match` (array|null) The rule accepted by exact matching, or `null`.
  - `$uri` (string) The request path.
  - `$redirects` (array[]) Every active rule, in Position order.
- **Returns:** a redirect row to use, or `null` (any non-array) for no redirect.
- **Fires:** on every front-end request that reaches the redirect check, after exact matching.

Use it for your own matching rules. Run your candidates through `statute_seo_redirect_pre_process` yourself so conditions still apply.

```php
// Send any /old-shop/... path to /shop/ with a 301.
add_filter(
    'statute_seo_redirect_match',
    function ( $match, $uri, $redirects ) {
        if ( null !== $match || 0 !== strpos( strtolower( $uri ), '/old-shop/' ) ) {
            return $match;
        }
        $row = array(
            'id'          => 0,
            'source_url'  => $uri,
            'target_url'  => home_url( '/shop/' ),
            'header_code' => 301,
        );
        $row = apply_filters( 'statute_seo_redirect_pre_process', $row, $uri );
        return is_array( $row ) ? $row : null;
    },
    10,
    3
);
```

A row with `id` 0 still redirects; its hit counter and hit log simply have no rule to attach to.

## Redirections screen (JavaScript)

The **Statute SEO > Redirections** screen reads JavaScript hooks from the global `wp.hooks` instance, so another plugin can add form fields, list columns and actions. Load your script on that screen only, from the `statute_seo_admin_app_enqueued` action (see [Admin screens](#admin-screens)), with the page's script handle and `wp-hooks` as dependencies.

```php
add_action(
    'statute_seo_admin_app_enqueued',
    function ( $page, $handle ) {
        if ( 'statute-seo-redirections' !== $page ) {
            return;
        }
        wp_enqueue_script(
            'my-redirect-extras',
            plugins_url( 'redirect-extras.js', __FILE__ ),
            array( $handle, 'wp-hooks' ),
            '1.0.0',
            true
        );
    },
    10,
    2
);
```

### Filters

| Hook | Arguments | Return items |
|---|---|---|
| `statuteSeo.redirections.formFields` | `( fields, { mode, row } )` | `{ id, render( el, context ), slot? }` added to the add/edit form. `slot` is `afterSource` or `beforeAdvanced` (default). `render` gets an empty element and `{ mode, row, form }` and may return a clean-up function. |
| `statuteSeo.redirections.savePayload` | `( payload, { mode, id, row, form } )` | The request body for creating or updating a redirect, with your keys added. A value that is not a plain object is ignored; throwing cancels the save with an error. |
| `statuteSeo.redirections.listColumns` | `( columns )` | `{ id, label, render( el, row ) }` |
| `statuteSeo.redirections.rowActions` | `( actions, row )` | `{ id, label, icon?, onClick( row, api ) }` |
| `statuteSeo.redirections.bulkActions` | `( actions )` | `{ id, label, onApply( ids, api ) }`; the list reloads after `onApply` resolves. |
| `statuteSeo.redirections.toolbarActions` | `( actions )` | `{ id, label, onClick( api ) }` buttons next to Add Redirect. |

`api` is `{ reload }`. `mode` is `create` or `edit`, `row` is the redirect as the list returned it, and `form` is the live form model (`source_url`, `header_code`, `target_url`, `status`, `position`).

### Actions

| Hook | Arguments | When |
|---|---|---|
| `statuteSeo.redirections.saved` | `( { mode, id, redirect, payload } )` | After a redirect is created or updated, before the list reloads. `id` is `null` when the response had none. |
| `statuteSeo.redirections.reload` | none | Fire it with `wp.hooks.doAction()` to make the screen reload the list. |

### Rules

- Register under your own namespace, not `statute-seo/redirections`.
- Ids must match `/^[a-z0-9_-]+$/i`. Items with invalid or duplicate ids, no label or no callback are dropped silently.
- If a filter callback throws, every extension item of that hook is dropped for that render. Keep callbacks quick and free of side effects, and do not add or remove hooks inside them.
- Labels are shown as text. Inside `render`, write values with `textContent`, never `innerHTML`: source and target URLs are user input.
- `render` runs when its element mounts (form opened, list reloaded, hooks changed), not when a row changes in place.

### Example

```js
( function ( hooks ) {
    hooks.addFilter( 'statuteSeo.redirections.listColumns', 'my-plugin/notes', function ( columns ) {
        return columns.concat( {
            id: 'my-note',
            label: 'Note',
            render: function ( el, row ) {
                el.textContent = row.my_note || '';
            },
        } );
    } );

    hooks.addFilter( 'statuteSeo.redirections.toolbarActions', 'my-plugin/notes', function ( actions ) {
        return actions.concat( {
            id: 'my-refresh',
            label: 'Refresh',
            onClick: function ( api ) {
                api.reload();
            },
        } );
    } );

    hooks.addAction( 'statuteSeo.redirections.saved', 'my-plugin/notes', function ( event ) {
        window.console.log( 'Redirect saved', event.id );
    } );
} )( window.wp.hooks );
```

## Statute Cloud

These hooks are for testing against a staging Statute Cloud, network set-ups and add-ons. Normal sites need none of them.

### Base addresses

The plugin defines three constants in `statute-seo.php`, which are the defaults for the filters below. Each is defined only when it is not defined already, so you can set your own value in `wp-config.php`:

| Constant | Used for |
|---|---|
| `STATUTE_SEO_API_BASE_URL` | The Statute Cloud API (`https://api.statuteseo.com`) |
| `STATUTE_SEO_OAUTH_BASE_URL` | The Statute Cloud sign-in and token server used when a site is connected |
| `STATUTE_SEO_HUB_BASE_URL` | The Hub (`https://hub.statuteseo.com`) |

To point the plugin at a staging Statute Cloud, either define the constants in `wp-config.php` or use the filters below.

```php
// wp-config.php, above the "That's all, stop editing!" line.
define( 'STATUTE_SEO_API_BASE_URL', 'https://api.staging.example.com' );
define( 'STATUTE_SEO_OAUTH_BASE_URL', 'https://auth.staging.example.com' );
define( 'STATUTE_SEO_HUB_BASE_URL', 'https://hub.staging.example.com' );
```

`STATUTE_SEO_HUB_BASE_URL` is the Hub address without the `/v1` API path; the plugin adds it.

| Filter | Signature | Default | Notes |
|---|---|---|---|
| `statute_seo_api_base_url` | `apply_filters( 'statute_seo_api_base_url', $default )` | `STATUTE_SEO_API_BASE_URL` | Used for every API call. Trailing slash removed. |
| `statute_seo_oauth_base_url` | `apply_filters( 'statute_seo_oauth_base_url', $default_base )` | `STATUTE_SEO_OAUTH_BASE_URL` | Sign-in, token exchange, refresh and revoke. |
| `statute_seo_hub_base_url` | `apply_filters( 'statute_seo_hub_base_url', $default )` | `STATUTE_SEO_HUB_BASE_URL . '/v1'` | Hub API (enrolment and the daily heartbeat). Include the version path. |
| `statute_seo_hub_web_url` | `apply_filters( 'statute_seo_hub_web_url', STATUTE_SEO_HUB_BASE_URL )` | `STATUTE_SEO_HUB_BASE_URL` | Links to the Hub website, for example billing. |
| `statute_seo_sslverify` | `apply_filters( 'statute_seo_sslverify', true )` | `true` | `sslverify` for every request to Statute Cloud and the Hub. Only turn it off on a local test set-up. |

```php
// Point a staging copy of the site at a staging Statute Cloud.
if ( 'staging' === wp_get_environment_type() ) {
    add_filter( 'statute_seo_api_base_url', fn() => 'https://api.staging.example.com' );
    add_filter( 'statute_seo_oauth_base_url', fn() => 'https://auth.staging.example.com' );
    add_filter( 'statute_seo_hub_base_url', fn() => 'https://hub.staging.example.com/v1' );
    add_filter( 'statute_seo_hub_web_url', fn() => 'https://hub.staging.example.com' );
}
```

### statute_seo_ai_tools (filter)

```php
$tools = apply_filters( self::FILTER, array() ); // self::FILTER is 'statute_seo_ai_tools'
```

- **Parameters:** `$tools` (array[]) Tool definitions for the **AI tools** grid on **Statute SEO > AI**. Statute SEO registers its own tools here: `bulk-meta`, `keyword-research`, `content-brief`, `rank-tracking`, `bulk-alt-text`, `og-image`, `internal-links`, `faq`, `cloud-audit`.
- **Returns:** (array[]) Definitions. Each is an array:
  - `id` (string, required) Unique slug.
  - `label` (string, required) Tool name.
  - `description` (string) One-line description.
  - `action` (string) Key of the tool's credit cost in the Statute Cloud price list; the card shows that cost.
  - `icon` (string) Icon name.
  - `capability` (string) Capability needed to see the tool. Default `edit_posts`.
  - `url` (string) An `http` or `https` address. The card's **Open** button links to it, so a tool with its own admin page can be added from PHP alone. Other schemes are dropped.
  Definitions without `id` or `label` are dropped, as are tools the current user lacks the capability for. Other keys are removed.
- **Fires:** when a Statute SEO admin screen, the SEO drawer or the Media Library alt text tool loads its Statute Cloud data.

The built-in tools open in place on the AI page. A tool you add from PHP with a `url` gets an **Open** button that links to that address; a tool with no `url` shows on the grid as "Not available yet". You can also use the filter to change, restrict or remove built-in tools:

```php
// Add a card that opens your own admin page.
add_filter(
    'statute_seo_ai_tools',
    function ( $tools ) {
        $tools[] = array(
            'id'          => 'my-seo-report',
            'label'       => 'My SEO report',
            'description' => 'Open the report from my add-on.',
            'url'         => admin_url( 'admin.php?page=my-seo-report' ),
        );
        return $tools;
    },
    20
);

// Only administrators see the cloud audit card.
add_filter(
    'statute_seo_ai_tools',
    function ( $tools ) {
        foreach ( $tools as $i => $tool ) {
            if ( isset( $tool['id'] ) && 'cloud-audit' === $tool['id'] ) {
                $tools[ $i ]['capability'] = 'manage_options';
            }
        }
        return $tools;
    },
    20
);
```

Hook in at priority 11 or later so the built-in tools are already in the list.

### statute_seo_pending_job_ttl (filter)

```php
return max( 1, (int) apply_filters( 'statute_seo_pending_job_ttl', self::TTL ) );
```

- **Parameters:** `$ttl` (int) Seconds a queued AI job waits for its result before the site forgets it. Default 43200 (12 hours).
- **Returns:** (int) Seconds, at least 1.
- **Fires:** whenever a job is queued or pending jobs are checked; the bulk progress banner uses the same lifetime.

### statute_seo_hub_telemetry (filter)

```php
$filtered = apply_filters( 'statute_seo_hub_telemetry', $telemetry );
```

- **Parameters:** `$telemetry` (array) The base heartbeat fields: `seo_score`, `missing_meta_count`, `low_score_count`, `posts_with_audits`, `broken_links_count` (each int or null).
- **Returns:** (array) Extra fields to send. They are merged under the base fields: base keys cannot be changed or removed, only new keys are added. A non-array is ignored.
- **Fires:** when the daily heartbeat is built and when someone clicks **Sync** in the top bar.

Keep extra fields small and JSON-serialisable. The Hub validates some keys (for example `modules_total` and `errors_24h` must be non-negative integers) and rejects the whole heartbeat if one is invalid.

```php
add_filter(
    'statute_seo_hub_telemetry',
    function ( $telemetry ) {
        $telemetry['products_published'] = (int) wp_count_posts( 'product' )->publish;
        return $telemetry;
    }
);
```

### statute_seo_plugin_edition (filter)

```php
$edition = apply_filters( 'statute_seo_plugin_edition', self::DEFAULT_EDITION );
```

- **Parameters:** `$edition` (string) Default `free`.
- **Returns:** (string) `free` or `pro`; anything else is reported as `free`.
- **Fires:** at Hub enrolment and with each heartbeat. Reserved for a Statute SEO add-on; do not change it on a normal site.

### statute_seo_cloud_job_received (action)

```php
do_action( 'statute_seo_cloud_job_received', $type, $post_id, $payload );
```

- **Parameters:** `$type` (string) Job type; `$post_id` (int) Post the job was for, or 0; `$payload` (array) The result body Statute Cloud sent.
- **Fires:** when Statute Cloud delivers a successful result for a job type the plugin has no handler for. Results for the plugin's own AI tools do not fire it.

### statute_seo_cloud_job_failed (action)

```php
do_action( 'statute_seo_cloud_job_failed', $job_id, $job, $payload );
```

- **Parameters:** `$job_id` (string); `$job` (array) The pending job record (includes `type` and `post_id`); `$payload` (array) With an `error` key: `array( 'code' => string, 'message' => string )`.
- **Fires:** when Statute Cloud reports a job as failed, and when the plugin could not apply a delivered result (code `handler_exception`).

```php
add_action(
    'statute_seo_cloud_job_failed',
    function ( $job_id, $job, $payload ) {
        error_log( sprintf( 'Statute Cloud job %s (%s) failed: %s', $job_id, $job['type'] ?? '', $payload['error']['message'] ?? '' ) );
    },
    10,
    3
);
```

### statute_seo_cloud_audit_received (action)

```php
do_action( 'statute_seo_cloud_audit_received', $payload );
```

- **Parameters:** `$payload` (array) The cloud audit result (authority, backlinks, top pages and keywords) as Statute Cloud sent it.
- **Fires:** after a cloud audit result has been saved (option `statute_seo_cloud_audit`).

## Background jobs

### statute_seo_job_failed (action)

```php
do_action( 'statute_seo_job_failed', $hook, $args, $exception );
```

- **Parameters:** `$hook` (string) The Action Scheduler hook of the job; `$args` (array) Its arguments; `$exception` (Throwable) The last error.
- **Fires:** when a Statute SEO background job has failed for good. Failed jobs are retried after 60, 300 and 900 seconds; the action fires after the last retry fails. The "generate meta on publish" job is never retried and fires it on its first failure.

Only jobs in Statute SEO's own Action Scheduler groups trigger it.

```php
add_action(
    'statute_seo_job_failed',
    function ( $hook, $args, $exception ) {
        wp_mail( get_option( 'admin_email' ), 'Statute SEO job failed', $hook . ': ' . $exception->getMessage() );
    },
    10,
    3
);
```

## Email reports

These hooks change the SEO summary email (**Statute SEO > Settings > Email Reports**). The email body is an HTML table, so actions that print inside the body should print table rows (`<tr><td>…</td></tr>`).

| Hook | Type | Signature | When |
|---|---|---|---|
| `statute_seo_email_report_subject` | filter | `apply_filters( 'statute_seo_email_report_subject', $subject, $report, $settings )` | Before each report is sent. Default subject: "{site name} — Statute SEO Weekly Report" (or Monthly Report). Return a string. |
| `statute_seo_email_footer_text` | filter | `apply_filters( 'statute_seo_email_footer_text', $footer_text, $site_name, $site_url )` | When the footer is rendered. Default empty; the text is escaped and shown above the Unsubscribe and site links. |
| `statute_seo_email_styles` | action | `do_action( 'statute_seo_email_styles' )` | Inside the email's `<style>` element. Print raw CSS. |
| `statute_seo_email_header` | action | `do_action( 'statute_seo_email_header', $email_title, $heading, $subheading )` | After the brand row, before the body. |
| `statute_seo_email_report_before_body` | action | `do_action( 'statute_seo_email_report_before_body', $report, $settings )` | At the top of the report body. |
| `statute_seo_email_report_after_body` | action | `do_action( 'statute_seo_email_report_after_body', $report, $settings )` | At the bottom of the report body, after the dashboard button. |
| `statute_seo_email_footer` | action | `do_action( 'statute_seo_email_footer', $site_name, $site_url, $unsubscribe_url )` | Just before the footer row. `$unsubscribe_url` is empty for system emails. |

`$report` holds `audit_score` (int or null), `audit_score_diff` (int), `issues_count`, `error_404_count`, `top_pages` (list of `title`, `url`, `score`), `issues` (list of `label`, `severity`, `count`), `frequency` and `generated_at`. `$settings` is the Email Reports settings group.

`frequency` is `weekly` or `monthly`, from the Email Reports **Frequency** setting.

```php
add_filter(
    'statute_seo_email_report_subject',
    function ( $subject, $report ) {
        return null === $report['audit_score'] ? $subject : sprintf( '[%d] %s', $report['audit_score'], $subject );
    },
    10,
    2
);

add_action(
    'statute_seo_email_report_after_body',
    function ( $report ) {
        echo '<tr><td style="padding:16px 36px;">Questions? Reply to this email and our team will help.</td></tr>';
    }
);
```

## Admin screens

### statute_seo_admin_app_enqueued (action)

```php
do_action( 'statute_seo_admin_app_enqueued', $page, $handle );
```

- **Parameters:** `$page` (string) The admin page slug, for example `statute-seo-redirections` or `statute-seo-settings`; `$handle` (string) The script handle of that page's app.
- **Fires:** after a Statute SEO admin page enqueues its app script and its `statuteSeoConfig` data. Use it to load your own script on one Statute SEO screen; make it depend on `$handle`. See the example under [Redirections screen](#redirections-screen-javascript).

### statute_seo_settings_nav_groups (filter)

```php
self::$nav_groups_cache = apply_filters( 'statute_seo_settings_nav_groups', $groups );
```

- **Parameters:** `$groups` (array[]) The headings of the **Statute SEO > Settings** sidebar, in order: `array( 'key' => 'core', 'label' => 'Core' )`, then `output`, `tools`, `integrations`.
- **Returns:** (array[]) Groups in the order to show them.
- **Fires:** once per request, when the settings schema is built.

### statute_seo_settings_nav_metadata (filter)

```php
self::$nav_metadata_cache = apply_filters( 'statute_seo_settings_nav_metadata', $metadata );
```

- **Parameters:** `$metadata` (array) Map of settings group id (for example `general`, `titles`, `sitemap`, `local_seo`) to `array( 'nav_group' => string, 'icon' => string, 'gated_by_module' => string )`. `gated_by_module` is optional and hides the section while that module is off.
- **Returns:** (array) The map.
- **Fires:** once per request, when the settings schema is built.

These two filters arrange existing settings sections. Neither adds new settings fields: a group only appears when Statute SEO has a settings section for it.

```php
// Move the Local SEO section from Integrations to Core.
add_filter(
    'statute_seo_settings_nav_metadata',
    function ( $metadata ) {
        if ( isset( $metadata['local_seo'] ) ) {
            $metadata['local_seo']['nav_group'] = 'core';
        }
        return $metadata;
    }
);
```

## Related

- [Developer overview](01-developer-overview.md)
- [Multilingual sites and hreflang](../integrations/03-multilingual-hreflang.md)
- [Create a redirect](../redirects/01-create-a-redirect.md)
- [Get SEO summary emails](../settings-and-tools/04-email-reports.md)
- [Sync your site with the Hub](../statute-cloud-and-credits/08-sync-with-the-hub.md)
- [How AI results arrive](../statute-cloud-and-credits/09-how-ai-jobs-work.md)
