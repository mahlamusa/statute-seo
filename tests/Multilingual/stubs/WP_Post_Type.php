<?php
/**
 * Minimal WP_Post_Type stand-in for the multilingual unit tests.
 *
 * @package StatuteSeo\Tests\Multilingual
 * @since   1.0.0
 */

// phpcs:disable WordPress.Files.FileName

if ( ! class_exists( 'WP_Post_Type' ) ) {
    /**
     * Carries the post type name the hreflang output reads.
     *
     * @since 1.0.0
     */
    class WP_Post_Type {

        /**
         * Post type key.
         *
         * @since 1.0.0
         *
         * @var string
         */
        public $name = '';
    }
}
