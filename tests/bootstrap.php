<?php
/**
 * PHPUnit bootstrap. Loads Composer autoload and optionally WordPress test suite.
 * Set WP_TESTS_DIR to run tests against a WordPress install (e.g. wp-env).
 */

$plugin_dir = dirname( __DIR__ );

require $plugin_dir . '/vendor/autoload.php';

if ( getenv( 'WP_TESTS_DIR' ) ) {
    $tests_dir = getenv( 'WP_TESTS_DIR' );
    require_once $tests_dir . '/includes/functions.php';
    tests_add_filter( 'muplugins_loaded', function () use ( $plugin_dir ) {
        require $plugin_dir . '/seo-maestro.php';
    } );
    require_once $tests_dir . '/includes/bootstrap.php';
}
