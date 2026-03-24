# 027 - BuddyPress SEO Module

**Priority:** P3 (Easy)
**Depends on:** None
**Blocks:** None

---

## Problem Statement

The BuddyPress module is registered but not implemented. BuddyPress social network profiles, groups, and activity streams need SEO meta controls.

---

## Requirements

### R1: Module Enable/Disable

- Check `ModuleRegistry::is_enabled('buddypress')` before adding any BuddyPress SEO
- When disabled, BuddyPress content has no SEO Maestro controls
- When enabled, add SEO controls for BP components

### R2: BuddyPress Detection

- Check if BuddyPress is active: `class_exists('BuddyPress')` or `function_exists('buddypress')`
- If BuddyPress not active, module does nothing
- Show notice in module card if BuddyPress is not installed

### R3: Component Support

- Support SEO for BuddyPress components:
  - **Members** - User profiles
  - **Groups** - Group pages
  - **Activity** - Activity streams
  - **Forums** - bbPress integration (if enabled)

### R4: Member Profile SEO

- Add title/description template for member profiles
- Supported variables:
  - `%user_name%` - Display name
  - `%user_login%` - Username
  - `%sitename%` - Site name
- Add robots control (noindex profiles)
- Output `ProfilePage` schema for member pages

### R5: Group SEO

- Add title/description template for groups
- Supported variables:
  - `%group_name%` - Group name
  - `%group_description%` - Group description (truncated)
  - `%member_count%` - Number of members
- Add robots control (noindex groups)
- Output `Organization` or `Group` schema for groups

### R6: Activity Stream SEO

- Activity streams are typically noindex (duplicate content)
- Add setting to noindex activity pages by default
- Configure title format for activity page

### R7: Admin Settings

- Add BuddyPress settings tab under SEO Maestro
- Settings:
  - Member title format
  - Member description format
  - Group title format
  - Group description format
  - Noindex members (boolean)
  - Noindex groups (boolean)
  - Noindex activity (boolean, default: true)

---

## Settings Schema

```php
'buddypress' => [
    'label' => 'BuddyPress SEO',
    'fields' => [
        'member_title' => [
            'label' => 'Member profile title',
            'type' => 'string',
            'default' => '%user_name% - %sitename%',
        ],
        'member_description' => [
            'label' => 'Member profile description',
            'type' => 'string',
            'default' => 'View %user_name% profile on %sitename%.',
        ],
        'group_title' => [
            'label' => 'Group title',
            'type' => 'string',
            'default' => '%group_name% - %sitename%',
        ],
        'noindex_members' => [
            'label' => 'Noindex member profiles',
            'type' => 'boolean',
            'default' => false,
        ],
        'noindex_groups' => [
            'label' => 'Noindex groups',
            'type' => 'boolean',
            'default' => false,
        ],
        'noindex_activity' => [
            'label' => 'Noindex activity streams',
            'type' => 'boolean',
            'default' => true,
        ],
    ],
],
```

---

## Acceptance Criteria

1. Module only activates when BuddyPress is installed and active
2. Member profiles have configurable title/description
3. Groups have configurable title/description
4. Robots meta tags applied per settings
5. Schema output for profiles and groups
6. Activity streams noindexed by default

---

## Implementation Notes

- Reference: Rank Math `includes/modules/buddypress/class-buddypress.php`
- Hook `bp_init` to detect BuddyPress pages
- Use `bp_is_user()`, `bp_is_group()`, `bp_is_activity_component()` for detection
- Use `bp_displayed_user_id()` to get profile user
- Schema: Extend `SchemaOutput` with BuddyPress entity types
