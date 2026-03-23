# 012 - Breadcrumbs & Webmaster Tools: Tasks

**Depends on**: 003-frontend-meta-output

## Breadcrumbs

- [ ] Create `src/PHP/Frontend/Breadcrumbs.php` with trail building logic for all page types (singular post, page, CPT, archive, search, 404) (`wp-plugin-development`) - **L**
- [ ] Implement breadcrumb HTML rendering with configurable separator, home URL, and home label from settings (`wp-plugin-development`) - **M**
- [ ] Add `seo_maestro/breadcrumbs/items` filter for theme/plugin customization of trail items (`wp-plugin-development`) - **S**
- [ ] Register `[seo_maestro_breadcrumbs]` shortcode in Plugin.php (`wp-plugin-development`) - **S**
- [ ] Create global `seo_maestro_breadcrumbs()` PHP function for theme template usage (`wp-plugin-development`) - **S**
- [ ] Output BreadcrumbList JSON-LD schema in `wp_head` alongside visual breadcrumbs (`wp-plugin-development`, `marketing-skills:schema-markup`) - **M**
- [ ] Wrap breadcrumb output in semantic `<nav>` element with ARIA attributes (`wp-plugin-development`) - **S**

## Webmaster Verification Tags

- [ ] Create `src/PHP/Frontend/WebmasterTags.php` to output Google and Bing verification meta tags in `wp_head` (`wp-plugin-development`) - **S**
- [ ] Read `general.google_verify` and `general.bing_verify` from Settings, output only when non-empty (`wp-plugin-development`) - **S**

## Link Modifier

- [ ] Create `src/PHP/Frontend/LinkModifier.php` hooking into `the_content` filter (`wp-plugin-development`) - **M**
- [ ] Implement nofollow for external links when `general.nofollow_external_links` is enabled (`wp-plugin-development`) - **M**
- [ ] Implement `target="_blank" rel="noopener"` for external links when `general.new_window_external_links` is enabled (`wp-plugin-development`) - **S**
- [ ] Ensure internal links (same domain) are never modified (`wp-plugin-development`) - **S**
- [ ] Ensure existing attributes are preserved (do not duplicate `nofollow` or `target`) (`wp-plugin-development`) - **S**

## Strip Category Base

- [ ] Create `src/PHP/Frontend/CategoryBase.php` with rewrite rule modifications (`wp-plugin-development`) - **M**
- [ ] Add redirect from old `/category/slug` URLs to `/slug` when setting is enabled (`wp-plugin-development`) - **S**

## Integration

- [ ] Hook all Frontend classes into Plugin.php with appropriate actions/filters (`wp-plugin-development`) - **S**
- [ ] Test breadcrumbs on posts, pages, custom post types, categories, and archives (`wp-plugin-development`) - **M**
- [ ] Validate BreadcrumbList JSON-LD with Google Rich Results Test (`marketing-skills:schema-markup`) - **S**
