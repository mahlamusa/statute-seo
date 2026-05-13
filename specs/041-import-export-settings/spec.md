# 041 — Import / Export Settings

> **Priority:** P1
> **Effort:** Easy | **Est.:** 2–3 days
> **Status:** Not started

---

## 1. Problem

Statute SEO has no way to export or import plugin settings. Users managing multiple sites must manually reconfigure every option. Competitors (SureRank, Rank Math, AIOSEO) all offer JSON-based import/export in their free tiers. This is a table-stakes feature for any production SEO plugin.

## 2. Goals

- Allow admins to export all Statute SEO settings (or selected groups) as a JSON file.
- Allow admins to import a previously-exported JSON file to restore or clone settings.
- Validate imports to prevent corrupted/incompatible data from breaking the plugin.
- Provide a clean UI inside the existing Status & Tools admin page.

## 3. Non-Goals

- Exporting/importing per-post SEO meta (title, description, keywords) — that's CSV bulk import (Pro feature).
- Cross-plugin migration — handled by `MigrationService`.
- Importing settings from other SEO plugins' export format.

## 4. User Stories

| # | As a... | I want to... | So that... |
|---|---------|--------------|------------|
| US1 | Site admin | Export all my SEO settings to a JSON file | I can back them up before making changes |
| US2 | Agency dev | Import settings from another site | I can replicate my preferred config across client sites |
| US3 | Site admin | Select which setting groups to export | I don't overwrite unrelated config on import |
| US4 | Site admin | See a confirmation before import overwrites | I don't accidentally lose my current settings |

## 5. Functional Requirements

### 5.1 Export
- **FR-1:** Export endpoint returns a downloadable `.json` file.
- **FR-2:** The export payload includes: plugin version, export timestamp, WordPress version, and a `settings` object keyed by group ID (matching `Settings::get_schema()` groups).
- **FR-3:** An optional `groups` parameter filters which setting groups are included. When omitted, all groups are exported.
- **FR-4:** Sensitive fields (API keys, passwords) marked with `'type' => 'password'` are excluded from export.
- **FR-5:** The export file is named `statute-seo-settings-{date}.json`.

### 5.2 Import
- **FR-6:** Import accepts a `.json` file upload via REST endpoint.
- **FR-7:** The import validates: (a) valid JSON, (b) contains `statute_seo_export` marker, (c) `settings` key is an object.
- **FR-8:** Only setting groups that exist in the current schema are imported; unknown groups are silently skipped.
- **FR-9:** Each field value is validated against its schema type (boolean, string, integer, array, select, multiselect).
- **FR-10:** On success, settings are merged via `Settings::update_from_nested()` and the response confirms which groups were imported.
- **FR-11:** On validation failure, no settings are changed and the response includes a descriptive error.

### 5.3 UI
- **FR-12:** A new "Import / Export" card appears in the Status & Tools page.
- **FR-13:** Export section shows checkboxes for each setting group with a "Download Export" button.
- **FR-14:** Import section shows a file upload area with drag-and-drop support and a "Import Settings" button.
- **FR-15:** Import shows a confirmation dialog listing the groups that will be overwritten before applying.

## 6. Security

- Both endpoints require `statute_seo_settings` or `manage_options` capability.
- File upload is validated for MIME type (`application/json`) and maximum size (1 MB).
- The JSON must contain a `statute_seo_export: true` marker to prevent importing arbitrary JSON files.
