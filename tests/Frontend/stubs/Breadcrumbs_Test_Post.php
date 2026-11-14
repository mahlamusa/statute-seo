<?php
/**
 * Post stand-in for the breadcrumb trail tests.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

// phpcs:disable WordPress.Files.FileName

namespace StatuteSeo\Tests\Frontend;

use WP_Post;

/**
 * Post stand-in with a parent.
 *
 * @since 1.0.0
 */
class Breadcrumbs_Test_Post extends WP_Post {

    /**
     * Parent post ID.
     *
     * @var int
     */
    public $post_parent = 0;
}
