# 021 - Module Cards UI - Plan

---

## Architecture

### Approach
Replace the Settings > Modules tab content from a simple text array field to a card grid component. The modules data (slug, title, icon, description, settings link) is defined as a static registry. The enabled state comes from `Settings::get('modules', 'enabled')`.

### New Files

1. **`assets/js/components/ModuleCards.vue`** - Reusable card grid component:
   - Props: none (fetches module list from REST API)
   - Displays responsive grid of module cards
   - Each card: icon (Ant Design icon), title, badge (Free/PRO), description, toggle switch, conditional Settings link
   - Featured modules (first row) get dark background
   - Toggle calls REST API to update enabled state

2. **`src/PHP/Services/ModuleRegistry.php`** - Static registry of all modules:
   - Returns array of module definitions: slug, title, description, icon, settings_url, is_featured, has_settings
   - `get_all()` - all modules
   - `get_enabled()` - only enabled modules
   - `is_enabled($slug)` - check if a specific module is enabled
   - `toggle($slug, $enabled)` - update enabled array in settings

3. **`src/PHP/REST/ModulesController.php`** - REST endpoints:
   - `GET /modules` - list all modules with enabled state
   - `POST /modules/toggle` - toggle a module on/off

### Modified Files

4. **`assets/js/pages/Settings.vue`** - When the Modules tab is active, render `<ModuleCards />` instead of the standard form fields

5. **`src/PHP/Admin.php`** - Check enabled modules before registering menu items (hide Role Manager menu if role-manager module disabled, etc.)

6. **`src/PHP/Plugin.php`**:
   - Register ModulesController in REST routes
   - Check enabled modules before registering hooks (e.g., skip sitemap if sitemap module disabled)

7. **`src/PHP/Settings.php`** - Expose module registry data via `get_for_app()` for the Vue app

---

## Module-to-Settings/Menu Mapping

| Module | Settings Section | Menu Item |
|--------|-----------------|-----------|
| analytics | - | - |
| seo-analysis | - | Site Auditor |
| sitemap | Settings > Sitemap | - |
| rich-snippet | - | - |
| role-manager | - | Role Manager |
| instant-indexing | Settings > Instant Indexing | Instant Indexing |
| 404-monitor | - | - |
| redirections | - | - |
| local-seo | - | - |
| woocommerce | - | - |
| content-ai | - | - |
| link-counter | - | - |
| image-seo | - | - |
| acf | - | - |
| bbpress | - | - |
| buddypress | - | - |
| amp | - | - |
| web-stories | - | - |

---

## Key Design Decisions

1. **Static registry** - Module definitions are in PHP, not user-configurable. Only the enabled state is stored.
2. **Conditional hook registration** - Check `ModuleRegistry::is_enabled()` before registering any module's hooks. This ensures disabled modules have zero overhead.
3. **Card grid in Settings** - The Modules tab is special-cased in Settings.vue to render ModuleCards instead of the generic form.
4. **Featured row** - First 4 modules get dark background card style to match the Rank Math-style screenshot.
