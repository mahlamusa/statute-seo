# Implementation Plan - Web Stories SEO Module

Integrate Google Web Stories SEO support into SEO Maestro, providing specialized meta tags and schema markup.

## User Review Required

> [!NOTE]
> This module will automatically enable SEO controls for the `web-story` post type when the Google Web Stories plugin is active.

## Proposed Changes

### [Plugin Core]

#### [MODIFY] [ModuleRegistry.php](src/PHP/Services/ModuleRegistry.php)
- Update `web-stories` definition:
    - Set `has_settings` to `true`.
    - Set `settings_url` to `admin.php?page=seo-maestro-settings#web_stories`.

#### [MODIFY] [Plugin.php](src/PHP/Plugin.php)
- Import `SeoMaestro\Frontend\WebStories`.
- In `register_hooks()`, instantiate and register `WebStories` service if the `web-stories` module is enabled.

#### [MODIFY] [Settings.php](src/PHP/Settings.php)
- Add `web_stories` group to `get_schema()` with:
    - `title_format` (default: `%title% - %sitename%`)
    - `description_format` (default: `%excerpt%`)
    - `enable_schema` (default: `true`)

---

### [Frontend Integration]

#### [NEW] [WebStories.php](src/PHP/Frontend/WebStories.php)
- Create a new service to handle Web Stories specific logic.
- Implement `is_web_story()` helper.
- Hook into `seo_maestro_title_parts`, `seo_maestro_robots_directives`, and `seo_maestro_schema_graph`.

#### [MODIFY] [MetaOutput.php](src/PHP/Frontend/MetaOutput.php)
- Update `get_seo_title()` to support `web-story` context using the `web_stories` settings.
- Update `output_meta_description()` to support `web-story`.
- Update `replace_title_vars()` to support `%poster_url%` and `%excerpt%`.

#### [MODIFY] [SchemaOutput.php](src/PHP/Frontend/SchemaOutput.php)
- Update `build_graph()` to detect `web-story` post type.
- Update `get_article_schema()` to support `WebStory` subtype and use the Web Story poster image.

---

### [Admin]

#### [MODIFY] [PostMetaBox.php](src/PHP/Admin/PostMetaBox.php)
- Update `get_post_types()` to include `web-story` if the Web Stories module is enabled.

## Verification Plan

### MU-Plugin Verification
- Create an MU-plugin to mock the Web Stories environment and verify the SEO output.
- Verify that `web-story` post type registration triggers the module.
- Mock a Web Story post and check `seo_maestro_head` output for:
    - Correct title and description.
    - Presence of `Article` and `WebStory` schema.
    - Poster image in OG and Twitter tags.

### Manual Verification
1. **Module Activation**:
    - Go to SEO Maestro Dashboard.
    - Enable "Web Stories" module.
    - Verify that the "Web Stories" tab appears in Settings.
2. **Post Meta Box**:
    - Create/Edit a Web Story.
    - Verify that the "SEO Maestro" meta box appears.
3. **Frontend Output**:
    - View a Web Story.
    - Verify metadata and schema using browser dev tools or Rich Results Test.
