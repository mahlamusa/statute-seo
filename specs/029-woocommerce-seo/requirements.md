# 029 - WooCommerce SEO Module

**Priority:** P2 (Medium)
**Depends on:** None
**Blocks:** None

---

## Problem Statement

The WooCommerce module is registered but not implemented. WooCommerce products need specialized SEO controls for product schema, prices, availability, and reviews.

---

## Requirements

### R1: Module Enable/Disable

- Check `ModuleRegistry::is_enabled('woocommerce')` before adding any WooCommerce SEO
- When disabled, WooCommerce content has no SEO Maestro controls
- When enabled, add SEO controls for products and shop pages

### R2: WooCommerce Detection

- Check if WooCommerce is active: `class_exists('WooCommerce')`
- If WooCommerce not active, module does nothing
- Show notice in module card if WooCommerce is not installed

### R3: Product SEO Meta Box

- Add SEO meta box to `product` post type
- Support standard fields: title, description, robots, canonical
- Add product-specific fields:
  - `brand` (text) - Product brand name
  - `gtin` (text) - Global Trade Item Number
  - `mpn` (text) - Manufacturer Part Number

### R4: Product Schema Output

- Output `Product` schema on single product pages:
  ```json
  {
    "@context": "https://schema.org",
    "@type": "Product",
    "name": "Product Name",
    "description": "Product description",
    "image": ["..."],
    "brand": {"@type": "Brand", "name": "..."},
    "sku": "...",
    "gtin": "...",
    "mpn": "...",
    "offers": {
      "@type": "Offer",
      "price": "29.99",
      "priceCurrency": "USD",
      "availability": "https://schema.org/InStock",
      "url": "..."
    },
    "aggregateRating": {...},
    "review": [...]
  }
  ```
- Get price from WooCommerce product object
- Get currency from WooCommerce settings
- Get availability from stock status

### R5: Product Category Schema

- Output `ItemList` schema on product category pages
- Include products in the category
- Support pagination

### R6: Shop Page SEO

- Add SEO controls for main shop page
- Title/description templates
- Configure via WooCommerce settings integration

### R7: Open Graph Product Tags

- Add product-specific OG tags:
  - `og:type` = `product`
  - `product:price:amount`
  - `product:price:currency`
  - `product:availability`
  - `product:brand`

### R8: Review/Rating Integration

- Include aggregate rating in schema if product has reviews
- Use WooCommerce review data
- Only include if rating count > 0

---

## Settings Schema

```php
'woocommerce' => [
    'label' => 'WooCommerce SEO',
    'fields' => [
        'product_title_format' => [
            'label' => 'Product title format',
            'type' => 'string',
            'default' => '%title% - %sitename%',
        ],
        'category_title_format' => [
            'label' => 'Category title format',
            'type' => 'string',
            'default' => '%term_title% Products - %sitename%',
        ],
        'shop_title_format' => [
            'label' => 'Shop page title',
            'type' => 'string',
            'default' => 'Shop - %sitename%',
        ],
        'enable_product_schema' => [
            'label' => 'Enable Product schema',
            'type' => 'boolean',
            'default' => true,
        ],
        'enable_og_product' => [
            'label' => 'Enable Product OG tags',
            'type' => 'boolean',
            'default' => true,
        ],
    ],
],
```

---

## Acceptance Criteria

1. Module only activates when WooCommerce is installed and active
2. SEO meta box appears on product edit screen
3. Product schema is valid per Google requirements
4. Price, availability, brand are correctly included
5. OG tags include product-specific properties
6. Reviews/ratings appear in schema when available
7. Category pages have ItemList schema

---

## Implementation Notes

- Reference: Rank Math `includes/modules/woocommerce/` directory
- Use `wc_get_product($post_id)` to get product object
- Price: `$product->get_price()`
- Stock status: `$product->get_stock_status()`
- Reviews: `$product->get_average_rating()`, `$product->get_review_count()`
- Currency: `get_woocommerce_currency()`
- Test schema with Google Rich Results Test
