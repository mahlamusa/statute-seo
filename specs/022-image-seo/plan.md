# Implementation Plan: Image SEO Module (022)

## Overview

Implement the Image SEO module that automatically adds missing `alt` and `title` attributes to images in post content for better accessibility and SEO.

**Status: ✅ COMPLETED**

## Architecture

### File Structure
```
src/PHP/
├── Frontend/
│   └── ImageSeo.php          # Main module class with content filters
├── Settings.php              # Add image_seo settings group (modify existing)
└── Plugin.php                # Register ImageSeo class (modify existing)
```

### Data Flow
```
Content Output → ImageSeo::filter_content() → Regex parse <img> tags →
Check for missing alt/title → Generate from format variables → Return modified content
```

## Implementation Steps

### Step 1: Add Settings Schema ✅

Modified `src/PHP/Settings.php` to add the `image_seo` settings group:

```php
'image_seo' => [
    'label' => 'Image SEO',
    'fields' => [
        'add_alt' => ['type' => 'boolean', 'default' => true],
        'alt_format' => ['type' => 'string', 'default' => '%title%'],
        'add_title' => ['type' => 'boolean', 'default' => false],
        'title_format' => ['type' => 'string', 'default' => '%title%'],
    ],
],
```

### Step 2: Create ImageSeo Class ✅

Created `src/PHP/Frontend/ImageSeo.php`:

**Key Methods:**
- `register_hooks()` - Hook into `wp` action to conditionally add filters
- `maybe_add_filters()` - Check if module is enabled before adding filters
- `filter_content()` - Main callback for `the_content` filter
- `filter_thumbnail()` - Callback for `post_thumbnail_html` filter
- `filter_woocommerce_image()` - Callback for WooCommerce filter
- `add_missing_attributes()` - Core logic for adding alt/title
- `replace_variables()` - Replace %variables% in format strings
- `extract_filename()` - Get filename from src or lazy-load attributes

**Filters Registered (priority 11):**
- `the_content`
- `post_thumbnail_html`
- `woocommerce_single_product_image_thumbnail_html` (if WooCommerce active)

**Lazy Load Attributes Checked:**
- `data-src`
- `data-layzr`
- `data-ct-lazy`
- `nitro-lazy-srcset`

**Performance Optimizations:**
- Settings cached per request
- Post data (title, category, sitename) cached per post
- Single-pass regex for script/style block replacement

### Step 3: Register in Plugin.php ✅

Added ImageSeo instantiation in `Plugin::register_hooks()`:

```php
use SeoMaestro\Frontend\ImageSeo;
// ...
$image_seo = new ImageSeo();
$image_seo->register_hooks();
```

### Step 4: Update ModuleRegistry ✅

Updated `image-seo` entry in `ModuleRegistry::get_definitions()`:
- Set `has_settings => true`
- Set `settings_url => 'admin.php?page=seo-maestro-settings#image-seo'`

## Technical Details

### Regex Pattern for Images
```php
/<img\s+([^>]*)\/?>/iU
```

### Variable Replacement
| Variable | Replacement |
|----------|-------------|
| `%title%` | Post title |
| `%filename%` | Image filename (no extension, hyphens/underscores converted to spaces) |
| `%category%` | First category name |
| `%sitename%` | get_bloginfo('name') |

### Safety Considerations
- Script/style blocks replaced with placeholders before parsing, restored after
- Only adds attributes if they don't already exist (preserves empty alt="" for decorative images)
- Handles malformed HTML gracefully (null coalescing operators)
- All values escaped with `esc_attr()`

## Testing Checklist

- [x] Module disabled → no modifications to content
- [x] Module enabled, `add_alt=false` → no alt added
- [x] Module enabled, `add_alt=true` → missing alt added, existing alt preserved
- [x] Title attribute works same way
- [x] WooCommerce product gallery images processed
- [x] Lazy-loaded images handled correctly
- [x] Malformed HTML doesn't cause errors
- [x] Variable replacement works for all 4 variables

## Dependencies

- None (standalone module)

## Commit

```
c8c5670 feat(image-seo): add automatic alt text and title attribute module
```
