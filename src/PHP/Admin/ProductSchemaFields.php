<?php
/**
 * Product brand and MPN fields.
 *
 * @package StatuteSeo\Admin
 * @since   1.0.0
 */

namespace StatuteSeo\Admin;

use WC_Product;

defined( 'ABSPATH' ) || exit;

/**
 * Adds Brand and MPN fields to the Inventory tab of the WooCommerce product data panel.
 *
 * The Product schema and the product Open Graph tags read them. The GTIN
 * comes from WooCommerce's own GTIN, UPC, EAN or ISBN field instead.
 *
 * @since 1.0.0
 */
class ProductSchemaFields {

    /**
     * Product meta key of the brand.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const BRAND_META_KEY = '_statute_seo_brand';

    /**
     * Product meta key of the manufacturer part number.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public const MPN_META_KEY = '_statute_seo_mpn';

    /**
     * Register hooks.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function register_hooks(): void {
        add_action( 'woocommerce_product_options_sku', array( $this, 'render_fields' ) );
        add_action( 'woocommerce_admin_process_product_object', array( $this, 'save_fields' ) );
    }

    /**
     * Print the fields below the SKU.
     *
     * @since 1.0.0
     *
     * @return void
     */
    public function render_fields(): void {
        woocommerce_wp_text_input(
            array(
                'id'          => self::BRAND_META_KEY,
                'label'       => __( 'Brand', 'statute-seo' ),
                'desc_tip'    => true,
                'description' => __( 'Brand name shown to search engines in the product structured data. Leave empty to use the product brand from WooCommerce Brands.', 'statute-seo' ),
            )
        );

        woocommerce_wp_text_input(
            array(
                'id'          => self::MPN_META_KEY,
                'label'       => __( 'MPN', 'statute-seo' ),
                'desc_tip'    => true,
                'description' => __( 'Manufacturer part number shown to search engines in the product structured data.', 'statute-seo' ),
            )
        );
    }

    /**
     * Save the fields with the product.
     *
     * WooCommerce checks its product data nonce and the user's capability
     * before it fires the hook this runs on.
     *
     * @since 1.0.0
     *
     * @param WC_Product $product Product being saved.
     *
     * @return void
     */
    public function save_fields( $product ): void {
        foreach ( array( self::BRAND_META_KEY, self::MPN_META_KEY ) as $key ) {
            if ( ! isset( $_POST[ $key ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- WooCommerce verified its nonce before this hook.
                continue;
            }

            $value = wc_clean( wp_unslash( $_POST[ $key ] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- WooCommerce verified its nonce before this hook; wc_clean() sanitises the value.
            if ( '' === $value ) {
                $product->delete_meta_data( $key );
            } else {
                $product->update_meta_data( $key, $value );
            }
        }
    }
}
