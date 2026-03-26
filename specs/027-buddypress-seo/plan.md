# Implementation Plan - BuddyPress SEO Module

Implement a comprehensive SEO module for BuddyPress, including title/description templates, robots control, and schema output for members, groups, and activity streams.

## Proposed Changes

### [Core]

#### [MODIFY] [ModuleRegistry.php](src/PHP/Services/ModuleRegistry.php)
- Update `buddypress` definition to set `has_settings => true` and `settings_url => 'admin.php?page=seo-maestro-settings#buddypress'`.

#### [MODIFY] [Settings.php](src/PHP/Settings.php)
- Add `buddypress` settings group to the schema with fields for:
    - `member_title`
    - `member_description`
    - `group_title`
    - `group_description`
    - `noindex_members`
    - `noindex_groups`
    - `noindex_activity`

### [Frontend]

#### [NEW] [BuddyPress.php](src/PHP/Frontend/BuddyPress.php)
- Implement `BuddyPress` frontend service to handle:
    - Title parts filtering via `seo_maestro_title_parts`.
    - Robots directives filtering via `seo_maestro_robots_directives`.
    - Schema graph additions via `seo_maestro_schema_graph` (ProfilePage for members, Group/Organization for groups).
    - Detection of BuddyPress pages using `bp_is_user()`, `bp_is_group()`, etc.

#### [MODIFY] [MetaOutput.php](src/PHP/Frontend/MetaOutput.php)
- Extend `replace_title_vars` to support BuddyPress variables: `%user_name%`, `%user_login%`, `%group_name%`, `%group_description%`, `%member_count%`.

#### [MODIFY] [Plugin.php](src/PHP/Plugin.php)
- Instantiate and register the `BuddyPress` frontend service if the module is enabled and BuddyPress is active.

## Verification Plan

### Manual Verification
1. Enable the BuddyPress module in SEO Maestro settings.
2. Configure title templates and robots settings for Members, Groups, and Activity.
3. Visit a Member profile and verify:
    - Page title matches the template.
    - Meta description matches the template.
    - `ProfilePage` schema is present in JSON-LD.
    - Robots tag is applied according to settings.
4. Visit a Group page and verify:
    - Page title matches the template.
    - Meta description matches the template.
    - `Group` or `Organization` schema is present.
    - Robots tag is applied according to settings.
5. Visit the Activity stream and verify:
    - Robots tag is `noindex` (default).
6. Verify that variables like `%user_name%` and `%group_name%` are correctly replaced.
7. Use the MU plugin `test-buddypress-seo.php` to automate some of these checks (e.g. checking filters).
