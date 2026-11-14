<?php
/**
 * Term stand-in for the breadcrumb trail tests.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

// phpcs:disable WordPress.Files.FileName

namespace StatuteSeo\Tests\Frontend;

use WP_Term;

/**
 * Term stand-in with a name.
 *
 * @since 1.0.0
 */
class Breadcrumbs_Test_Term extends WP_Term {

    /**
     * Term name.
     *
     * @var string
     */
    public $name = '';
}
