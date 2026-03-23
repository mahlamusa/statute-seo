# 016 - Bulk Actions: Optimize Content

**Priority:** P1
**Depends on:** 003, 010 (frontend meta output + security hardening already done)
**Blocks:** none
**Replaces:** The Content Optimizer admin page (specs/009) is deprecated in favor of native WordPress bulk actions on post list tables.

---

## Problem Statement

The dedicated Content Optimizer page duplicates functionality that belongs in WordPress's native post list tables. Users should be able to select posts in the standard Posts/Pages/Products list and run "Optimize Content" as a bulk action, just like "Move to Trash" or "Edit".

---

## Requirements

### R1: Remove Content Optimizer Admin Page
- Remove the "Content Optimizer" submenu page from the SEO Maestro admin menu
- Remove the `seo-maestro-optimizer` page registration from `Admin.php`
- Remove the `optimizer` entry from `$page_apps` in `Admin.php`
- Keep the Vue component file for reference but don't load it
- Remove the optimizer Vite entry point from production builds

### R2: Bulk Action on All Registered Post Types
- Add "Optimize SEO" bulk action to the post list table dropdown for ALL post types listed in `Settings::get('optimization', 'post_types')`
- Hook into `bulk_actions-edit-{post_type}` filter to add the action
- Hook into `handle_bulk_actions-edit-{post_type}` to process selected posts
- Queue each selected post for optimization via Action Scheduler (or wp_schedule_single_event fallback)
- Show admin notice with count: "X posts queued for SEO optimization"

### R3: Bulk Action on All Registered Post Types - Audit
- Add "Run SEO Audit" bulk action alongside "Optimize SEO"
- Queue each selected post for audit via existing `seo_maestro_run_audit_post` hook
- Show admin notice: "X posts queued for SEO audit"

### R4: SEO Score Column in Post List
- The existing `PostListTableColumns` already shows SEO score - ensure it's visible and sortable
- Add sortable support: clicking the SEO Score column header sorts by `_seo_maestro_score` meta value

---

## Acceptance Criteria

- [ ] Content Optimizer page is removed from admin menu
- [ ] "Optimize SEO" appears in bulk actions dropdown on Posts, Pages, and all configured post types
- [ ] "Run SEO Audit" appears in bulk actions dropdown
- [ ] Selecting 5 posts and clicking "Optimize SEO" queues 5 optimization jobs
- [ ] Admin notice confirms how many posts were queued
- [ ] SEO Score column is sortable in the post list table
- [ ] WooCommerce Products list also shows the bulk actions if products are in post_types setting

---

## Out of Scope
- Individual post optimize buttons in the list table (covered by 017)
- AI content writer (covered by 018)
