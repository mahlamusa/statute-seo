# 022 - Image SEO Module

**Priority:** P3 (Easy)
**Depends on:** None
**Blocks:** None

---

## Problem Statement

The Image SEO module is registered in `ModuleRegistry` but has no implementation. Images without proper alt text and title attributes hurt accessibility and SEO rankings. Users need automatic image attribute optimization.

---

## Requirements

### R1: Module Enable/Disable

- Check `ModuleRegistry::is_enabled('image-seo')` before applying any image modifications
- When disabled, remove all content filters and output no modifications
- When enabled, register content filters on `wp` hook

### R2: Automatic Alt Text Generation

- Add setting: `image_seo.add_alt` (boolean, default: true)
- Add setting: `image_seo.alt_format` (string, default: `%title%`)
- Supported variables in format:
  - `%title%` - Post title
  - `%filename%` - Image filename (without extension)
  - `%category%` - First category name
  - `%sitename%` - Site name
- Filter: `the_content` (priority 11)
- Filter: `post_thumbnail_html` (priority 11)
- Only add alt if image doesn't already have one
- Parse content for `<img>` tags and add missing `alt` attributes

### R3: Automatic Title Attribute Generation

- Add setting: `image_seo.add_title` (boolean, default: false)
- Add setting: `image_seo.title_format` (string, default: `%title%`)
- Same variable support as alt format
- Only add title if image doesn't already have one

### R4: Lazy Load Support

- Detect and handle common lazy load patterns:
  - `data-src` attribute
  - `data-layzr` attribute
  - `data-ct-lazy` attribute
  - `nitro-lazy-srcset` attribute
- Use the lazy load source URL for filename extraction when present

### R5: WooCommerce Compatibility

- Filter: `woocommerce_single_product_image_thumbnail_html` (priority 11)
- Apply same alt/title logic to WooCommerce product images

---

## Settings Schema

```php
'image_seo' => [
    'label' => 'Image SEO',
    'fields' => [
        'add_alt' => [
            'label' => 'Add missing alt text',
            'type' => 'boolean',
            'default' => true,
        ],
        'alt_format' => [
            'label' => 'Alt text format',
            'type' => 'string',
            'default' => '%title%',
        ],
        'add_title' => [
            'label' => 'Add missing title attributes',
            'type' => 'boolean',
            'default' => false,
        ],
        'title_format' => [
            'label' => 'Title format',
            'type' => 'string',
            'default' => '%title%',
        ],
    ],
],
```

---

## Acceptance Criteria

1. When module is disabled, no image attributes are modified
2. When enabled and `add_alt` is true, images without alt get one based on format
3. Existing alt attributes are never overwritten
4. Title attributes work the same way when `add_title` is true
5. WooCommerce product gallery images are processed
6. Lazy-loaded images are handled correctly
7. No PHP warnings/errors with malformed HTML

---

## Implementation Notes

- Reference: Rank Math `includes/modules/image-seo/class-add-attributes.php`
- Use regex to find images: `/<img ([^>]+)\/?>/iU`
- Strip script/style tags before parsing to avoid false matches
- Use `DOMDocument` or regex replacement (regex is faster for simple attribute additions)
