<?php
/**
 * WooCommerce product facts for writing tools.
 *
 * @package StatuteSeo\Writing
 * @since   1.0.0
 */

namespace StatuteSeo\Writing;

use WC_Product;

defined( 'ABSPATH' ) || exit;

/**
 * The facts about a WooCommerce product that prefill the Product writing tools.
 *
 * Name, type, attributes (with their values), categories, price (a range for
 * a variable product), and the current description and short description as
 * plain text. Returns null when WooCommerce is not active or the post is not
 * a product, so the tools simply start empty.
 *
 * @since 1.0.0
 */
class ProductContext {

    /**
     * Most characters of a description sent as context.
     *
     * @since 1.0.0
     *
     * @var int
     */
    private const MAX_DESCRIPTION = 6000;

    /**
     * The facts about a product.
     *
     * @since 1.0.0
     *
     * @param int $post_id Product ID.
     *
     * @return array{product_name: string, product_type: string, attributes: string, categories: string, price: string, description: string, short_description: string}|null Facts, or null when there is no such product.
     */
    public function for_product( int $post_id ): ?array {
        if ( $post_id <= 0 || ! function_exists( 'wc_get_product' ) ) {
            return null;
        }
        $product = wc_get_product( $post_id );
        if ( ! $product instanceof WC_Product ) {
            return null;
        }

        return array(
            'product_name'      => wp_strip_all_tags( (string) $product->get_name() ),
            'product_type'      => (string) $product->get_type(),
            'attributes'        => $this->attributes( $product ),
            'categories'        => implode( ', ', $this->term_names( $post_id, 'product_cat' ) ),
            'price'             => $this->price( $product ),
            'description'       => $this->text( (string) $product->get_description() ),
            'short_description' => $this->text( (string) $product->get_short_description() ),
        );
    }

    /**
     * The attributes as `Name: value, value` lines.
     *
     * @since 1.0.0
     *
     * @param WC_Product $product Product.
     *
     * @return string Attributes, one per line.
     */
    private function attributes( WC_Product $product ): string {
        $lines = array();
        foreach ( $product->get_attributes() as $attribute ) {
            if ( ! is_object( $attribute ) || ! method_exists( $attribute, 'get_name' ) ) {
                continue;
            }
            $name   = (string) $attribute->get_name();
            $values = $attribute->is_taxonomy()
                ? $this->term_names( $product->get_id(), $name )
                : array_map( 'strval', (array) $attribute->get_options() );
            $label  = $attribute->is_taxonomy() && function_exists( 'wc_attribute_label' ) ? wc_attribute_label( $name ) : $name;
            if ( array() !== $values ) {
                $lines[] = wp_strip_all_tags( $label . ': ' . implode( ', ', $values ) );
            }
        }

        return implode( "\n", $lines );
    }

    /**
     * The price as plain text: one price, a sale, or a range for a variable product.
     *
     * @since 1.0.0
     *
     * @param WC_Product $product Product.
     *
     * @return string Price with the currency, or an empty string when there is none.
     */
    private function price( WC_Product $product ): string {
        $currency = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() . ' ' : '';

        if ( $product->is_type( 'variable' ) && is_callable( array( $product, 'get_variation_price' ) ) ) {
            $min = (string) $product->get_variation_price( 'min' );
            $max = (string) $product->get_variation_price( 'max' );
            if ( '' === $min ) {
                return '';
            }
            return $min === $max ? $currency . $min : $currency . $min . ' - ' . $max;
        }

        $price = (string) $product->get_price();
        if ( '' === $price ) {
            return '';
        }
        $regular = (string) $product->get_regular_price();

        /* translators: 1: sale price, 2: regular price */
        return $product->is_on_sale() && '' !== $regular ? $currency . sprintf( __( '%1$s (was %2$s)', 'statute-seo' ), $price, $regular ) : $currency . $price;
    }

    /**
     * Names of a post's terms.
     *
     * @since 1.0.0
     *
     * @param int    $post_id  Post ID.
     * @param string $taxonomy Taxonomy.
     *
     * @return string[] Term names.
     */
    private function term_names( int $post_id, string $taxonomy ): array {
        $terms = get_the_terms( $post_id, $taxonomy );

        return is_array( $terms ) ? array_map( 'strval', wp_list_pluck( $terms, 'name' ) ) : array();
    }

    /**
     * HTML as plain text, cut to a length.
     *
     * @since 1.0.0
     *
     * @param string $html HTML.
     *
     * @return string Text.
     */
    private function text( string $html ): string {
        return mb_substr( trim( wp_strip_all_tags( $html ) ), 0, self::MAX_DESCRIPTION );
    }
}
