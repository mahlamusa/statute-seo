<?php
/**
 * Minimal WP_Query stand-in for the sitemap unit tests.
 *
 * @package StatuteSeo\Tests\Sitemap
 * @since   1.0.0
 */

// phpcs:disable WordPress.Files.FileName

if ( ! class_exists( 'WP_Query' ) ) {
    /**
     * Records the query arguments and returns no posts.
     *
     * @since 1.0.0
     */
    class WP_Query {

        /**
         * Arguments passed to the most recent query.
         *
         * @var array<string, mixed>
         */
        public static $last_args = array();

        /**
         * Posts found by the query.
         *
         * @var array<int, mixed>
         */
        public $posts = array();

        /**
         * Total number of matching posts.
         *
         * @var int
         */
        public $found_posts = 0;

        /**
         * Record the query arguments.
         *
         * @since 1.0.0
         *
         * @param array<string, mixed> $args Query arguments.
         */
        public function __construct( $args = array() ) {
            self::$last_args = $args;
        }
    }
}
