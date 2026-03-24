# 026 - bbPress SEO Module

**Priority:** P3 (Easy)
**Depends on:** None
**Blocks:** None

---

## Problem Statement

The bbPress module is registered but not implemented. bbPress forum content needs SEO meta controls for topics, replies, and forum archives.

---

## Requirements

### R1: Module Enable/Disable

- Check `ModuleRegistry::is_enabled('bbpress')` before adding any bbPress SEO
- When disabled, bbPress content has no SEO Maestro controls
- When enabled, add SEO meta box to forums, topics, replies

### R2: bbPress Detection

- Check if bbPress is active: `class_exists('bbPress')` or function exists
- If bbPress not active, module does nothing
- Show notice in module card if bbPress is not installed

### R3: Post Type Support

- Register SEO meta support for bbPress post types:
  - `forum` - Forum container
  - `topic` - Discussion topic
  - `reply` - Reply to topic
- Add meta box to bbPress edit screens
- Save SEO meta for each post type

### R4: Archive SEO

- bbPress has archives that need meta control:
  - Forums archive (main forum list)
  - User profile pages
  - Topic tag archives
- Add settings for archive title/description templates
- Support variables: `%search_query%`, `%forum_title%`, `%topic_count%`

### R5: Schema for Forums

- Output `QAPage` schema for topics with replies
- Output `DiscussionForumPosting` schema type
- Include:
  - `mainEntity`: Question/Topic
  - `acceptedAnswer`: First helpful reply (if marked)
  - `suggestedAnswer`: All other replies
  - `author`: Topic author
  - `dateCreated`: Topic date

### R6: Robots Control

- Add option to noindex specific forums
- Add option to noindex user profiles
- Add option to noindex topic tag pages
- Apply via robots meta tag on frontend

### R7: Title Templates

- Add settings for bbPress title formats:
  - Forum single: `%forum_title% - %sitename%`
  - Topic single: `%topic_title% | %forum_title%`
  - Reply: `Re: %topic_title%`
  - Forums archive: `Forums - %sitename%`
  - User profile: `%user_name% Profile - %sitename%`

---

## Settings Schema

```php
'bbpress' => [
    'label' => 'bbPress SEO',
    'fields' => [
        'forum_title' => [
            'label' => 'Forum title format',
            'type' => 'string',
            'default' => '%forum_title% - %sitename%',
        ],
        'topic_title' => [
            'label' => 'Topic title format',
            'type' => 'string',
            'default' => '%topic_title% | %forum_title%',
        ],
        'noindex_forums' => [
            'label' => 'Noindex forums',
            'type' => 'multiselect',
            'default' => [],
        ],
        'enable_schema' => [
            'label' => 'Enable QAPage schema',
            'type' => 'boolean',
            'default' => true,
        ],
    ],
],
```

---

## Acceptance Criteria

1. Module only activates when bbPress is installed and active
2. SEO meta box appears on forum/topic/reply edit screens
3. Archive pages have configurable title/description
4. QAPage schema outputs for topics with replies
5. Noindex settings prevent search indexing of selected content
6. Title templates work with bbPress variables

---

## Implementation Notes

- Reference: Rank Math bbPress module
- Use `bbp_get_forum_post_type()` etc. for post type detection
- Hook `bbp_template_include` for archive detection
- Schema: Use existing `SchemaOutput` class with bbPress-specific entity types
