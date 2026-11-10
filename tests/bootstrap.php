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

// Stub WP_REST_Request for unit tests so callers that type-hint the
// real class can be exercised with lightweight payload doubles.
if ( ! class_exists( 'WP_REST_Request' ) ) {
    // phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound
    class WP_REST_Request {
        protected $params      = array();
        protected $json_params = array();
        protected $headers     = array();
        protected $body        = '';

        public function set_param( $key, $value ) {
            $this->params[ $key ] = $value;
        }
        public function get_param( $key ) {
            return $this->params[ $key ] ?? '';
        }
        public function set_json_params( array $params ) {
            $this->json_params = $params;
        }
        public function get_json_params() {
            return $this->json_params;
        }
        public function set_header( $name, $value ) {
            $this->headers[ strtolower( $name ) ] = $value;
        }
        public function get_header( $name ) {
            return $this->headers[ strtolower( $name ) ] ?? '';
        }
        public function set_body( $body ) {
            $this->body = (string) $body;
        }
        public function get_body() {
            return $this->body;
        }
    }
}

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound
// Stub WP_Error for unit tests that construct one directly.
if ( ! class_exists( 'WP_Error' ) ) {
    /**
     * Minimal WP_Error stand-in for unit tests.
     *
     * @since 1.0.0
     */
    class WP_Error {
        /**
         * Error code.
         *
         * @var string
         */
        private $code;

        /**
         * Error message.
         *
         * @var string
         */
        private $message;

        /**
         * Error data payload.
         *
         * @var mixed
         */
        private $data;

        /**
         * Build a stub error.
         *
         * @param string $code    Error code.
         * @param string $message Error message.
         * @param mixed  $data    Optional data payload.
         */
        public function __construct( $code = '', $message = '', $data = '' ) {
            $this->code    = $code;
            $this->message = $message;
            $this->data    = $data;
        }

        /**
         * Return the error code.
         *
         * @return string
         */
        public function get_error_code() {
            return $this->code;
        }

        /**
         * Return the error message.
         *
         * @return string
         */
        public function get_error_message() {
            return $this->message;
        }

        /**
         * Return the error data payload.
         *
         * @return mixed
         */
        public function get_error_data() {
            return $this->data;
        }
    }
}

if ( getenv( 'WP_TESTS_DIR' ) ) {
    $tests_dir = getenv( 'WP_TESTS_DIR' );
    require_once $tests_dir . '/includes/functions.php';
    tests_add_filter(
        'muplugins_loaded',
        function () use ( $plugin_dir ) {
        require $plugin_dir . '/statute-seo.php';
        }
    );
    require_once $tests_dir . '/includes/bootstrap.php';
}

// Stub WP_Post for unit tests that build posts directly.
if ( ! class_exists( 'WP_Post' ) ) {
    /**
     * Minimal WP_Post stand-in for unit tests.
     *
     * @since 1.0.0
     */
    class WP_Post {
        /**
         * Post type.
         *
         * @var string|null
         */
        public $post_type;

        /**
         * Post title.
         *
         * @var string|null
         */
        public $post_title;

        /**
         * Post content.
         *
         * @var string|null
         */
        public $post_content;

        /**
         * Post excerpt.
         *
         * @var string|null
         */
        public $post_excerpt;

        /**
         * Copy the given object's fields onto the stub.
         *
         * @param object|null $post Source post fields.
         */
        public function __construct( $post = null ) {
            if ( $post ) {
                foreach ( get_object_vars( $post ) as $key => $value ) {
                    $this->$key = $value;
                }
            }
        }
    }
}
