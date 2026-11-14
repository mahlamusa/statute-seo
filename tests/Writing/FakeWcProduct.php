<?php
/**
 * A stand-in for WooCommerce's product class in unit tests.
 *
 * @package StatuteSeo\Tests\Writing
 * @since   1.0.0
 */

if ( ! class_exists( 'WC_Product' ) ) {
    /**
     * Minimal WC_Product: the getters the product facts read, from an array.
     *
     * @since 1.0.0
     */
    class WC_Product {

        /**
         * Product data.
         *
         * @var array<string, mixed>
         */
        public array $data;

        /**
         * Constructor.
         *
         * @param array<string, mixed> $data Product data.
         */
        public function __construct( array $data ) {
            $this->data = $data;
        }

        /**
         * Read a value.
         *
         * @param string $name Method name, such as `get_name`.
         * @param array  $args Arguments; `get_variation_price` takes `min` or `max`.
         *
         * @return mixed Value.
         */
        public function __call( string $name, array $args ) {
            if ( 'is_type' === $name ) {
                return $this->data['type'] === $args[0];
            }
            if ( 'get_variation_price' === $name ) {
                return $this->data[ 'price_' . $args[0] ];
            }
            return $this->data[ substr( $name, 4 ) ] ?? ( $this->data[ $name ] ?? '' );
        }
    }
}
