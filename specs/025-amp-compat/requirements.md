# 025 - AMP Compatibility Module

**Priority:** P3 (Easy)
**Depends on:** None
**Blocks:** None

---

## Problem Statement

The AMP module is registered but not implemented. When using AMP plugins (AMP, AMP for WP), SEO meta output may conflict or duplicate with AMP-specific output. Need compatibility layer.

---

## Requirements

### R1: Module Enable/Disable

- Check `ModuleRegistry::is_enabled('amp')` before applying any AMP compatibility
- When disabled, no AMP-specific behavior changes
- When enabled, adjust output for AMP compatibility

### R2: AMP Plugin Detection

- Detect common AMP plugins:
  - Official AMP plugin: `class_exists('AMP_Options_Manager')`
  - AMP for WP: `class_exists('AMPforWP\AMPVendor\AMP_Options_Manager')`
- If no AMP plugin active, module has no effect
- Show notice in module card if AMP plugin is not installed

### R3: Schema Output for AMP

- AMP requires JSON-LD schema in specific format
- When AMP page detected, ensure schema output is AMP-compatible
- Detect AMP page: `function_exists('amp_is_request') && amp_is_request()`
- Or: `function_exists('is_amp_endpoint') && is_amp_endpoint()`

### R4: Meta Tag Output for AMP

- AMP has specific meta tag requirements
- Ensure `SchemaOutput`, `OpenGraphOutput`, `TwitterCardOutput` work with AMP
- No duplicate meta tags between SEO Maestro and AMP plugin
- Hook early to let AMP plugin control what it needs

### R5: Structured Data Compatibility

- AMP requires `NewsArticle`, `BlogPosting`, or `Article` schema types
- Ensure `SchemaOutput::get_article_schema()` outputs correct type for AMP
- Add `mainEntityOfPage` property for AMP
- Add `headline` property (required for AMP)
- Add `datePublished` and `dateModified` properties

### R6: Image Requirements

- AMP requires `image` property in schema with specific dimensions
- Ensure article schema includes `image` with:
  - `@type`: ImageObject
  - `url`: Featured image URL
  - `width`: At least 696px (AMP requirement)
  - `height`: Corresponding height

---

## Acceptance Criteria

1. Module only affects output when AMP plugin is active AND on AMP pages
2. Schema output is AMP-valid when on AMP pages
3. No duplicate meta tags between SEO Maestro and AMP plugin
4. Article schema includes all required AMP properties
5. Image schema meets AMP dimension requirements
6. Non-AMP pages are unaffected

---

## Implementation Notes

- Reference: Rank Math `includes/modules/amp/` (if exists)
- Use `amp_is_request()` to detect AMP mode
- Filter `the_content` only on non-AMP pages if needed
- Test with both official AMP plugin and AMP for WP
- Use AMP validator: https://validator.ampproject.org/
