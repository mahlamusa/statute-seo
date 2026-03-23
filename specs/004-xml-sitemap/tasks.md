# 004 - XML Sitemap: Tasks

**Depends on:** 003-frontend-meta-output
**Blocks:** None

---

## Tasks

- [ ] Create `src/PHP/Sitemap/SitemapRouter.php` with rewrite rules for `sitemap_index.xml` and `sitemap-{type}-{page}.xml`, register query vars, and intercept via `template_redirect` (`wp-plugin-development`, `wp-rest-api`) -- **L**
- [ ] Create `src/PHP/Sitemap/SitemapIndex.php` to generate the sitemap index XML listing all child sitemaps with `<loc>` and `<lastmod>` (`wp-plugin-development`) -- **M**
- [ ] Create `src/PHP/Sitemap/SitemapGenerator.php` with `generate_post_type_sitemap($post_type, $page)` method, respecting `items_per_page`, `exclude_posts`, and noindex filtering (`wp-plugin-development`, `wp-performance`) -- **L**
- [ ] Implement `generate_taxonomy_sitemap($taxonomy, $page)` in SitemapGenerator, respecting `exclude_terms`, `noindex_empty_taxonomies`, and term noindex meta (`wp-plugin-development`) -- **M**
- [ ] Implement `generate_author_sitemap($page)` in SitemapGenerator, respecting `authors_sitemap` and `disable_author_archives` settings (`wp-plugin-development`) -- **S**
- [ ] Implement `get_images_for_post($post)` in SitemapGenerator to extract featured image and content images when `include_images`/`include_featured_image` settings are enabled (`wp-plugin-development`) -- **M**
- [ ] Create `src/PHP/Sitemap/SitemapCache.php` with transient-based caching and invalidation on `save_post`, `delete_post`, `transition_post_status` hooks (`wp-plugin-development`, `wp-performance`) -- **M**
- [ ] Add `robots_txt` filter to append `Sitemap:` directive pointing to `/sitemap_index.xml` (`wp-plugin-development`) -- **S**
- [ ] Modify `src/PHP/Plugin.php` to register `SitemapRouter` hooks outside `is_admin()` block (`wp-plugin-development`) -- **S**
- [ ] Add rewrite rule flush to plugin activation hook so sitemap URLs resolve immediately (`wp-plugin-development`) -- **S**
- [ ] Set correct `Content-Type: application/xml; charset=UTF-8` headers and send proper XML declaration in sitemap responses (`wp-plugin-development`) -- **S**
- [ ] Test sitemap index, post type sitemaps, taxonomy sitemaps, and author sitemap for valid XML output and correct exclusions (`wp-plugin-development`, `wp-performance`) -- **M**
