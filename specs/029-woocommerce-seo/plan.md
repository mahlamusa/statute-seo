# Implementation Plan - WooCommerce SEO Module (029)

Add comprehensive SEO support for WooCommerce products, product categories, shop page, and WooCommerce-specific pages (cart, checkout, account). Includes Product schema with offers/prices/reviews, OG product tags, robots directives, and title/description variable replacements.

Reference: Rank Math `includes/modules/woocommerce/` (seo-by-rank-math, master branch).

## Proposed Changes

### 1. Module Management

- **[MODIFY] `src/PHP/Settings.php`** (~line 180): Add `woocommerce` settings group with fields for product title format, product description format, category title format, shop page title format, product schema toggle, OG product tags toggle.
- **[MODIFY] `src/PHP/Services/ModuleRegistry.php`** (~line 146-153): Set `has_settings => true` and `settings_url => 'admin.php?page=seo-maestro-settings#woocommerce'`.
- **[MODIFY] `src/PHP/Plugin.php`** (~line 36, ~line 187): Import `SeoMaestro\Frontend\WooCommerce` and bootstrap the module when enabled and WooCommerce is active.

### 2. Core WooCommerce Frontend Class

- **[NEW] `src/PHP/Frontend/WooCommerce.php`**: Core integration class.
  - `register_hooks()` — Suppress WooCommerce's built-in structured data output (`remove_action('wp_footer', ...)`), add `seo_maestro_schema_graph` filter for Product schema, add `seo_maestro_robots_directives` filter for cart/checkout/account noindex.
  - `is_product_page($post_id)` — Static helper: checks module enabled + WooCommerce active + `get_post_type() === 'product'`.
  - `is_shop_page()` — Static helper: checks `is_shop()`.
  - `is_product_taxonomy()` — Static helper: checks `is_product_category()` or `is_product_tag()`.
  - `get_product($post_id)` — Static helper: safely calls `wc_get_product()` with null check.
  - `build_product_schema($post)` — Build full Product schema entity (name, description, image, SKU, GTIN/MPN from post meta, brand, offers, aggregate rating, reviews).
  - `build_product_list_schema()` — Build ItemList schema for shop/category pages.
  - `filter_robots($directives)` — Return noindex for cart/checkout/account pages.

### 3. Title & Description Variables

- **[MODIFY] `src/PHP/Frontend/MetaOutput.php`** (~line 131, ~line 260, ~line 309):
  - In `get_seo_title()`: Add WooCommerce product title format fallback (`Settings::get('woocommerce', 'product_title_format')`) when on a single product page with no custom SEO title. Add shop page title format. Add product category term title format.
  - In `replace_title_vars()`: Add `%product_name%`, `%product_price%`, `%product_sku%`, `%product_category%` variables when `$post_id` is a product.
  - In `output_meta_description()`: Add WooCommerce product description format fallback using product short description then long description.

### 4. Schema Markup

- **[MODIFY] `src/PHP/Frontend/SchemaOutput.php`** (~line 77, ~line 292):
  - In `build_graph()`: Add Product schema for single product pages (delegated to `WooCommerce::build_product_schema()`).
  - Add `get_product_schema()` method or call it from the WooCommerce class via filter.
  - Product schema includes: name, description, image (featured + gallery), SKU, GTIN (from `_seo_maestro_gtin` meta), MPN (from `_seo_maestro_mpn` meta), brand (from `_seo_maestro_brand` meta or product category), offers (price, currency, availability, URL), aggregateRating (if reviews exist), review array (individual reviews with ratings).

### 5. Social Tags

- **[MODIFY] `src/PHP/Frontend/OpenGraphOutput.php`** (~line 113, ~line 131, ~line 270):
  - Set `og:type` to `product` on single product pages.
  - Add product OG namespace (`product: https://ogp.me/ns/product#`).
  - Add `product:price:amount`, `product:price:currency`, `product:availability`, `product:brand` tags.
  - Use product featured image as OG image.
  - Skip article-specific tags (`article:published_time`, etc.) for products.

### 6. Admin & Meta Controls

- **[MODIFY] `src/PHP/Admin/PostMetaBox.php`** (~line 39): Add `product` post type when WooCommerce module is enabled.

## Logic Flow

```
Plugin::register_hooks()
  → WooCommerce::register_hooks()
    → Remove WC's built-in structured data (avoid duplicate schema)
    → add_filter('seo_maestro_schema_graph')  → build_product_schema()
    → add_filter('seo_maestro_robots_directives') → noindex cart/checkout/account

MetaOutput::get_seo_title()
  → Check for custom SEO title meta
  → Fallback to WooCommerce product title format template

MetaOutput::replace_title_vars()
  → Detect product post type
  → Add %product_name%, %product_price%, %product_sku%, %product_category%

SchemaOutput::build_graph()
  → is_singular('product') && module enabled
  → Delegate to WooCommerce::build_product_schema()

OpenGraphOutput::build_og_tags()
  → is_singular('product')
  → Set og:type = product, add product:price:amount, etc.
```

## Verification Plan

### Playwright-cli (primary — browser testing)

- **Product page**: Navigate to a single product, verify `<title>`, `meta[name=description]`, `og:type=product`, `product:price:amount`, JSON-LD Product schema with offers/ratings
- **Shop page**: Verify shop page title uses shop title format
- **Product category**: Verify category title and ItemList schema
- **Cart/Checkout**: Verify `noindex` robots directive
- **Regressions**: Verify standard post/page SEO output unchanged

### MU plugin (secondary — server-side inspection)

Create `wp-content/mu-plugins/seo-maestro-test-woocommerce.php` to dump:
- Filtered schema graph via `seo_maestro_schema_graph`
- Filtered robots directives via `seo_maestro_robots_directives`
- WooCommerce product object state

## Acceptance Criteria

- [ ] Module appears in settings and can be toggled
- [ ] WooCommerce's built-in structured data is suppressed when module is active
- [ ] SEO meta box appears on product edit screen
- [ ] Product schema is valid JSON-LD with offers, price, availability, images
- [ ] GTIN, MPN, and brand appear in schema when set in SEO meta box
- [ ] Aggregate rating and reviews appear in schema when product has reviews
- [ ] Variable product prices handled (AggregateOffer or single Offer)
- [ ] OG tags include product-specific properties (`product:price:amount`, etc.)
- [ ] Cart, checkout, and account pages get `noindex, follow`
- [ ] Title/description templates work with WooCommerce variables
- [ ] No regressions on non-WooCommerce pages
