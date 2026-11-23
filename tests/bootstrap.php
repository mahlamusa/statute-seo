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
if ( ! defined( 'WEEK_IN_SECONDS' ) ) {
    define( 'WEEK_IN_SECONDS', 604800 );
}

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound
// Stub WP_REST_Server constants for unit tests.
if ( ! class_exists( 'WP_REST_Server' ) ) {
    /**
     * Minimal WP_REST_Server stand-in carrying the method constants.
     */
    class WP_REST_Server {
        const READABLE  = 'GET';
        const CREATABLE = 'POST';
        const EDITABLE  = 'PUT, PATCH';
        const DELETABLE = 'DELETE';
    }
}

// Stub WP_REST_Response for unit tests.
if ( ! class_exists( 'WP_REST_Response' ) ) {
    /**
     * Minimal WP_REST_Response stand-in.
     */
    class WP_REST_Response {
        /**
         * Response data.
         *
         * @var mixed
         */
        public $data;

        /**
         * HTTP status.
         *
         * @var int
         */
        public $status;

        /**
         * HTTP headers.
         *
         * @var array<string, string>
         */
        public $headers = array();

        /**
         * Constructor.
         *
         * @param mixed                 $data    Response data.
         * @param int                   $status  HTTP status.
         * @param array<string, string> $headers HTTP headers.
         */
        public function __construct( $data = null, $status = 200, $headers = array() ) {
            $this->data    = $data;
            $this->status  = $status;
            $this->headers = $headers;
        }

        /**
         * HTTP headers.
         *
         * @return array<string, string>
         */
        public function get_headers() {
            return $this->headers;
        }

        /**
         * Response data.
         *
         * @return mixed
         */
        public function get_data() {
            return $this->data;
        }

        /**
         * HTTP status.
         *
         * @return int
         */
        public function get_status() {
            return $this->status;
        }
    }
}

// Stub WP_REST_Request for unit tests so callers that type-hint the
// real class can be exercised with lightweight payload doubles.
if ( ! class_exists( 'WP_REST_Request' ) ) {
    /**
     * Minimal WP_REST_Request stand-in.
     */
    class WP_REST_Request {
        /**
         * URL and body parameters.
         *
         * @var array
         */
        protected $params = array();

        /**
         * JSON body parameters.
         *
         * @var array
         */
        protected $json_params = array();

        /**
         * Lower-cased headers.
         *
         * @var array
         */
        protected $headers = array();

        /**
         * Raw body.
         *
         * @var string
         */
        protected $body = '';

        /**
         * Set a parameter.
         *
         * @param string $key   Name.
         * @param mixed  $value Value.
         */
        public function set_param( $key, $value ) {
            $this->params[ $key ] = $value;
        }

        /**
         * Get a parameter.
         *
         * @param string $key Name.
         *
         * @return mixed
         */
        public function get_param( $key ) {
            return $this->params[ $key ] ?? '';
        }

        /**
         * Set the JSON body parameters.
         *
         * @param array $params Parameters.
         */
        public function set_json_params( array $params ) {
            $this->json_params = $params;
        }

        /**
         * Get the JSON body parameters.
         *
         * @return array
         */
        public function get_json_params() {
            return $this->json_params;
        }

        /**
         * Set a header.
         *
         * @param string $name  Header name.
         * @param string $value Header value.
         */
        public function set_header( $name, $value ) {
            $this->headers[ strtolower( $name ) ] = $value;
        }

        /**
         * Get a header.
         *
         * @param string $name Header name.
         *
         * @return string
         */
        public function get_header( $name ) {
            return $this->headers[ strtolower( $name ) ] ?? '';
        }

        /**
         * Set the raw body.
         *
         * @param string $body Body.
         */
        public function set_body( $body ) {
            $this->body = (string) $body;
        }

        /**
         * Get the raw body.
         *
         * @return string
         */
        public function get_body() {
            return $this->body;
        }
    }
}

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
         * Post ID.
         *
         * @var int
         */
        public $ID = 0;

        /**
         * Post status.
         *
         * @var string|null
         */
        public $post_status;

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
         * Post slug.
         *
         * @var string
         */
        public $post_name = '';

        /**
         * Post password; empty when the post is not password protected.
         *
         * @var string
         */
        public $post_password = '';

        /**
         * Post author user ID, a numeric string as in WordPress.
         *
         * @var string|int
         */
        public $post_author = 0;

        /**
         * Post publish date in the site's timezone.
         *
         * @since 1.0.0
         *
         * @var string
         */
        public $post_date = '0000-00-00 00:00:00';

        /**
         * Post publish date in GMT.
         *
         * @since 1.0.0
         *
         * @var string
         */
        public $post_date_gmt = '0000-00-00 00:00:00';

        /**
         * Last modified date in GMT.
         *
         * @since 1.0.0
         *
         * @var string
         */
        public $post_modified_gmt = '';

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

// Stub WP_User for unit tests that build users directly.
if ( ! class_exists( 'WP_User' ) ) {
    /**
     * Minimal WP_User stand-in for unit tests.
     *
     * @since 1.0.0
     */
    class WP_User {
        /**
         * User ID.
         *
         * @var int
         */
        public $ID = 0;

        /**
         * User display name.
         *
         * @var string
         */
        public $display_name = '';
    }
}

// Stub the variable product class so product stand-ins can pass its instanceof checks.
if ( ! class_exists( 'WC_Product_Variable' ) ) {
    /**
     * Minimal WC_Product_Variable stand-in that test doubles extend.
     *
     * @since 1.0.0
     */
    class WC_Product_Variable {
    }
}

// Stub the Action Scheduler facade so the retry handler can look up a failed action.
if ( ! class_exists( 'ActionScheduler' ) ) {
    /**
     * Minimal ActionScheduler stand-in whose store returns the actions a test sets.
     *
     * @since 1.0.0
     */
    class ActionScheduler {
        /**
         * Actions the store returns, keyed by action ID.
         *
         * @since 1.0.0
         *
         * @var object[]
         */
        public static $actions = array();

        /**
         * The action store.
         *
         * @since 1.0.0
         *
         * @return ActionScheduler The stand-in, which also acts as the store.
         */
        public static function store() {
            return new self();
        }

        /**
         * Look up an action by ID.
         *
         * @since 1.0.0
         *
         * @param int $action_id Action ID.
         *
         * @return object|null The action a test set, or null.
         */
        public function fetch_action( $action_id ) {
            return self::$actions[ $action_id ] ?? null;
        }
    }
}
