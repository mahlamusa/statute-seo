# 023 - Link Counter Module

**Priority:** P3 (Easy)
**Depends on:** None
**Blocks:** None

---

## Problem Statement

The Link Counter module is registered but not implemented. Content analysis needs to track internal and external links for SEO scoring. This data feeds into the existing audit/content optimizer.

---

## Requirements

### R1: Module Enable/Disable

- Check `ModuleRegistry::is_enabled('link-counter')` before counting
- When disabled, return zero counts for all link queries
- When enabled, register content analysis hooks

### R2: Link Extraction Service

- Create `LinkExtractor` service class
- Parse post content for `<a>` tags
- Classify each link as:
  - **Internal** - Links to same domain (matches `home_url()`)
  - **External** - Links to different domains
  - **Ignored** - javascript:, mailto:, tel:, #anchor links
- Return structured data: `{ url, type, target_post_id?, text }`
- `target_post_id` is populated for internal links to posts (resolve URL to post ID)

### R3: Link Counter Storage

- Store link counts in post meta:
  - `_seo_maestro_internal_links` (integer)
  - `_seo_maestro_external_links` (integer)
- Update counts on `save_post` for enabled post types
- Delete counts when post is deleted

### R4: REST API Endpoint

- `GET /posts/{id}/links` returns:
  ```json
  {
    "internal": { "count": 5, "urls": [...] },
    "external": { "count": 3, "urls": [...] },
    "total": 8
  }
  ```
- Include in existing `ContentController::get_post()` response

### R5: Editor Panel Integration

- Display link counts in the SEO panel sidebar
- Show: "Internal: X | External: Y"
- Update counts when content changes (via REST refresh)

### R6: Link Table (Optional Enhancement)

- Create table `{prefix}_seo_maestro_links` for detailed tracking:
  - `id` (bigint, auto increment)
  - `post_id` (bigint, indexed)
  - `target_post_id` (bigint, nullable)
  - `url` (varchar 2048)
  - `type` (enum: internal, external)
- Store individual links for each post
- Useful for link analysis features

---

## Acceptance Criteria

1. When module is disabled, link counts return 0
2. When enabled, parsing content correctly identifies internal vs external links
3. Internal links to posts resolve to post IDs
4. Post meta is updated when post is saved
5. REST API returns accurate link counts
6. Editor panel shows link counts in real-time

---

## Implementation Notes

- Reference: Rank Math `includes/modules/links/` directory
- Use regex: `/<a\s+[^>]*href=["']([^"']+)["'][^>]*>([^<]*)<\/a>/i`
- Compare URLs using `wp_parse_url()` for host matching
- Consider using `DOMDocument` for more robust HTML parsing
- Clear counts on post content update, not just publish
