<?php
/**
 * Minimal WP_Term stand-in for the multilingual unit tests.
 *
 * @package StatuteSeo\Tests\Multilingual
 * @since   1.0.0
 */

// phpcs:disable WordPress.Files.FileName

if ( ! class_exists( 'WP_Term' ) ) {
    /**
     * Carries the term ID and taxonomy the hreflang output reads.
     *
     * @since 1.0.0
     */
    class WP_Term {

        /**
         * Term ID.
         *
         * @var int
         */
        public $term_id = 0;

        /**
         * Taxonomy slug.
         *
         * @var string
         */
        public $taxonomy = '';

        /**
         * Term name.
         *
         * @since 1.0.0
         *
         * @var string
         */
        public $name = '';
    }
}
