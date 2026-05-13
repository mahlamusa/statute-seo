# 041 — Import / Export Settings — Architecture Plan

## 1. Technical Decisions

| Decision | Choice | Rationale |
|----------|--------|-----------|
| Transport format | JSON | Standard, human-readable, matches competitors (SureRank, RM) |
| Storage | Existing `statute_seo_settings` option | No new DB tables; reuse `Settings::update_from_nested()` |
| API surface | Two REST endpoints under `statute-seo/v1` | Consistent with existing controller pattern |
| File download | Server generates JSON, client triggers `<a download>` | No temp files on server; clean browser download |
| Validation | Schema-aware type checking | Reuse `Settings::get_schema()` types to validate each field |

## 2. File Changes

### 2.1 New Files

#### `src/PHP/REST/ImportExportController.php`

New REST controller following the existing `SettingsController` pattern:

```
Namespace: StatuteSeo\REST
```

**Endpoints:**

| Method | Route | Purpose |
|--------|-------|---------|
| `GET` | `/import-export/export` | Returns JSON export payload |
| `POST` | `/import-export/import` | Accepts JSON file upload, validates, applies |

**Export endpoint logic:**
1. Accept optional `groups` query param (comma-separated group IDs).
2. Call `Settings::get_all()` to get raw stored values.
3. Filter to requested groups (or all if none specified).
4. For each group, iterate fields from `Settings::get_schema()`:
   - Skip fields with `'type' => 'password'` (sensitive).
   - Include field key + value.
5. Wrap in envelope: `{ statute_seo_export: true, version: STATUTE_SEO_VERSION, wp_version: $wp_version, exported_at: ISO8601, settings: { ... } }`.
6. Return `WP_REST_Response` with JSON (client handles download).

**Import endpoint logic:**
1. Accept JSON body (parsed from uploaded file on client side).
2. Validate envelope: `statute_seo_export` marker present.
3. For each group in `settings`:
   - Skip if group not in current `Settings::get_schema()`.
   - For each field, validate type matches schema:
     - `boolean`: must be bool
     - `integer`: must be numeric, cast to int
     - `string`/`password`: must be string, sanitize
     - `array`: must be array
     - `select`: value must exist in `options`
     - `multiselect`: each value must exist in `options`
   - Invalid fields are skipped with a warning (non-fatal).
4. Call `Settings::update_from_nested()` with validated data.
5. Return `{ success: true, imported_groups: [...], warnings: [...] }`.

**Permission:** `statute_seo_settings` or `manage_options` (same as `SettingsController`).

### 2.2 Modified Files

#### `src/PHP/Plugin.php`

Add `ImportExportController` to the `register_rest_routes()` array:

```php
// In register_rest_routes():
$controllers = array(
    // ... existing controllers ...
    new ImportExportController(),  // NEW
);
```

#### `src/PHP/Settings.php`

Add a new static helper for raw export (no schema wrapping):

```php
/**
 * Get raw stored settings, optionally filtered by groups.
 *
 * @param array $groups Group IDs to include (empty = all).
 * @return array
 */
public static function get_for_export( array $groups = [] ): array { ... }
```

### 2.3 Frontend (Vue)

The Import/Export UI will be added to the existing Status & Tools page as a new card/section. No new Vue routes needed.

**Component:** `ImportExportCard.vue`

- Export section:
  - Checkbox list of available groups (fetched from settings schema).
  - "Select All" / "Deselect All" toggle.
  - "Download Export" button → calls `GET /import-export/export?groups=...` → triggers browser download via `Blob` + `URL.createObjectURL`.

- Import section:
  - File upload area (drag-and-drop + click-to-browse).
  - Accepts `.json` files only, max 1 MB client-side check.
  - On file select: parse JSON client-side, show preview of groups to be imported.
  - "Import Settings" button with confirmation modal listing groups to overwrite.
  - On confirm: `POST /import-export/import` with parsed JSON body.
  - Show success/warning toast with imported groups and any skipped fields.

## 3. Data Flow

```
Export:
  User clicks "Download" 
  → Vue calls GET /import-export/export?groups=optimization,titles
  → ImportExportController::export()
  → Settings::get_for_export(['optimization', 'titles'])
  → Filter out password fields
  → Return JSON envelope
  → Vue creates Blob download

Import:
  User drops .json file
  → Vue parses + shows preview
  → User confirms
  → Vue calls POST /import-export/import with JSON body
  → ImportExportController::import()
  → Validate envelope marker
  → Validate each field against schema
  → Settings::update_from_nested($validated)
  → Return success + warnings
  → Vue shows toast
```

## 4. Export File Format

```json
{
  "statute_seo_export": true,
  "version": "1.2.0",
  "wp_version": "6.7",
  "exported_at": "2026-05-13T20:00:00+00:00",
  "settings": {
    "optimization": {
      "auto_apply": false,
      "post_types": ["post", "page"],
      "geo_targeting": true
    },
    "titles": {
      "title_separator": "-",
      "rewrite_title": true,
      "homepage_title": "My Site — Best SEO Plugin"
    },
    "sitemap": {
      "items_per_page": 200,
      "include_images": false
    }
  }
}
```

## 5. Error Handling

| Scenario | Response |
|----------|----------|
| Invalid JSON | 400 — "The uploaded file is not valid JSON." |
| Missing `statute_seo_export` marker | 400 — "This file was not exported from Statute SEO." |
| Unknown group in import | Silently skipped, added to `warnings[]` |
| Type mismatch on field | Field skipped, added to `warnings[]` |
| No valid groups imported | 400 — "No compatible settings found in this file." |
| Permission denied | 403 — standard WP REST forbidden |

## 6. Testing Strategy

- **Unit test** `Settings::get_for_export()` with group filtering and password exclusion.
- **Integration test** export endpoint returns valid envelope with correct groups.
- **Integration test** import endpoint with valid file applies settings correctly.
- **Integration test** import endpoint with invalid/corrupted file returns appropriate errors.
- **Manual test** full round-trip: export → modify a setting → import → verify restored.
