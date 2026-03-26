# Tasks - BuddyPress SEO Module

## 1. Setup & Registration

- [ ] Register `buddypress` module in `ModuleRegistry.php` with `has_settings => true` <!-- id: 10 -->
- [ ] Add `buddypress` settings group and fields in `Settings.php` <!-- id: 11 -->
- [ ] Verify BuddyPress tab appears in SEO Maestro settings <!-- id: 12 -->

## 2. Frontend Implementation

- [ ] Create `src/PHP/Frontend/BuddyPress.php` service <!-- id: 20 -->
- [ ] Implement BuddyPress page detection logic <!-- id: 21 -->
- [ ] Implement title and description filtering for Members <!-- id: 22 -->
- [ ] Implement title and description filtering for Groups <!-- id: 23 -->
- [ ] Implement robots directives for Members, Groups, and Activity <!-- id: 24 -->
- [ ] Implement `ProfilePage` schema for Members <!-- id: 25 -->
- [ ] Implement `Group` schema for Groups <!-- id: 26 -->
- [ ] Extend `MetaOutput::replace_title_vars` with BuddyPress variables <!-- id: 27 -->

## 3. Integration & Activation

- [ ] Register `BuddyPress` service in `Plugin.php` <!-- id: 30 -->
- [ ] Add conditional check for BuddyPress active state <!-- id: 31 -->

## 4. Verification

- [ ] Create MU plugin `wp-content/mu-plugins/test-buddypress-seo.php` <!-- id: 40 -->
- [ ] Manually verify meta tags and schema on Member profiles <!-- id: 41 -->
- [ ] Manually verify meta tags and schema on Group pages <!-- id: 42 -->
- [ ] Manually verify noindex on Activity streams <!-- id: 43 -->
