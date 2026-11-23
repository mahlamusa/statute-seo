<?php
namespace StatuteSeo\Frontend;

use StatuteSeo\Admin\ProductSchemaFields;
use StatuteSeo\Settings;
use StatuteSeo\Services\ModuleRegistry;
use WC_Product;
use WC_Product_Variable;
use WP_Comment;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * WooCommerce SEO integration.
 *
 * @since 1.0.0
 */
class WooCommerce {

    /**
     * Cached module enabled state.
     *
     * @var bool|null
     */
    private static $enabled = null;

    /**
     * Most variation offers printed for one variable product.
     *
     * Keeps the JSON-LD and the number of variation lookups bounded on
     * products with very many variations.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const MAX_VARIATION_OFFERS = 50;

    /**
     * Register hooks.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_filter( 'statute_seo_schema_graph', array( $this, 'add_schema_graph' ) );
        add_filter( 'statute_seo_robots_directives', array( $this, 'filter_robots_directives' ) );
    }

    /**
     * Check if the WooCommerce SEO module is enabled.
     *
     * @return bool
     */
    public static function is_module_enabled(): bool {
        if ( null === self::$enabled ) {
            self::$enabled = ModuleRegistry::is_enabled( 'woocommerce' ) && class_exists( 'WooCommerce' );
        }
        return self::$enabled;
    }

    /**
     * Check if the current page is a single product page.
     *
     * @param int $post_id Post ID.
     * @return bool
     */
    public static function is_product_page( $post_id ): bool {
        return self::is_module_enabled() && 'product' === get_post_type( $post_id );
    }

    /**
     * Check if the current page is the shop page.
     *
     * @return bool
     */
    public static function is_shop_page(): bool {
        return self::is_module_enabled() && function_exists( 'is_shop' ) && is_shop();
    }

    /**
     * Check if the current page is a product taxonomy (category or tag).
     *
     * @return bool
     */
    public static function is_product_taxonomy(): bool {
        return self::is_module_enabled() && function_exists( 'is_product_category' ) && ( is_product_category() || is_product_tag() );
    }

    /**
     * Per-request memoisation cache for `get_product()`.
     *
     * `wc_get_product` hydrates a full product object (with all meta) and is
     * called multiple times per page from MetaOutput, OpenGraphOutput,
     * SchemaOutput, etc.
     *
     * @var array<int, WC_Product|null>
     */
    private static $product_cache = array();

    /**
     * Get a WooCommerce product object by post ID.
     *
     * @param int $post_id Post ID.
     * @return WC_Product|null
     */
    public static function get_product( $post_id ) {
        $post_id = (int) $post_id;
        if ( array_key_exists( $post_id, self::$product_cache ) ) {
            return self::$product_cache[ $post_id ];
        }

        if ( ! class_exists( 'WooCommerce' ) || ! function_exists( 'wc_get_product' ) ) {
            self::$product_cache[ $post_id ] = null;
            return null;
        }

        $product                         = wc_get_product( $post_id );
        self::$product_cache[ $post_id ] = $product ? $product : null;
        return self::$product_cache[ $post_id ];
    }

    /**
     * Get a product's price as plain text, for titles and descriptions.
     *
     * The get_price_html() method returns markup, and for a product on sale both the
     * regular and the sale price. This is the price the shop shows, with the
     * shop's tax display and currency format, without any HTML or entities.
     *
     * @since 1.0.0
     *
     * @param WC_Product $product Product.
     *
     * @return string Formatted price, for example "$10.00", or an empty string when the product has no price.
     */
    public static function get_plain_price( WC_Product $product ): string {
        if ( '' === (string) $product->get_price() ) {
            return '';
        }

        $price = wp_strip_all_tags( wc_price( wc_get_price_to_display( $product ) ) );

        return trim( html_entity_decode( $price, ENT_QUOTES, 'UTF-8' ) );
    }

    /**
     * Get a product's brand name.
     *
     * The Brand field Statute SEO adds to the product Inventory tab wins when
     * it is set. Otherwise the product's first WooCommerce Brands term is
     * used, on WooCommerce versions that have the Brands taxonomy.
     *
     * @since 1.0.0
     *
     * @param int $post_id Product post ID.
     *
     * @return string Brand name, or an empty string when the product has none.
     */
    public static function get_brand( int $post_id ): string {
        $brand = get_post_meta( $post_id, ProductSchemaFields::BRAND_META_KEY, true );
        if ( is_string( $brand ) && '' !== $brand ) {
            return $brand;
        }

        if ( ! taxonomy_exists( 'product_brand' ) ) {
            return '';
        }

        $terms = get_the_terms( $post_id, 'product_brand' );
        if ( ! is_array( $terms ) || empty( $terms ) ) {
            return '';
        }

        return reset( $terms )->name;
    }

    /**
     * Add Product or ItemList schema to the graph.
     *
     * @param array $graph Schema graph items.
     * @return array
     */
    public function add_schema_graph( array $graph ): array {
        // Single product page.
        if ( is_singular( 'product' ) && Settings::get( 'woocommerce', 'enable_product_schema', true ) ) {
            $post = get_queried_object();
            if ( $post instanceof WP_Post ) {
                $product_schema = $this->build_product_schema( $post );
                if ( ! empty( $product_schema ) ) {
                    $graph[] = $product_schema;
                }
            }
        }

        // Shop page or product category/tag archive.
        if ( self::is_shop_page() || self::is_product_taxonomy() ) {
            $list_schema = $this->build_product_list_schema();
            if ( ! empty( $list_schema ) ) {
                $graph[] = $list_schema;
            }
        }

        return $graph;
    }

    /**
     * Filter robots directives for WooCommerce pages.
     *
     * @param array $directives Robots directives.
     * @return array
     */
    public function filter_robots_directives( array $directives ): array {
        if ( ! self::is_module_enabled() ) {
            return $directives;
        }

        // Noindex cart, checkout, and account pages.
        if ( function_exists( 'is_cart' ) && is_cart() ) {
            $directives['index'] = 'noindex';
        } elseif ( function_exists( 'is_checkout' ) && is_checkout() ) {
            $directives['index'] = 'noindex';
        } elseif ( function_exists( 'is_account_page' ) && is_account_page() ) {
            $directives['index'] = 'noindex';
        }

        return $directives;
    }

    /**
     * Build Product schema for a single product.
     *
     * The brand and MPN come from the fields Statute SEO adds to the product
     * Inventory tab, the brand falling back to the WooCommerce Brands term,
     * and the GTIN from WooCommerce's own GTIN field.
     *
     * @since 1.0.0
     *
     * @param WP_Post $post Product post object.
     *
     * @return array Product entity, or an empty array when the post is not a product.
     */
    private function build_product_schema( WP_Post $post ): array {
        $product = self::get_product( $post->ID );
        if ( ! $product ) {
            return array();
        }

        $permalink = get_permalink( $post->ID );

        $schema = array(
            '@type' => 'Product',
            '@id'   => $permalink . '#product',
            'name'  => SchemaOutput::plain_text( $product->get_name() ),
            'url'   => $permalink,
        );

        $seo_description = get_post_meta( $post->ID, '_statute_seo_meta_description', true );
        if ( is_string( $seo_description ) && '' !== $seo_description ) {
            $schema['description'] = SchemaOutput::plain_text( $seo_description );
        } elseif ( ! ProtectedPost::is_protected( $post ) ) {
            $short_desc            = $product->get_short_description();
            $schema['description'] = SchemaOutput::plain_text( ! empty( $short_desc ) ? $short_desc : wp_strip_all_tags( $post->post_excerpt ) );
        }

        $image_ids   = $product->get_gallery_image_ids();
        $featured_id = $product->get_image_id();
        if ( $featured_id ) {
            array_unshift( $image_ids, $featured_id );
        }
        $image_ids = array_unique( array_filter( $image_ids ) );
        if ( ! empty( $image_ids ) ) {
            $images = array();
            foreach ( array_slice( $image_ids, 0, 10 ) as $attachment_id ) {
                $url = wp_get_attachment_url( $attachment_id );
                if ( $url ) {
                    $images[] = $url;
                }
            }
            if ( ! empty( $images ) ) {
                $schema['image'] = $images;
            }
        }

        $sku = $product->get_sku();
        if ( ! empty( $sku ) ) {
            $schema['sku'] = $sku;
        }

        $brand = self::get_brand( $post->ID );
        if ( '' !== $brand ) {
            $schema['brand'] = array(
                '@type' => 'Brand',
                'name'  => SchemaOutput::plain_text( $brand ),
            );
        }

        // WooCommerce's own GTIN, UPC, EAN or ISBN field.
        $gtin = method_exists( $product, 'get_global_unique_id' ) ? (string) $product->get_global_unique_id() : '';
        if ( '' !== $gtin ) {
            $schema['gtin'] = $gtin;
        }

        $mpn = get_post_meta( $post->ID, '_statute_seo_mpn', true );
        if ( is_string( $mpn ) && '' !== $mpn ) {
            $schema['mpn'] = $mpn;
        }

        $schema['offers'] = $this->build_offers_schema( $product, $permalink );

        $rating = $this->build_aggregate_rating( $product );
        if ( ! empty( $rating ) ) {
            $schema['aggregateRating'] = $rating;

            // Review text sits behind the password like the rest of the page.
            $reviews = ProtectedPost::is_protected( $post ) ? array() : $this->get_product_reviews( $post->ID, 10 );
            if ( ! empty( $reviews ) ) {
                $schema['review'] = $reviews;
            }
        }

        return $schema;
    }

    /**
     * Build offers schema for a product.
     *
     * A variable product, including types built on it such as variable
     * subscriptions, gets one Offer per purchasable variation with a price,
     * each with its own price, stock status and URL, on the one Product
     * node. Variations are not output as a ProductGroup.
     *
     * @since 1.0.0
     *
     * @param WC_Product $product   WooCommerce product.
     * @param string     $permalink Product permalink URL.
     *
     * @return array A single Offer, or a list of Offers for a variable product.
     */
    private function build_offers_schema( $product, $permalink ): array {
        if ( $product instanceof WC_Product_Variable ) {
            $offers = array();
            foreach ( array_slice( $product->get_children(), 0, self::MAX_VARIATION_OFFERS ) as $variation_id ) {
                $variation = self::get_product( $variation_id );
                if ( ! $variation || ! $variation->is_purchasable() || '' === (string) $variation->get_price() ) {
                    continue;
                }
                $offers[] = $this->build_offer( $variation, (string) $variation->get_permalink() );
            }
            if ( ! empty( $offers ) ) {
                return $offers;
            }
        }

        return $this->build_offer( $product, $permalink );
    }

    /**
     * Build one Offer node for a product or variation.
     *
     * A product on backorder is BackOrder, as in WooCommerce's own markup.
     *
     * @since 1.0.0
     *
     * @param WC_Product $product WooCommerce product or variation.
     * @param string     $url     URL the offer points at.
     *
     * @return array Offer schema.
     */
    private function build_offer( $product, string $url ): array {
        $availability_map = array(
            'instock'     => 'https://schema.org/InStock',
            'outofstock'  => 'https://schema.org/OutOfStock',
            'onbackorder' => 'https://schema.org/BackOrder',
        );
        $stock_status     = $product->get_stock_status();

        $offer = array(
            '@type'         => 'Offer',
            'price'         => (float) $product->get_price(),
            'priceCurrency' => self::get_currency(),
            'availability'  => isset( $availability_map[ $stock_status ] ) ? $availability_map[ $stock_status ] : 'https://schema.org/InStock',
            'url'           => $url,
        );

        $sku = $product->get_sku();
        if ( $product->is_type( 'variation' ) && ! empty( $sku ) ) {
            $offer['sku'] = $sku;
        }

        return $offer;
    }

    /**
     * Build the AggregateRating of a product from its reviews.
     *
     * Like WooCommerce's own markup, there is none while the store's review
     * ratings are turned off.
     *
     * @since 1.0.0
     *
     * @param WC_Product $product WooCommerce product.
     *
     * @return array AggregateRating node, or an empty array when the product has no rated reviews or the store turned review ratings off.
     */
    private function build_aggregate_rating( $product ): array {
        if ( function_exists( 'wc_review_ratings_enabled' ) && ! wc_review_ratings_enabled() ) {
            return array();
        }

        $review_count   = (int) $product->get_review_count();
        $average_rating = (float) $product->get_average_rating();
        if ( $review_count < 1 || $average_rating <= 0 ) {
            return array();
        }

        return array(
            '@type'       => 'AggregateRating',
            'ratingValue' => $average_rating,
            'reviewCount' => $review_count,
        );
    }

    /**
     * Get the store currency for offers.
     *
     * @since 1.0.0
     *
     * @return string ISO 4217 currency code, USD when WooCommerce cannot say.
     */
    private static function get_currency(): string {
        return function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD';
    }

    /**
     * Get product reviews as schema Review objects.
     *
     * @since 1.0.0
     *
     * @param int $post_id Product post ID.
     * @param int $limit   Max reviews to return.
     *
     * @return array<int, array<string, mixed>> Review schema objects.
     */
    private function get_product_reviews( int $post_id, int $limit = 10 ): array {
        $reviews = array();

        $args = array(
            'post_id'      => $post_id,
            'status'       => 'approve',
            'type'         => 'review',
            'number'       => $limit,
            'meta_key'     => 'rating', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Product ratings live only in comment meta (no taxonomy); the query is scoped to one product by post ID and capped.
            'meta_value'   => 0, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- Product ratings live only in comment meta (no taxonomy); the query is scoped to one product by post ID and capped.
            'meta_compare' => '>',
        );

        $comments = get_comments( $args );

        foreach ( $comments as $comment ) {
            $rating    = get_comment_meta( $comment->comment_ID, 'rating', true );
            $reviews[] = array(
                '@type'         => 'Review',
                'reviewRating'  => array(
                    '@type'       => 'Rating',
                    'ratingValue' => (float) $rating,
                ),
                'author'        => array(
                    '@type' => 'Person',
                    'name'  => SchemaOutput::plain_text( $comment->comment_author ),
                ),
                'datePublished' => get_comment_date( 'c', $comment ),
                'reviewBody'    => SchemaOutput::plain_text( wp_strip_all_tags( $comment->comment_content ) ),
            );
        }

        return $reviews;
    }

    /**
     * Build ItemList schema for shop/category pages.
     *
     * Lists up to ten products of the current page, each as a Product item
     * built by {@see WooCommerce::build_list_product()}.
     *
     * @since 1.0.0
     *
     * @return array ItemList entity, or an empty array when the page lists no products.
     */
    private function build_product_list_schema(): array {
        global $wp_query;

        $products = isset( $wp_query->posts ) ? $wp_query->posts : array();
        if ( empty( $products ) ) {
            return array();
        }

        // One query for the images of every listed product.
        update_post_thumbnail_cache( $wp_query );

        $list_items = array();
        $position   = 1;

        foreach ( $products as $product_post ) {
            if ( ! is_a( $product_post, WP_Post::class ) || 'product' !== $product_post->post_type ) {
                continue;
            }

            $list_items[] = array(
                '@type'    => 'ListItem',
                'position' => $position,
                'item'     => $this->build_list_product( $product_post ),
            );

            ++$position;

            if ( $position > 10 ) {
                break;
            }
        }

        if ( empty( $list_items ) ) {
            return array();
        }

        $page_url = self::is_shop_page()
            ? ( function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/shop/' ) )
            : get_term_link( get_queried_object() );

        return array(
            '@type'           => 'ItemList',
            '@id'             => ( is_string( $page_url ) ? $page_url : '' ) . '#productlist',
            'itemListElement' => $list_items,
        );
    }

    /**
     * Build the Product item of one product in the shop or archive ItemList.
     *
     * Google requires offers, review or aggregateRating on a Product, and
     * its carousels need an image. So each item carries the product image,
     * one Offer (an AggregateOffer with the lowest and highest variation
     * price and the number of variations for a variable product) and the
     * rating when the product has reviews. Review text and per-variation offers stay on the product
     * page, keeping the list free of per-product comment and variation
     * queries.
     *
     * @since 1.0.0
     *
     * @param WP_Post $product_post Product post.
     *
     * @return array Product item.
     */
    private function build_list_product( WP_Post $product_post ): array {
        $permalink = get_permalink( $product_post->ID );

        $item = array(
            '@type' => 'Product',
            'name'  => SchemaOutput::plain_text( $product_post->post_title ),
            'url'   => $permalink,
        );

        $product = self::get_product( $product_post->ID );
        if ( ! $product ) {
            return $item;
        }

        $image_id  = (int) $product->get_image_id();
        $image_url = $image_id ? wp_get_attachment_url( $image_id ) : false;
        if ( $image_url ) {
            $item['image'] = $image_url;
        }

        if ( $product instanceof WC_Product_Variable ) {
            // WooCommerce caches these prices, one per purchasable variation.
            $prices = $product->get_variation_prices();
            $prices = isset( $prices['price'] ) && is_array( $prices['price'] ) ? $prices['price'] : array();
            if ( ! empty( $prices ) ) {
                $item['offers'] = array(
                    '@type'         => 'AggregateOffer',
                    'lowPrice'      => (float) min( $prices ),
                    'highPrice'     => (float) max( $prices ),
                    'offerCount'    => count( $prices ),
                    'priceCurrency' => self::get_currency(),
                );
            }
        } elseif ( '' !== (string) $product->get_price() ) {
            $item['offers'] = $this->build_offer( $product, (string) $permalink );
        }

        $rating = $this->build_aggregate_rating( $product );
        if ( ! empty( $rating ) ) {
            $item['aggregateRating'] = $rating;
        }

        return $item;
    }
}
