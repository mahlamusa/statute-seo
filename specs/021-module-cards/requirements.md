# 021 - Module Cards UI

**Priority:** P1
**Depends on:** none (replaces current comma-separated text input in Settings > Modules)
**Blocks:** none

---

## Overview

Replace the plain text input for modules in Settings > Modules with a visual card-based UI. Each module is displayed as a card with an icon, title, description, enable/disable toggle, and a conditional "Settings" link. When a module is disabled, its settings sections and menu items are hidden throughout the plugin.

---

## Modules List

The following 16 modules are supported (imported from Rank Math):

| Module | Icon | Description |
|--------|------|-------------|
| content-ai | Brain/sparkle | Use AI Content AI to optimize and write content |
| 404-monitor | Warning | Monitor 404 errors. Redirect visitors to working pages |
| acf | Grid | Read and analyze content written in ACF fields |
| amp | Lightning | Make work with AMP framework for mobile |
| analytics | Chart | Connect with Google Search Console and Analytics |
| bbpress | Speech bubble | Enable bbPress Forum SEO-friendly by adding SEO controls |
| buddypress | Users | Enable BuddyPress social features |
| image-seo | Image | Advanced Image SEO options to add alt/title automatically |
| instant-indexing | Rocket | Notify search engines via IndexNow API instantly |
| link-counter | Link | Count and track internal and external links |
| local-seo | Map pin | Local business schema and location features |
| redirections | Redirect arrows | Create and manage URL redirections |
| rich-snippet | Star | Add structured data/schema markup to content |
| role-manager | Shield | Control which roles access which SEO features |
| seo-analysis | Magnify | Site-wide SEO analysis and health checks |
| sitemap | Sitemap | XML sitemap generation and management |
| woocommerce | Cart | WooCommerce product SEO optimization |
| web-stories | Play | Google Web Stories SEO support |

---

## Requirements

### R1: Module Cards Grid
- Display all modules as cards in a responsive grid (3 columns desktop, 2 tablet, 1 mobile)
- Each card shows: colored icon, module title, "Free" or "PRO" badge, description text
- Cards in the top row can have a dark/featured background (like "Content AI" and "404 Monitor" in screenshot)
- Featured modules: Content AI, 404 Monitor, ACF, AMP (first row)

### R2: Enable/Disable Toggle
- Each card has an a-switch toggle at the bottom
- Toggle fires an API call to update the `modules.enabled` array in settings
- When toggling, show brief loading state on the switch
- "Settings" link/button appears ONLY when module is enabled
- "Settings" links to the module's settings page or section

### R3: Module Impact on Plugin
- When a module is disabled:
  - Its settings group is hidden from the Settings page sidebar
  - Its admin menu item is hidden (e.g., Role Manager menu item hidden if role-manager module disabled)
  - Its functionality is completely disabled (hooks not registered)
- When enabled:
  - Settings section appears in sidebar
  - Menu item appears
  - Functionality is active
- This requires checking `modules.enabled` array before registering hooks/menus

### R4: Settings Integration
- Replace the current `modules.enabled` text array field in Settings > Modules with the card grid
- The Modules tab in Settings becomes the card view (not a form)
- Store enabled modules as array in `seo_maestro_settings.modules.enabled`

### R5: Module Settings Pages
- Each module's "Settings" button links to the appropriate location:
  - analytics -> Settings > Analytics section (or external)
  - sitemap -> Settings > Sitemap section
  - role-manager -> SEO Maestro > Role Manager page
  - instant-indexing -> SEO Maestro > Instant Indexing page
  - 404-monitor -> Settings > 404 Monitor section
  - redirections -> Settings > Redirections section
  - etc.
- If a module has no dedicated settings, the Settings button is not shown

### R6: REST Endpoint
- `POST /modules/toggle` - Accept `{ module: string, enabled: boolean }`, update settings
- Return updated modules list
- Require `manage_options`

---

## Acceptance Criteria

- [ ] Modules tab shows card grid instead of text input
- [ ] Each card has icon, title, badge, description, toggle switch
- [ ] Toggle enables/disables module and persists to settings
- [ ] "Settings" button appears only on enabled modules
- [ ] Disabled modules hide their settings sections from the Settings sidebar
- [ ] Disabled modules hide their menu items from the admin menu
- [ ] Responsive: 3 cols -> 2 cols -> 1 col
- [ ] Featured modules (first row) have dark background styling
- [ ] 0 JS errors
