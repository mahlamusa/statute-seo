<?php
/**
 * Minimal WP_Post_Type stand-in for the breadcrumb trail tests.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

// phpcs:disable WordPress.Files.FileName

if ( ! class_exists( 'WP_Post_Type' ) ) {
    /**
     * Carries the post type name and labels the breadcrumb trail reads.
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

        /**
         * Post type labels.
         *
         * @since 1.0.0
         *
         * @var object
         */
        public $labels;
    }
}
