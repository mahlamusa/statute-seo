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
     * Records the query arguments and returns no posts unless a test sets a result handler.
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
         * Optional result handler: receives the query arguments and returns
         * the posts, or an array with posts and found_posts keys. Null returns
         * no posts. Tests that set it reset it in their tear down.
         *
         * @since 1.0.0
         *
         * @var callable|null
         */
        public static $handler = null;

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
         * Number of result pages.
         *
         * @var int
         */
        public $max_num_pages = 0;

        /**
         * Record the query arguments and, when a handler is set, load its result.
         *
         * @since 1.0.0
         *
         * @param array<string, mixed> $args Query arguments.
         */
        public function __construct( $args = array() ) {
            self::$last_args = $args;
            if ( null === self::$handler ) {
                return;
            }

            $result = ( self::$handler )( $args );
            if ( isset( $result['posts'] ) ) {
                $this->posts       = $result['posts'];
                $this->found_posts = (int) ( $result['found_posts'] ?? count( $result['posts'] ) );
                return;
            }
            $this->posts       = $result;
            $this->found_posts = count( $result );
        }
    }
}
