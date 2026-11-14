---
title: Customise SEO checks
slug: audit-hooks
category: developers
category_title: Developers
tags: [hooks, seo-score]
order: 6
excerpt: Add or remove SEO checks, change their weights, adjust the image size limits, extend the word lists for readability checks and choose which post types the site audit covers.
plan: free
screenshots: []
updated: 2026-11-14
---

The SEO score of a post is a weighted average of individual checks (criteria). Each check returns pass, warning, fail, info or not applicable; pass counts in full, warning counts half, fail counts nothing, and info and not applicable are left out of the score. These hooks change which checks run, how much each one weighs, and the word lists some of them use.

All of these checks run on your own server, without Statute Cloud.

**After you change a hook,** stored scores stay as they are until a post is audited again. Re-audit by saving the post, by the **Run SEO Audit** bulk action on the posts list, or by running a new site audit in **Statute SEO > Site Auditor**.

## statute_seo_audit_criteria (filter)

```php
$classes = (array) apply_filters( 'statute_seo_audit_criteria', self::DEFAULT_CRITERIA );
```

- **Since:** 1.0.0
- **Parameters:**
  - `$classes` (string[]) Class names of the checks to run, in order. The defaults are the built-in checks in the `StatuteSeo\Audit\Criteria` namespace.
- **Returns:** (string[]) Class names. A class that does not exist, or does not implement `StatuteSeo\Audit\Criteria\CriterionInterface`, is skipped. Each class is created with `new $class()`, so it must have a constructor with no required arguments.
- **Fires:** every time a post is audited (on save, from the SEO drawer, bulk audits and the site audit).

### Built-in checks

| Id | Section | Default weight |
|---|---|---|
| `focus_keyword_in_title` | basic_seo | 10 |
| `focus_keyword_in_meta_description` | basic_seo | 8 |
| `focus_keyword_in_url` | basic_seo | 7 |
| `focus_keyword_beginning_content` | basic_seo | 6 |
| `focus_keyword_in_content` | basic_seo | 8 |
| `content_min_600_words` | basic_seo | 6 |
| `seo_title_length` | basic_seo | 7 |
| `meta_description_length` | basic_seo | 7 |
| `focus_keyword_in_subheadings` | additional | 5 |
| `image_alt_focus_keyword` | additional | 4 |
| `keyword_density` | additional | 6 |
| `url_length` | additional | 4 |
| `external_links` | additional | 4 |
| `dofollow_external_links` | additional | 3 |
| `internal_links` | additional | 5 |
| `focus_keyword_set` | additional | 5 |
| `focus_keyword_beginning_title` | title_readability | 6 |
| `title_sentiment` | title_readability | 2 |
| `title_power_word` | title_readability | 2 |
| `title_contains_number` | title_readability | 2 |
| `short_paragraphs` | content_readability | 4 |
| `rich_media` | content_readability | 4 |
| `table_of_contents` | content_readability | 3 |
| `transition_words` | content_readability | 3 |
| `flesch_reading_ease` | content_readability | 4 |
| `passive_voice` | content_readability | 3 |
| `sentence_start_variety` | content_readability | 2 |
| `sentence_length` | content_readability | 3 |
| `subheading_distribution` | content_readability | 3 |
| `schema_jsonld_valid` | technical | 7 |
| `canonical_self_referential` | technical | 6 |
| `robots_not_noindex` | technical | 9 |
| `hreflang_valid_or_absent` | technical | 4 |
| `og_image_present` | technical | 5 |
| `twitter_card_present` | technical | 3 |
| `single_h1` | technical | 6 |
| `heading_hierarchy` | technical | 4 |
| `image_weight_under_threshold` | media | 4 |
| `all_images_have_alt` | media | 6 |
| `featured_image_set` | media | 4 |
| `no_broken_internal_links` | links | 8 |
| `not_orphaned` | links | 5 |

What each check looks for is explained in [Every SEO check explained](../editor/05-seo-checks-reference.md).

### Example: remove a check

```php
use StatuteSeo\Audit\Criteria\TitleContainsNumber;

add_filter(
    'statute_seo_audit_criteria',
    function ( $classes ) {
        return array_values( array_diff( $classes, array( TitleContainsNumber::class ) ) );
    }
);
```

### Example: add your own check

Extend `StatuteSeo\Audit\Criteria\AbstractCriterion`. It gives you `pass()`, `warning()`, `fail()`, `info()` and `na()` helpers (each takes the message shown in the SEO drawer) and applies weight overrides for you.

```php
use StatuteSeo\Audit\AuditContext;
use StatuteSeo\Audit\Criteria\AbstractCriterion;
use StatuteSeo\Audit\CriterionResult;

final class My_Author_Box_Check extends AbstractCriterion {

    public function get_id(): string {
        return 'my_author_box';
    }

    public function get_section(): string {
        return 'additional';
    }

    public function get_default_weight(): int {
        return 3;
    }

    public function evaluate( WP_Post $post, AuditContext $ctx ): CriterionResult {
        if ( 'post' !== $post->post_type ) {
            return $this->na( 'Only posts need an author box.' );
        }
        if ( false !== strpos( $ctx->content_html, 'class="author-box' ) ) {
            return $this->pass( 'The post has an author box.' );
        }
        return $this->fail( 'Add an author box to the post.' );
    }
}

add_filter(
    'statute_seo_audit_criteria',
    function ( $classes ) {
        $classes[] = My_Author_Box_Check::class;
        return $classes;
    }
);
```

Use one of the seven built-in section ids (`basic_seo`, `additional`, `title_readability`, `content_readability`, `technical`, `media`, `links`). A check in another section still counts towards the score, but the SEO drawer's "What needs work" list does not show it.

`AuditContext` gives you read-only values worked out once per audit: `locale`, `lang` (two letters), `focus` and `focus_lower` (the primary focus keyword), `seo_title` and `meta_desc` (with template variables resolved), `slug`, `content_html` (rendered content, blocks processed), `content_text` (plain text) and `word_count`.

## statute_seo_audit_criterion_weights (filter)

```php
$weights = apply_filters( 'statute_seo_audit_criterion_weights', array() );
```

- **Since:** 1.0.0
- **Parameters:**
  - `$weights` (array) Map of `check id => weight`. Empty by default.
- **Returns:** (array) The map. Checks you do not list keep their default weight.
- **Fires:** each time a check builds its result.

### Example: make the focus keyword in the URL matter less

```php
add_filter(
    'statute_seo_audit_criterion_weights',
    function ( $weights ) {
        $weights['focus_keyword_in_url'] = 3;
        $weights['not_orphaned']         = 8;
        return $weights;
    }
);
```

A weight of 0 keeps the check in the drawer list but removes it from the score.

## statute_seo_audit_image_weight_threshold (filter)

```php
$thresholds = apply_filters(
    'statute_seo_audit_image_weight_threshold',
    array(
        'pass' => self::THRESHOLD_PASS,
        'warn' => self::THRESHOLD_WARN,
    )
);
```

- **Since:** 1.0.0
- **Parameters:**
  - `$thresholds` (array) `pass` (int, bytes, default 512000, about 500 KB) and `warn` (int, bytes, default 1048576, 1 MB).
- **Returns:** (array) The thresholds. A missing key falls back to its default.
- **Fires:** when the `image_weight_under_threshold` check runs.

Images in the content up to `pass` bytes pass; any image over `pass` gives a warning; any image over `warn` fails the check. Sizes come from an HTTP request to each image, so images that do not answer in time are skipped.

The fail message in the drawer always says "1MB", even if you change `warn`.

### Example: allow larger photos on a photography site

```php
add_filter(
    'statute_seo_audit_image_weight_threshold',
    function ( $thresholds ) {
        $thresholds['pass'] = 800 * 1024;
        $thresholds['warn'] = 2 * 1024 * 1024;
        return $thresholds;
    }
);
```

## Word-list filters

Five readability checks use word lists for the site's language. The language is the first two letters of the WordPress site language (`get_locale()`), so `en_GB` and `en_US` both use `en`. Built-in lists exist for `en`, `es`, `fr`, `de`, `it` and `pt`. On other languages the sentiment, power-word, transition-word and passive-voice checks return "not applicable" without calling the filters, so you cannot add a new language through them. The table of contents check falls back to the English phrases and does call its filter for any language.

| Filter | Check | List items | How they are matched |
|---|---|---|---|
| `statute_seo_audit_sentiment_words_{lang}` | `title_sentiment` | words | Whole word, any case, in the SEO title |
| `statute_seo_audit_power_words_{lang}` | `title_power_word` | words | Whole word, any case, in the SEO title |
| `statute_seo_audit_transition_words_{lang}` | `transition_words` | words or phrases | Substring of each lower-cased sentence, so give them in lower case |
| `statute_seo_audit_passive_voice_patterns_{lang}` | `passive_voice` | regular expression fragments | Each is wrapped as `/{fragment}/iu` and tested against each sentence |
| `statute_seo_audit_toc_phrases_{lang}` | `table_of_contents` | phrases | Inside any `<h1>`–`<h6>` heading, any case |

Signatures, all **Since:** 1.0.0, each receiving and returning a `string[]`:

```php
$words    = apply_filters( 'statute_seo_audit_sentiment_words_' . $ctx->lang, $words );
$words    = apply_filters( 'statute_seo_audit_power_words_' . $ctx->lang, $words );
$words    = apply_filters( 'statute_seo_audit_transition_words_' . $ctx->lang, $words );
$patterns = apply_filters( 'statute_seo_audit_passive_voice_patterns_' . $ctx->lang, $patterns );
$phrases  = apply_filters( 'statute_seo_audit_toc_phrases_' . $lang, $phrases );
```

### Example: add British power words and a table of contents heading

```php
add_filter(
    'statute_seo_audit_power_words_en',
    function ( $words ) {
        return array_merge( $words, array( 'brilliant', 'cracking', 'essential' ) );
    }
);

add_filter(
    'statute_seo_audit_toc_phrases_en',
    function ( $phrases ) {
        $phrases[] = 'on this page';
        return $phrases;
    }
);
```

## statute_seo_site_audit_post_types (filter)

```php
$resolved = (array) apply_filters( 'statute_seo_site_audit_post_types', $resolved, $configured );
```

- **Since:** 1.0.0
- **Parameters:**
  - `$resolved` (string[]) Post types the site audit will sweep: the types ticked in **Settings > Optimization > Post types** that are still registered and public, or every public post type except attachments when none of the ticked types qualify.
  - `$configured` (string[]) The raw setting value.
- **Returns:** (string[]) Post type slugs. An empty result falls back to `post` and `page`.
- **Fires:** once when a site audit starts (**Statute SEO > Site Auditor > Run new audit**). The list of posts is fixed at that point.

This filter changes the site audit only. Which post types get list columns, the SEO drawer score and sitemaps is still set by the **Post types** setting.

### Example: leave products out of the site audit

```php
add_filter(
    'statute_seo_site_audit_post_types',
    function ( $post_types ) {
        return array_values( array_diff( $post_types, array( 'product' ) ) );
    }
);
```

## Related

- [How the SEO score works](../editor/04-seo-score.md)
- [Every SEO check explained](../editor/05-seo-checks-reference.md)
- [Readability checks and supported languages](../editor/06-readability-and-languages.md)
- [Audit your whole site](../dashboard/04-site-auditor.md)
