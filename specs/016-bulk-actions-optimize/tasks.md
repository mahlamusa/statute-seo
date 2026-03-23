# 016 - Bulk Actions: Optimize Content - Tasks

**Depends on:** none (existing infrastructure sufficient)
**Blocks:** none

---

## Remove Content Optimizer Page

- [ ] Remove `seo-maestro-optimizer` entry from `$page_apps` in `Admin.php` (`wp-plugin-development`) **[S]**
- [ ] Remove optimizer `add_submenu_page()` call from `Admin::register_menu()` (`wp-plugin-development`) **[S]**
- [ ] Remove or comment out optimizer entry in `vite.config.js` (`wp-plugin-development`) **[S]**

## Create Bulk Actions

- [ ] Create `src/PHP/Admin/BulkActions.php` with `register_hooks()` that loops `Settings::get('optimization', 'post_types')` and registers filters/actions per post type (`wp-plugin-development`) **[M]**
- [ ] Implement `bulk_actions-edit-{post_type}` filter to add "Optimize SEO" and "Run SEO Audit" options (`wp-plugin-development`) **[S]**
- [ ] Implement `handle_bulk_actions-edit-{post_type}` handler for optimize: queue each post ID via `as_enqueue_async_action('seo_maestro_optimize_post', [$id])` with wp_schedule fallback (`wp-plugin-development`) **[M]**
- [ ] Implement handler for audit: queue each post ID via `as_enqueue_async_action('seo_maestro_run_audit_post', [$id])` (`wp-plugin-development`) **[S]**
- [ ] Add admin notice via `admin_notices` hook showing "X posts queued for optimization/audit" using URL query params (`wp-plugin-development`) **[S]**
- [ ] Add nonce verification in bulk action handlers (`harden`) **[S]**

## Sortable SEO Score Column

- [ ] Add `manage_edit-{post_type}_sortable_columns` filter in `PostListTableColumns` for SEO Score (`wp-plugin-development`) **[S]**
- [ ] Hook `pre_get_posts` to set `meta_key` and `orderby` when sorting by score (`wp-plugin-development`) **[M]**

## Integration

- [ ] Register `BulkActions` in `Plugin.php` inside `is_admin()` block (`wp-plugin-development`) **[S]**
- [ ] Test bulk optimize on Posts list with 3+ selected posts (`wp-plugin-development`) **[M]**
- [ ] Test bulk audit on Pages list (`wp-plugin-development`) **[S]**
- [ ] Test that WooCommerce Products list shows bulk actions when products in post_types setting (`wp-plugin-development`) **[S]**
- [ ] Verify SEO Score column sorts correctly ascending/descending (`wp-plugin-development`) **[S]**
