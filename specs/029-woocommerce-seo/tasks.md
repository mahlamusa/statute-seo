# Tasks - WooCommerce SEO Module (029)

## Research & Planning
- [x] Research WooCommerce conditional functions and API
- [x] Research Rank Math WooCommerce SEO implementation
- [x] Map codebase integration points (line numbers, patterns)
- [x] Create requirements.md
- [x] Create plan.md

## Development

### Phase 1: Core Setup
- [ ] Update `src/PHP/Settings.php` — Add `woocommerce` settings group after `web_stories` (~line 180) with fields: `product_title_format` (`%product_name% - %sitename%`), `product_desc_format` (`%product_shortdesc%`), `category_title_format` (`%term_title% Products - %sitename%`), `shop_title_format` (`Shop - %sitename%`), `enable_product_schema` (bool, true), `enable_og_product` (bool, true).
- [ ] Update `src/PHP/Services/ModuleRegistry.php` — Set `has_settings => true` and `settings_url => 'admin.php?page=seo-maestro-settings#woocommerce'` on the existing `woocommerce` entry (~line 146-153).
- [ ] Update `src/PHP/Plugin.php` — Add `use SeoMaestro\Frontend\WooCommerce;` import (~line 36). Add bootstrap block after web-stories (~line 187): `if (ModuleRegistry::is_enabled('woocommerce') && class_exists('WooCommerce')) { ... }`.

### Phase 2: WooCommerce Frontend Class
- [ ] Create `src/PHP/Frontend/WooCommerce.php` with:
  - `register_hooks()` — Remove WC structured data actions, add `seo_maestro_schema_graph` and `seo_maestro_robots_directives` filters.
  - `is_product_page($post_id)` — Static: module enabled + `class_exists('WooCommerce')` + `get_post_type() === 'product'`.
  - `is_shop_page()` — Static: module enabled + `function_exists('is_shop')` + `is_shop()`.
  - `is_product_taxonomy()` — Static: module enabled + `function_exists('is_product_category')` + (`is_product_category()` || `is_product_tag()`).
  - `get_product($post_id)` — Static: `class_exists('WooCommerce')` + `wc_get_product($post_id)` with null check.
  - `build_product_schema($post)` — Full Product schema (name, description, images, SKU, GTIN/MPN from `_seo_maestro_gtin`/`_seo_maestro_mpn`/`_seo_maestro_brand` meta, offers with price/currency/availability, aggregateRating, reviews).
  - `build_product_list_schema()` — ItemList for shop/category pages (up to 10 products).
  - `filter_robots($directives)` — Return `['index' => 'noindex', 'follow' => 'follow']` for cart/checkout/account pages.

### Phase 3: Title & Description
- [ ] Update `src/PHP/Frontend/MetaOutput.php`:
  - Add `use SeoMaestro\Frontend\WooCommerce;` import.
  - In `get_seo_title()` (~line 131): After WebStories check, add WooCommerce product title format fallback (`Settings::get('woocommerce', 'product_title_format')`) when `WooCommerce::is_product_page($post_id)`. Add shop page fallback when `WooCommerce::is_shop_page()`. Add product category fallback when `WooCommerce::is_product_taxonomy()`.
  - In `replace_title_vars()` (~line 260): After BuddyPress block, add WooCommerce variables block — `%product_name%` (`$product->get_name()`), `%product_price%` (`wc_price($product->get_price())` formatted), `%product_sku%` (`$product->get_sku()`), `%product_category%` (`wc_get_product_category_list()`), `%product_shortdesc%` (`$product->get_short_description()`).
  - In `output_meta_description()` (~line 309): Add WooCommerce product description fallback — use `Settings::get('woocommerce', 'product_desc_format')` with `replace_title_vars()`, fallback to product short description, then long description (truncated to 156 chars).

### Phase 4: Schema Markup
- [ ] Update `src/PHP/Frontend/SchemaOutput.php`:
  - Add `use SeoMaestro\Frontend\WooCommerce;` import.
  - In `build_graph()` (~line 77): After WebStories check, add condition for single product pages — `if ($post instanceof WP_Post && WooCommerce::is_product_page($post->ID) && Settings::get('woocommerce', 'enable_product_schema', true))` → add Product schema via `WooCommerce::build_product_schema($post)`.
  - Add shop/category page schema: `if (WooCommerce::is_shop_page() || WooCommerce::is_product_taxonomy())` → add ItemList via `WooCommerce::build_product_list_schema()`.

### Phase 5: Social Tags
- [ ] Update `src/PHP/Frontend/OpenGraphOutput.php`:
  - Add `use SeoMaestro\Frontend\WooCommerce;` import.
  - In `build_og_tags()` (~line 113): Change `og:type` logic — when `WooCommerce::is_product_page($post_id)`, set `og:type => 'product'` and skip article-specific tags. Add `product:price:amount`, `product:price:currency`, `product:availability`, `product:brand` tags. Skip for variable products (price output).
  - Add product OG namespace via `add_filter('language_attributes', ...)` to inject `product:` prefix.

### Phase 6: Admin & Meta
- [ ] Update `src/PHP/Admin/PostMetaBox.php` (~line 39): Add `product` post type when `ModuleRegistry::is_enabled('woocommerce') && class_exists('WooCommerce')`.

## Verification
- [ ] Create MU plugin `wp-content/mu-plugins/seo-maestro-test-woocommerce.php` for server-side schema graph and robots directive inspection
- [ ] Playwright-cli: verify product page title uses product title format
- [ ] Playwright-cli: verify product page meta description
- [ ] Playwright-cli: verify `og:type=product` and `product:price:amount` on product page
- [ ] Playwright-cli: extract and validate JSON-LD Product schema (offers, price, availability)
- [ ] Playwright-cli: verify aggregate rating appears in schema for reviewed product
- [ ] Playwright-cli: verify `noindex` on cart page
- [ ] Playwright-cli: verify `noindex` on checkout page
- [ ] Playwright-cli: verify shop page title uses shop title format
- [ ] Playwright-cli: verify no regressions on standard posts/pages
- [ ] Remove test MU plugin after verification
- [ ] Final code quality audit (run /simplify)
