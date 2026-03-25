# Implementation Plan: ACF Integration Module (024)

## Overview

Implement the ACF Integration module that appends ACF field content to the post content string before it is sent to the OpenAI optimization pipeline. When the module is enabled and ACF is active, text-relevant ACF field values are extracted server-side and concatenated to `post_content` via a WordPress filter.

**Key research findings:**
- **Rank Math's approach** is entirely **JavaScript-based** — it hooks into a live `rank_math_content` JS filter in the editor, reads field values from the DOM using `acf.get_fields()`, and re-runs analysis on change. It does NOT do any server-side content extraction.
- In contrast, **we need server-side extraction** because our analysis runs inside `OpenAIService::optimize_content()` (PHP, not JS).
- **ACF PHP API:** `get_field_objects($post_id, $format_value=true)` returns only top-level fields. With `format_value=true`, repeater and flexible_content values come back as nested arrays of rows — no need for the `have_rows()`/`the_row()` loop API.
- **Field types returning text-usable content:** `text`, `textarea`, `wysiwyg`, `email`, `url`, `link` (the link label), `range`, `number`. Containers like `repeater`, `flexible_content`, and `group` must be recursed.
- **Types to skip:** `image`, `gallery`, `file`, `password`, `color_picker`, `date_picker`, `date_time_picker`, `time_picker`, `post_object`, `page_link`, `relationship`, `user`, `taxonomy`, `select`, `checkbox`, `radio`, `true_false`, `button_group`, `google_map`, `oembed`, `accordion`, `tab`, `separator`, `message`, `icon_picker`.

## Architecture

### File Structure
```
src/PHP/
├── Services/
│   └── AcfExtractor.php            # NEW: Read ACF fields for a post and extract plain text
├── Frontend/
│   └── AcfIntegration.php          # NEW: Register seo_maestro_post_content filter
├── Settings.php                    # MODIFY: Add 'acf' settings group defaults
└── Plugin.php                      # MODIFY: Register AcfIntegration hooks
```

Existing files modified:
- `ModuleRegistry.php` — Update `acf` entry: `has_settings => true`, `settings_url`
- `src/PHP/Services/OpenAIService.php` — Apply `apply_filters('seo_maestro_post_content', ...)` before building prompt

### Data Flow
```
OpenAIService::optimize_content($post_id)
  → apply_filters('seo_maestro_post_content', wp_strip_all_tags($post->post_content), $post_id)
  → AcfIntegration::filter_content($content, $post_id)    [only if module enabled + ACF active]
  → AcfExtractor::get_text($post_id)
  → get_field_objects($post_id, format_value: true)
  → recurse through fields, extract text
  → return $content . "\n\n[ACF Fields]\n" . $acf_text
```

## Implementation Steps

### Step 1: Apply `seo_maestro_post_content` Filter in OpenAIService

Modify `src/PHP/Services/OpenAIService.php` at the content build line (~L96):

```php
// Before:
$prompt .= 'POST CONTENT: ' . wp_strip_all_tags( $post->post_content ) . "\n";

// After:
$raw_content = apply_filters( 'seo_maestro_post_content', $post->post_content, $post_id );
$prompt .= 'POST CONTENT: ' . wp_strip_all_tags( $raw_content ) . "\n";
```

### Step 2: Create `AcfExtractor` Service

Create `src/PHP/Services/AcfExtractor.php`:

**Text-extractable field types:**
```
text, textarea, wysiwyg, email, url, number, range, link
```

**Container types (must recurse):**
```
repeater, flexible_content, group
```

**Method: `get_text(int $post_id): string`**
```php
public static function get_text( int $post_id ): string {
    if ( ! function_exists( 'get_field_objects' ) ) {
        return '';
    }
    $fields = get_field_objects( $post_id );
    if ( ! $fields ) {
        return '';
    }
    $parts = [];
    foreach ( $fields as $field ) {
        $text = self::extract_from_field( $field, $field['value'] );
        if ( $text !== '' ) {
            $parts[] = $text;
        }
    }
    return implode( "\n", $parts );
}
```

**Method: `extract_from_field(array $field, $value): string`**
```
- If type is in text types: return wp_strip_all_tags($value)
- If type is 'link': return wp_strip_all_tags($value['title'] ?? '') if array
- If type is 'repeater': iterate rows (each row is assoc array of sub_field_key => value)
  → for each row, iterate $field['sub_fields'], call extract_from_field recursively
- If type is 'flexible_content': same but also handle layout name differences
  → each row has '_layout' key; match to $field['layouts'] to get sub_fields
- If type is 'group': iterate $field['sub_fields'], call extract_from_field
- Otherwise: return ''
```

**Configurable field include/exclude:**
- Check `Settings::get('acf', 'analyze_fields', ['all'])`
- If not `['all']`, only include fields whose `$field['name']` is in the array

### Step 3: Create `AcfIntegration` Frontend Class

Create `src/PHP/Frontend/AcfIntegration.php`:

```php
namespace SeoMaestro\Frontend;

use SeoMaestro\Services\ModuleRegistry;
use SeoMaestro\Services\AcfExtractor;

class AcfIntegration {

    public function register_hooks(): void {
        if ( ModuleRegistry::is_enabled( 'acf' ) && function_exists( 'get_field_objects' ) ) {
            add_filter( 'seo_maestro_post_content', [ $this, 'filter_content' ], 10, 2 );
        }
    }

    public function filter_content( string $content, int $post_id ): string {
        $acf_text = AcfExtractor::get_text( $post_id );
        if ( $acf_text !== '' ) {
            $content .= "\n\n[ACF Fields]\n" . $acf_text;
        }
        return $content;
    }
}
```

### Step 4: Add ACF Settings Defaults

Modify `src/PHP/Settings.php` to include `acf` group defaults:

```php
'acf' => [
    'analyze_fields' => [ 'all' ],
],
```

### Step 5: Update ModuleRegistry

Update the `acf` module entry:
```php
'has_settings' => true,
'settings_url' => 'admin.php?page=seo-maestro-settings#acf',
```

### Step 6: Register in Plugin.php

```php
use SeoMaestro\Frontend\AcfIntegration;
// ...
( new AcfIntegration() )->register_hooks();
```

## Technical Details

### Repeater/Flexible Content Traversal

With `get_field_objects($post_id, true)`, the formatted value of a repeater is:
```php
// $field['value'] for a repeater with rows:
[
    ['field_abc' => 'Row 1 text value', 'field_def' => 'Row 1 other'],
    ['field_abc' => 'Row 2 text value', 'field_def' => 'Row 2 other'],
]
// $field['sub_fields'] = [ ['key' => 'field_abc', 'type' => 'text', ...], ... ]
```

For flexible_content:
```php
// Each row also has 'acf_fc_layout' key identifying the layout name
// Match against $field['layouts'][$i]['sub_fields']
```

### ACF Detection
```php
function_exists( 'get_field_objects' ) && class_exists( 'ACF' )
```

### Edge Cases
- ACF not installed → filter returns `$content` unchanged
- Module disabled → filter never registered
- Post has no ACF fields → `get_field_objects` returns false → empty string appended
- Empty field values → skipped
- `analyze_fields` not `['all']` → filter field names

## Verification Plan

### Manual Test (MU Plugin)
Create `wp-content/mu-plugins/test-acf-integration.php` with `?run_acf_test=1`:

```php
if ( ! isset($_GET['run_acf_test']) ) return;
// 1. Check filter is registered
$registered = has_filter('seo_maestro_post_content');
// 2. Apply filter manually on a known post with ACF data
$post_id = (int)($_GET['post_id'] ?? 0);
$result = apply_filters('seo_maestro_post_content', get_post($post_id)->post_content, $post_id);
echo '<pre>' . esc_html($result) . '</pre>';
```

### Manual Verification Steps
1. Enable the ACF module in **SEO Maestro → Modules**.
2. Confirm ACF plugin is active (install if not).
3. Create an ACF field group with: a text field, a textarea field, and a repeater with a text sub-field. Assign to **Posts**.
4. Create a test Post, fill in all ACF fields with distinct text (e.g. `"ACF TEXT FIELD VALUE"`, `"ACF TEXTAREA VALUE"`, `"ACF REPEATER ROW 1"`).
5. Visit `/?run_acf_test=1&post_id={id}` and confirm the ACF text appears appended after the post content.
6. Disable the ACF module and reload — confirm ACF text is no longer in the output.
7. Test with ACF deactivated — confirm no PHP errors and content passes through unchanged.
