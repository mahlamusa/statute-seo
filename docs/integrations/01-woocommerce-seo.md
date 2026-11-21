---
title: WooCommerce SEO
slug: woocommerce-seo
category: integrations
category_title: Integrations
tags: [woocommerce, schema, titles, social]
order: 1
excerpt: Give your WooCommerce products search-friendly titles and descriptions, Product structured data with price and stock, and product sharing tags.
plan: free
screenshots: [integrations--woocommerce-seo--01-modules-integrations.png, integrations--woocommerce-seo--02-settings.png, integrations--woocommerce-seo--03-product-schema.png, integrations--woocommerce-seo--04-product-meta-tags.png, integrations--woocommerce-seo--05-product-identifiers.png]
updated: 2026-11-21
---

The WooCommerce module adds product SEO to your shop: title and description templates for products, title templates for product categories and the shop page, Product structured data built from your WooCommerce data, and Open Graph product tags for sharing. It is part of the free plugin.

## Before you start

- WooCommerce must be installed and active.
- To list products in your XML sitemap, the **Sitemap** module must be on and **Products** must be ticked in your post types (step 4 below).

## 1. Check the WooCommerce module is on

Statute SEO switches the WooCommerce module on by itself when WooCommerce is active. If you switched it off earlier, it stays off until you switch it back on:

1. Go to **Statute SEO > Modules**.
2. Scroll to **Integrations** and find the **WooCommerce** card.
3. Make sure its switch is on. The card shows a green **Active** label and a **Settings** link.

If the card shows **Missing: WooCommerce**, WooCommerce is not active on this site.

![The Integrations section of the Modules page, with WooCommerce active](../_media/integrations--woocommerce-seo--01-modules-integrations.png)

## 2. Set the product, category and shop templates

1. Go to **Statute SEO > Settings** and choose **WooCommerce SEO** under **Integrations** in the sidebar (or click **Settings** on the module card).
2. Edit the templates:

   | Setting | Default | Used for |
   |---|---|---|
   | **Product title format** | `%product_name% - %sitename%` | The browser title of single product pages. |
   | **Product description format** | `%product_shortdesc%` | The meta description of single product pages. |
   | **Category title format** | `%term_title% Products - %sitename%` | The browser title of product category and product tag pages. |
   | **Shop page title** | `Shop - %sitename%` | The browser title of the main shop page. |

3. Leave **Enable Product schema** and **Enable Product OG tags** on unless another plugin already adds product structured data or product sharing tags. While **Enable Product schema** is on, Statute SEO removes WooCommerce's own product structured data; switch it off and WooCommerce prints its own again.
4. Click **Save changes**.

![WooCommerce SEO settings: title and description formats and the schema and OG switches](../_media/integrations--woocommerce-seo--02-settings.png)

### Variables you can use

| Variable | Replaced with |
|---|---|
| `%product_name%` | The product name. |
| `%product_sku%` | The product SKU. |
| `%product_price%` | The price the shop shows, as plain text, for example `$10.00`. |
| `%product_category%` | The product's categories, separated by commas. |
| `%product_shortdesc%` | The product short description, without HTML. |
| `%term_title%` | The category or tag name (category title format only). |
| `%sitename%` | Your site title. |
| `%sep%` | The title separator set in **Settings > Titles & Meta**. |

### Which title and description win

- A title or description you write for a product in the SEO drawer (**Edit SEO**) always wins over the templates.
- Without one, the product templates apply.
- If the product description template comes out empty (for example, the product has no short description), Statute SEO uses the short description, or failing that the first 156 characters of the full description.
- A title you set for a product category in its SEO drawer wins over the category title format.

## 3. Add the brand, MPN and GTIN

Google uses these product identifiers to match your product with the same product elsewhere. Statute SEO adds them to the Product structured data when they are set.

1. Edit a product and open the **Inventory** tab in **Product data**.
2. Fill in **Brand** and **MPN** (manufacturer part number), below the SKU. Leave **Brand** empty to use the product's brand from WooCommerce Brands, if your shop uses it.
3. For the GTIN, fill in WooCommerce's own **GTIN, UPC, EAN, or ISBN** field on the same tab.
4. Click **Update**.

![Brand, MPN and GTIN fields on the product Inventory tab](../_media/integrations--woocommerce-seo--05-product-identifiers.png)

## 4. Add products to the sitemap and the audit

1. Go to **Statute SEO > Settings > Optimization**.
2. Tick **Products** in **Post types** and save.

Products then appear in the XML sitemap, get SEO columns in **Products > All Products**, are scored by the audit and can be used with the bulk actions. Product categories and product tags are listed in the sitemap automatically, because they are public taxonomies.

## What you see on the front end

Open a product page and view its source (right-click > **View Page Source**).

**Title and description.** The `<title>` follows your product title format, for example `Docs demo: product - My Shop`, and the meta description comes from the product short description.

**Product structured data.** The JSON-LD block that Statute SEO prints in the head contains a `Product` item with:

- name, URL, description and SKU;
- brand, GTIN and MPN, when the product has them (see below);
- up to 10 images (the product image first, then the gallery);
- an `Offer` with the price, currency, stock status and URL;
- when the product has rated reviews, an `aggregateRating` and up to 10 `Review` items.

![Product structured data in the page source of a demo product](../_media/integrations--woocommerce-seo--03-product-schema.png)

Statute SEO's Product item replaces WooCommerce's own product structured data, so search engines see one Product description of the page, not two.

For a variable product, the `Product` item lists one `Offer` for each variation that can be bought (up to 50), each with its own price, stock status, link and, where set, SKU. Variations without a price are left out. The variations are not output as separate `Product` items in a `ProductGroup`.

The shop page and product category and tag pages get an `ItemList` of the first 10 products on the page.

**Sharing tags.** Product pages get `og:type` set to `product`, plus `product:price:amount`, `product:price:currency` (simple products), `product:availability` (`instock`, `oos` or `pending`) and, when the product has a brand, `product:brand`.

![Product Open Graph tags, Twitter tags and the title in the page source](../_media/integrations--woocommerce-seo--04-product-meta-tags.png)

**Cart, checkout and account pages** get `noindex`, so they stay out of search results.

## Write product titles and descriptions with AI

If your site is connected to Statute Cloud, you can fill in missing product titles and descriptions in bulk: on **Products > All Products**, select products and choose **Generate SEO titles and descriptions** from **Bulk actions**. It costs 1 credit per product. Products must be ticked in **Post types** (step 4) for the bulk action to appear. See [Write titles and descriptions for many posts](../ai-tools/05-bulk-titles-and-descriptions.md).

To write the product description and short description themselves, use the **Content AI** bar on the product screen. See [Write product copy for WooCommerce](../content-ai/10-content-ai-woocommerce.md).

## Tips

- Keep product title formats short. The product name plus the site name is usually enough; long titles get cut off in search results.
- Write a short description for every product. It is the default meta description and the description in the Product structured data.
- Check a product page with Google's Rich Results Test after you change the settings.

## Troubleshooting

- **The WooCommerce SEO section is missing in Settings.** The WooCommerce module is off, or WooCommerce is not active. See step 1.
- **Products are not in the sitemap.** Tick **Products** in **Settings > Optimization**, and check that the Sitemap module is on.
- **The product title does not change.** A custom SEO title set in the product's SEO drawer wins over the template. Also check that **Rewrite title** is on in **Settings > Titles & Meta**.

## Related

- [Manage modules](../modules/01-manage-modules.md)
- [Choose which post types to optimise](../settings-and-tools/02-choose-post-types.md)
- [Write product copy for WooCommerce](../content-ai/10-content-ai-woocommerce.md)
- [Write with Content AI in Elementor](../content-ai/11-elementor.md)
- [Structured data overview](../titles-meta-and-schema/08-structured-data-overview.md)
- [Set up XML sitemaps](../sitemaps-and-indexing/01-xml-sitemaps.md)
- [Write titles and descriptions for many posts](../ai-tools/05-bulk-titles-and-descriptions.md)
- [Write image alt text with AI](../ai-tools/14-ai-image-alt-text.md)
