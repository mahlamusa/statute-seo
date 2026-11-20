<?php
/**
 * Term stand-in for the Licensio KB collection page tests.
 *
 * @package StatuteSeo\Tests\Frontend
 * @since   1.0.0
 */

// phpcs:disable WordPress.Files.FileName

namespace StatuteSeo\Tests\Frontend;

use WP_Term;

/**
 * Term stand-in with a slug, a name and a description.
 *
 * @since 1.0.0
 */
class LicensioKb_Test_Term extends WP_Term {

    /**
     * Term slug.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public $slug = '';

    /**
     * Term name.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public $name = '';

    /**
     * Term description.
     *
     * @since 1.0.0
     *
     * @var string
     */
    public $description = '';
}
