<?php
/**
 * PHPUnit bootstrap. Loads Composer autoload and optionally WordPress test suite.
 * Set WP_TESTS_DIR to run tests against a WordPress install (e.g. wp-env).
 */

$plugin_dir = dirname( __DIR__ );

require $plugin_dir . '/vendor/autoload.php';

// Define WordPress constants used in unit tests when WP is not loaded.
if ( ! defined( 'ABSPATH' ) ) {
    define( 'ABSPATH', $plugin_dir . '/' );
}
if ( ! defined( 'HOUR_IN_SECONDS' ) ) {
    define( 'HOUR_IN_SECONDS', 3600 );
}
if ( ! defined( 'SODIUM_CRYPTO_SECRETBOX_NONCEBYTES' ) ) {
    define( 'SODIUM_CRYPTO_SECRETBOX_NONCEBYTES', 24 );
}
if ( ! defined( 'SODIUM_CRYPTO_SECRETBOX_KEYBYTES' ) ) {
    define( 'SODIUM_CRYPTO_SECRETBOX_KEYBYTES', 32 );
}
if ( ! defined( 'ARRAY_A' ) ) {
    define( 'ARRAY_A', 'ARRAY_A' );
}
if ( ! defined( 'ARRAY_N' ) ) {
    define( 'ARRAY_N', 'ARRAY_N' );
}
if ( ! defined( 'OBJECT' ) ) {
    define( 'OBJECT', 'OBJECT' );
}
if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
    define( 'MINUTE_IN_SECONDS', 60 );
}
if ( ! defined( 'DAY_IN_SECONDS' ) ) {
    define( 'DAY_IN_SECONDS', 86400 );
}

// Stub WP_REST_Server constants for unit tests.
if ( ! class_exists( 'WP_REST_Server' ) ) {
    // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
    class WP_REST_Server {
        const READABLE  = 'GET';
        const CREATABLE = 'POST';
        const EDITABLE  = 'PUT, PATCH';
        const DELETABLE = 'DELETE';
    }
}

// Stub WP_REST_Response for unit tests.
if ( ! class_exists( 'WP_REST_Response' ) ) {
    // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
    class WP_REST_Response {
        public $data;
        public $status;
        public function __construct( $data = null, $status = 200 ) {
            $this->data   = $data;
            $this->status = $status;
        }
        public function get_data() {
            return $this->data;
        }
        public function get_status() {
            return $this->status;
        }
    }
}

if ( getenv( 'WP_TESTS_DIR' ) ) {
    $tests_dir = getenv( 'WP_TESTS_DIR' );
    require_once $tests_dir . '/includes/functions.php';
    tests_add_filter( 'muplugins_loaded', function () use ( $plugin_dir ) {
        require $plugin_dir . '/statute-seo.php';
    } );
    require_once $tests_dir . '/includes/bootstrap.php';
}
