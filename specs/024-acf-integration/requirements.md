# 024 - ACF Integration Module

**Priority:** P3 (Easy)
**Depends on:** None
**Blocks:** None

---

## Problem Statement

The ACF module is registered but not implemented. When users store SEO-relevant content in Advanced Custom Fields (ACF), the SEO analysis cannot read that content for scoring. This results in inaccurate content analysis scores.

---

## Requirements

### R1: Module Enable/Disable

- Check `ModuleRegistry::is_enabled('acf')` before applying any ACF integration
- When disabled, SEO analysis only reads standard `post_content`
- When enabled, include ACF field content in analysis

### R2: ACF Plugin Detection

- Check if ACF is active: `class_exists('ACF')` or `function_exists('get_field')`
- If ACF not active, module does nothing (graceful degradation)
- Show notice in module card if ACF is not installed: "ACF plugin is not active"

### R3: Content Extraction for Analysis

- Hook into the content analysis service
- For each post being analyzed, collect ACF field values
- Supported field types:
  - `text` - Plain text
  - `textarea` - Multi-line text
  - `wysiwyg` - Rich text editor content
  - `repeater` - Extract nested text/textarea/wysiwyg fields
  - `flexible_content` - Extract nested text fields
- Concatenate all extracted text into the content string for analysis
- Apply existing `ContentAnalyzer` to the combined content

### R4: Field Selection Settings

- Add setting: `acf.analyze_fields` (array of field names or `all`)
- Default: `all` (analyze all text-based fields)
- Allow users to specify which fields to include/exclude
- Setting UI: multiselect with available ACF field keys

### R5: Meta Box Integration

- When ACF is active and module enabled, show ACF fields in SEO meta box
- Display which ACF fields are being used for analysis
- Allow quick toggle to include/exclude specific fields

---

## Settings Schema

```php
'acf' => [
    'label' => 'ACF Integration',
    'fields' => [
        'analyze_fields' => [
            'label' => 'Fields to analyze',
            'type' => 'multiselect',
            'default' => ['all'],
            'options' => [], // Populated dynamically from ACF field groups
        ],
    ],
],
```

---

## Acceptance Criteria

1. When module is disabled, ACF content is not included in analysis
2. When enabled and ACF active, text-based ACF fields are analyzed
3. Content analysis scores reflect ACF content accurately
4. Repeater and flexible content fields are properly traversed
5. No PHP errors when ACF plugin is deactivated
6. Field selection setting allows granular control

---

## Implementation Notes

- Reference: Rank Math `includes/modules/acf/class-acf.php`
- Use `get_field_objects($post_id)` to get all fields for a post
- Recursively process nested fields (repeater, flexible)
- Strip HTML tags from wysiwyg fields before analysis
- Hook into existing `ContentAnalyzer::get_content()` via filter
