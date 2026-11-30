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
         * The current post.
         *
         * @var mixed
         */
        public $post = null;

        /**
         * Number of posts on this page.
         *
         * @var int
         */
        public $post_count = 0;

        /**
         * Query vars set by parse_query().
         *
         * @var array<string, mixed>
         */
        public $query_vars = array();

        /**
         * The queried object.
         *
         * @var mixed
         */
        public $queried_object = null;

        /**
         * ID of the queried object.
         *
         * @var int
         */
        public $queried_object_id = 0;

        /**
         * Record the query vars without querying.
         *
         * @since 1.0.0
         *
         * @param array<string, mixed> $query Query vars.
         *
         * @return void
         */
        public function parse_query( $query = '' ) {
            $this->query_vars = (array) $query;
        }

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
