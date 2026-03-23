# 016 - Bulk Actions: Optimize Content - Plan

---

## Files to Modify

### 1. `src/PHP/Admin.php`
- Remove `seo-maestro-optimizer` from `$page_apps` array
- Remove the optimizer submenu page from `register_menu()`

### 2. `src/PHP/Admin/PostListTableColumns.php`
- Add sortable support for SEO Score column via `manage_edit-{post_type}_sortable_columns` filter
- Hook `pre_get_posts` to handle sorting by `_seo_maestro_score` meta value

## Files to Create

### 3. `src/PHP/Admin/BulkActions.php`
- **Class:** `SeoMaestro\Admin\BulkActions`
- `register_hooks()` - dynamically registers bulk actions for all configured post types
- For each post type in `Settings::get('optimization', 'post_types')`:
  - Filter `bulk_actions-edit-{post_type}` to add "Optimize SEO" and "Run SEO Audit"
  - Action `handle_bulk_actions-edit-{post_type}` to process selected post IDs
- `handle_optimize($redirect_to, $action, $post_ids)` - queue each post via Action Scheduler
- `handle_audit($redirect_to, $action, $post_ids)` - queue each post for audit
- `show_admin_notice()` - display success notice with count via `admin_notices` hook
- Use URL params `seo_maestro_optimized` and `seo_maestro_audited` to pass counts through redirect

## Files to Modify

### 4. `src/PHP/Plugin.php`
- In `register_hooks()` inside `is_admin()` block, instantiate and register `BulkActions`

### 5. `vite.config.js`
- Remove the optimizer entry point (or comment it out)

---

## Key Design Decisions

1. **Dynamic post type registration** - Loop through configured post types at runtime rather than hardcoding. This means WooCommerce products and custom post types get bulk actions automatically.

2. **Action Scheduler for bulk** - Don't process all posts synchronously during the bulk action handler. Queue each one via Action Scheduler so the admin redirect isn't blocked.

3. **Keep Vue component** - Don't delete ContentOptimizer.vue, just don't load it. It may be useful for reference or could be repurposed.
