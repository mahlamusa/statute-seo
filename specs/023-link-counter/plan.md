# Implementation Plan: Link Counter Module (023)

## Overview

Implement the Link Counter module that extracts, classifies, and stores link data from post content. Provides internal/external link counts for SEO scoring, a REST API for detailed link data, and editor panel integration.

## Architecture

### File Structure
```
src/PHP/
├── Services/
│   └── LinkExtractor.php         # Parse <a> tags, classify internal/external, resolve post IDs
├── Frontend/
│   └── LinkCounter.php           # Hook into save_post, update link counts in post meta
├── REST/
│   └── ContentController.php     # Add link data to get_post() response (modify existing)
├── Services/
│   └── ModuleRegistry.php        # Update link-counter definition (modify existing)
└── Plugin.php                    # Register LinkCounter hooks (modify existing)
```

### Data Flow
```
save_post → LinkCounter::on_save_post() → LinkExtractor::extract($content) →
Classify links (internal/external/ignored) → Store counts in post meta →
REST /posts/{id} returns link_data in response
```

## Implementation Steps

### Step 1: Create LinkExtractor Service

Create `src/PHP/Services/LinkExtractor.php`:

**Key Methods:**
- `extract(string $content): array` — Parse all `<a>` tags and return structured link data
- `classify_url(string $url, string $site_host): string` — Return `internal`, `external`, or `ignored`
- `resolve_post_id(string $url): ?int` — Convert internal URL to post ID via `url_to_postid()`

**Link Classification Rules:**
| Pattern | Type |
|---------|------|
| `javascript:`, `mailto:`, `tel:`, `#anchor` | `ignored` |
| Same host as `home_url()` | `internal` |
| Different host | `external` |

**Return Structure:**
```php
[
    'links' => [
        ['url' => '...', 'type' => 'internal', 'target_post_id' => 42, 'text' => 'Link text'],
        ['url' => '...', 'type' => 'external', 'target_post_id' => null, 'text' => '...'],
    ],
    'internal_count' => 5,
    'external_count' => 3,
]
```

### Step 2: Create LinkCounter Class

Create `src/PHP/Frontend/LinkCounter.php`:

**Key Methods:**
- `register_hooks()` — Hook into `wp` to check module enabled, then register `save_post`
- `on_save_post(int $post_id, WP_Post $post)` — Extract and store link counts
- `delete_counts(int $post_id)` — Clean up meta on post delete

**Post Meta Keys:**
- `_seo_maestro_internal_links` (integer)
- `_seo_maestro_external_links` (integer)

**Hooks:**
- `save_post` (priority 20) — Count and store after content is saved
- `delete_post` — Remove meta when post is deleted

### Step 3: Register in Plugin.php

```php
use SeoMaestro\Frontend\LinkCounter;
// ...
$link_counter = new LinkCounter();
$link_counter->register_hooks();
```

### Step 4: Add Link Data to REST Response

Modify `ContentController::format_post()` to include link counts and optional detailed links:

```php
// In format_post():
'link_data' => [
    'internal' => (int) get_post_meta($post->ID, '_seo_maestro_internal_links', true),
    'external' => (int) get_post_meta($post->ID, '_seo_maestro_external_links', true),
],
```

Add new endpoint `GET /posts/{id}/links` for detailed link breakdown:
```json
{
    "internal": { "count": 5, "urls": [...] },
    "external": { "count": 3, "urls": [...] },
    "total": 8
}
```

### Step 5: Update ModuleRegistry

Update `link-counter` entry: `has_settings => false` (no user-configurable settings needed).

## Technical Details

### Regex Pattern for Links
```php
/<a\s+[^>]*href=["']([^"']+)["'][^>]*>(.*?)<\/a>/is
```

### URL Comparison
- Use `wp_parse_url($url, PHP_URL_HOST)` for host extraction
- Compare against `wp_parse_url(home_url(), PHP_URL_HOST)`
- Case-insensitive host comparison

### Edge Cases
- Empty or malformed `href` values → classify as `ignored`
- Relative URLs → classify as `internal` (same domain)
- Links inside `<script>`/`<style>` → skip (strip before parsing)
- Posts without content → zero counts

## Testing Checklist

- [ ] Module disabled → counts return 0
- [ ] Module enabled → counts updated on post save
- [ ] Internal links to posts resolve to post IDs
- [ ] External links correctly classified
- [ ] `javascript:`, `mailto:`, `tel:`, `#` links ignored
- [ ] Meta cleaned up on post delete
- [ ] REST response includes link counts
- [ ] Detailed `/links` endpoint returns full data
- [ ] Empty content → zero counts, no errors

## Dependencies

- None (standalone module)

## Estimated Complexity

**P3 (Easy)** — Service class for link extraction, hook into `save_post` for counting, minor REST controller addition. Follows existing patterns from `ImageSeo.php` and `LinkModifier.php`.
