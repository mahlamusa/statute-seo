# Implementation Plan - bbPress SEO Module (026)

This plan outlines the implementation of the bbPress SEO module for SEO Maestro. The module will provide SEO controls for bbPress forums, topics, and replies, including meta tags, title templates, and schema markup (QAPage).

## Proposed Changes

### 1. Module Management
- **[MODIFY] [Settings.php](src/PHP/Settings.php)**: Add `bbpress` module defaults and schema to the settings registry.
- **[MODIFY] [ModuleRegistry.php](src/PHP/Services/ModuleRegistry.php)**: Register the `bbpress` module and its description.
- **[MODIFY] [Plugin.php](src/PHP/Plugin.php)**: Boot the `Frontend\BbPress` service if the module is enabled.

### 2. Frontend SEO Logic
- **[NEW] [BbPress.php](src/PHP/Frontend/BbPress.php)**:
    - Implement detection for bbPress pages:
        - `bbp_is_forum_archive()`
        - `bbp_is_single_forum()`
        - `bbp_is_single_topic()`
        - `bbp_is_single_reply()`
        - `bbp_is_single_user()` (Profile)
        - `bbp_is_topic_tag()`
    - Hook into `seo_maestro_head` to output meta tags.
    - Implement the `noindex` logic for specific forums and archives.
- **[MODIFY] [MetaOutput.php](src/PHP/Frontend/MetaOutput.php)**: Add support for bbPress-specific title/description variables.
- **[MODIFY] [SchemaOutput.php](src/PHP/Frontend/SchemaOutput.php)**: Integrate `QAPage` and `DiscussionForumPosting` schema types when on bbPress topics.

### 3. Admin & Meta Controls
- **[MODIFY] [PostMetaBox.php](src/PHP/Admin/PostMetaBox.php)**: Enable SEO meta box for `forum`, `topic`, and `reply` post types.
- **[MODIFY] [MetaFields.php](src/PHP/Meta/MetaFields.php)**: Register any bbPress-specific meta keys if needed (though standard keys should suffice).

## bbPress Variables Support
The following variables will be added to the title/description replacement engine:
- `%forum_title%`: Title of the current forum.
- `%topic_title%`: Title of the current topic.
- `%topic_count%`: Number of topics in a forum.
- `%reply_count%`: Number of replies in a topic.
- `%user_name%`: Name of the user on profile pages.

## Schema Implementation
- **QAPage**: Applied to single topics.
    - `mainEntity`: The topic content.
    - `suggestedAnswer`: Replies to the topic.
- **DiscussionForumPosting**: Applied to topics as a child of the forum.

## Verification Plan

### Manual Verification
1.  **Module Card:** Verify that the bbPress module shows an "Active" or "Not Installed" status correctly.
2.  **Meta Box:** Verify that the SEO meta box appears and saves correctly on Forum, Topic, and Reply edit screens.
3.  **Frontend Output:**
    - Single Forum: Verify title and description templates.
    - Single Topic: Verify `QAPage` schema and title templates.
    - User Profile: Verify `noindex` works if enabled in settings.
    - Forums Archive: Verify title matches settings.
4.  **Robots Control:** Select a forum to `noindex` and verify the `noindex` meta tag appears on that specific forum page.
