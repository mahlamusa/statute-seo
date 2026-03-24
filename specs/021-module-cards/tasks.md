# 021 - Module Cards UI - Tasks

**Depends on:** none
**Blocks:** none

---

## Module Registry (Backend)

- [ ] Create `src/PHP/Services/ModuleRegistry.php` with static module definitions (slug, title, description, icon, settings_url, is_featured, has_settings) for all 18 modules (`wp-plugin-development`) **[L]**
- [ ] Implement `get_all()` returning all modules with their enabled state from Settings (`wp-plugin-development`) **[S]**
- [ ] Implement `get_enabled()` returning only enabled module slugs (`wp-plugin-development`) **[S]**
- [ ] Implement `is_enabled($slug)` checking against settings array (`wp-plugin-development`) **[S]**
- [ ] Implement `toggle($slug, $enabled)` updating the modules.enabled array in settings (`wp-plugin-development`) **[S]**

## REST API

- [ ] Create `src/PHP/REST/ModulesController.php` with GET /modules and POST /modules/toggle (`wp-rest-api`) **[M]**
- [ ] GET /modules returns array of all modules with {slug, title, description, icon, settingsUrl, isFeatured, enabled, hasSettings} (`wp-rest-api`) **[S]**
- [ ] POST /modules/toggle accepts {module: string, enabled: boolean}, validates slug, updates settings (`wp-rest-api`) **[S]**
- [ ] Register controller in Plugin.php REST routes (`wp-plugin-development`) **[S]**

## Vue Component

- [ ] Create `assets/js/components/ModuleCards.vue` - card grid component (`frontend-design`) **[L]**
- [ ] Card layout: responsive grid 3 cols -> 2 cols -> 1 col using CSS grid (`frontend-design`) **[M]**
- [ ] Each card: icon (colored circle with Ant Design icon), title, "Free" badge, description paragraph (`frontend-design`) **[M]**
- [ ] Featured cards (first row): dark navy/charcoal background with white text, matching screenshot (`frontend-design`) **[M]**
- [ ] Toggle switch (a-switch) at bottom of each card, fires POST /modules/toggle on change (`frontend-design`) **[M]**
- [ ] "Settings" link/button appears only when module is enabled, links to module's settings page (`frontend-design`) **[S]**
- [ ] Loading state on toggle switch during API call (`harden`) **[S]**
- [ ] Error handling if toggle API call fails (revert switch, show message) (`harden`) **[S]**
- [ ] Use design system CSS classes and variables throughout (`frontend-design`) **[S]**

## Settings Integration

- [ ] Modify `assets/js/pages/Settings.vue` - when activeGroup is 'modules', render `<ModuleCards />` instead of generic form (`wp-plugin-development`) **[M]**
- [ ] Import and register ModuleCards component in Settings.vue (`wp-plugin-development`) **[S]**

## Conditional Menu/Settings Visibility

- [ ] Modify `src/PHP/Admin.php` - check ModuleRegistry::is_enabled() before adding each submenu page (Role Manager, Instant Indexing) (`wp-plugin-development`) **[M]**
- [ ] Modify `src/PHP/Settings.php` - filter out disabled module settings groups from get_schema() (`wp-plugin-development`) **[M]**
- [ ] Modify `src/PHP/Plugin.php` - check is_enabled() before registering module-specific hooks (sitemap, breadcrumbs, etc.) (`wp-plugin-development`) **[L]**

## Verification

- [ ] Test: Modules tab shows card grid with all 18 modules (`wp-plugin-development`) **[M]**
- [ ] Test: toggle a module off, verify its settings section disappears (`wp-plugin-development`) **[M]**
- [ ] Test: toggle Role Manager off, verify menu item disappears (`wp-plugin-development`) **[S]**
- [ ] Test: featured modules (first row) have dark background (`frontend-design`) **[S]**
- [ ] Test: responsive layout at 782px and 480px breakpoints (`frontend-design`) **[S]**
- [ ] Test: Settings button only appears on enabled modules (`frontend-design`) **[S]**
