# 006 - Social/OG/Schema: Tasks

**Depends on:** 003-frontend-meta-output
**Blocks:** 007-editor-panel-enhancements

---

## Tasks

- [ ] Create `src/PHP/Frontend/OpenGraphOutput.php` with `register_hooks()` hooking into `wp_head` at priority 5, outputting `og:title`, `og:description`, `og:image`, `og:type`, `og:url`, `og:site_name`, `og:locale` (`wp-plugin-development`, `marketing-skills:seo-audit`) -- **L**
- [ ] Implement OG fallback chain: `_seo_maestro_facebook_*` meta -> `_seo_maestro_title`/`_seo_maestro_meta_description` -> WordPress defaults (post title, excerpt, featured image) (`wp-plugin-development`) -- **M**
- [ ] Implement `og:image:width`/`og:image:height` by resolving attachment metadata via `wp_get_attachment_metadata()` (`wp-plugin-development`) -- **S**
- [ ] Implement `article:published_time`, `article:modified_time`, `article:author` OG tags for post types (`wp-plugin-development`) -- **S**
- [ ] Add `xmlns:og` namespace to `<html>` tag via `language_attributes` filter (`wp-plugin-development`) -- **S**
- [ ] Create `src/PHP/Frontend/TwitterCardOutput.php` with `register_hooks()` hooking into `wp_head` at priority 6, outputting `twitter:card`, `twitter:title`, `twitter:description`, `twitter:image` (`wp-plugin-development`) -- **M**
- [ ] Implement `_seo_maestro_twitter_use_facebook` flag to mirror Facebook values to Twitter Card fields (`wp-plugin-development`) -- **S**
- [ ] Implement Twitter fallback chain: `_seo_maestro_twitter_*` meta -> OG values -> SEO meta -> WordPress defaults (`wp-plugin-development`) -- **M**
- [ ] Create `src/PHP/Frontend/SchemaOutput.php` with `register_hooks()` hooking into `wp_head` at priority 10, outputting `<script type="application/ld+json">` (`wp-plugin-development`, `marketing-skills:schema-markup`) -- **L**
- [ ] Implement WebSite schema with `name`, `url`, `potentialAction` (SearchAction) on all pages (`marketing-skills:schema-markup`) -- **M**
- [ ] Implement WebPage and Article/BlogPosting schema on singular posts with `headline`, `description`, `datePublished`, `dateModified`, `author`, `image`, `publisher` (`marketing-skills:schema-markup`) -- **M**
- [ ] Implement BreadcrumbList schema using page hierarchy (home > category > post), respect `_seo_maestro_breadcrumb_title` meta (`marketing-skills:schema-markup`) -- **M**
- [ ] Implement Organization/Person schema based on `knowledgegraph_type` setting (`marketing-skills:schema-markup`) -- **S**
- [ ] Implement OG and Twitter tag output for taxonomy and author archives using term/user meta (`wp-plugin-development`) -- **M**
- [ ] Modify `src/PHP/Plugin.php` to register OpenGraphOutput, TwitterCardOutput, and SchemaOutput hooks alongside MetaOutput (`wp-plugin-development`) -- **S**
- [ ] Validate output with Facebook Sharing Debugger, Twitter Card Validator, and Google Rich Results Test (`marketing-skills:seo-audit`) -- **M**
