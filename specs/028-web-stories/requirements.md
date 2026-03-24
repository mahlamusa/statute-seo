# 028 - Web Stories SEO Module

**Priority:** P3 (Easy)
**Depends on:** None
**Blocks:** None

---

## Problem Statement

The Web Stories module is registered but not implemented. Google Web Stories is a visual storytelling format that needs specific SEO meta and schema output.

---

## Requirements

### R1: Module Enable/Disable

- Check `ModuleRegistry::is_enabled('web-stories')` before adding any Web Stories SEO
- When disabled, Web Stories post type has no SEO Maestro controls
- When enabled, add SEO controls for Web Stories

### R2: Web Stories Detection

- Check if Web Stories plugin is active: `class_exists('Google\Web_Stories\Story_Post_Type')`
- Or check post type: `post_type_exists('web-story')`
- If Web Stories not active, module does nothing
- Show notice in module card if Web Stories plugin is not installed

### R3: Post Type Registration

- Add `web-story` post type to SEO Maestro post type options
- Add SEO meta box to Web Story editor
- Support all standard SEO fields: title, description, robots, canonical

### R4: Schema Output for Web Stories

- Web Stories require specific schema: `Article` with `WebStory` subtype
- Output schema on single web-story pages:
  ```json
  {
    "@context": "https://schema.org",
    "@type": ["Article", "WebStory"],
    "headline": "Story Title",
    "description": "Story description",
    "publisher": {...},
    "datePublished": "...",
    "dateModified": "...",
    "author": {...},
    "image": {...}
  }
  ```
- Include `publisher` from site settings
- Include poster image as `image`

### R5: Meta Tags

- Output standard meta tags for Web Stories
- OG tags for social sharing
- Twitter card tags
- Web Stories are typically full-bleed, so use `summary_large_image` for Twitter

### R6: Title/Description Templates

- Add settings for Web Stories title/description formats
- Default: Use story title/description directly
- Support variables: `%title%`, `%sitename%`, `%poster_url%`

---

## Settings Schema

```php
'web_stories' => [
    'label' => 'Web Stories SEO',
    'fields' => [
        'title_format' => [
            'label' => 'Story title format',
            'type' => 'string',
            'default' => '%title% - %sitename%',
        ],
        'description_format' => [
            'label' => 'Story description format',
            'type' => 'string',
            'default' => '%excerpt%',
        ],
        'enable_schema' => [
            'label' => 'Enable WebStory schema',
            'type' => 'boolean',
            'default' => true,
        ],
    ],
],
```

---

## Acceptance Criteria

1. Module only activates when Web Stories plugin is active
2. SEO meta box appears on Web Story editor
3. Title/description/meta are output on single story pages
4. WebStory schema is valid per Google requirements
5. OG and Twitter tags are output correctly
6. Non-Web Story pages are unaffected

---

## Implementation Notes

- Reference: Rank Math `includes/modules/web-stories/class-web-stories.php`
- Use `get_post_type() === 'web-story'` for detection
- Get poster image: `get_post_meta($post_id, 'web_story_poster', true)`
- Validate schema with Google Rich Results Test
- Web Stories AMP: May need AMP compatibility module
