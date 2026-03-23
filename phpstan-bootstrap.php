<?php
/**
 * Bootstrap for PHPStan: define plugin constants without loading WordPress.
 */
if ( ! defined( 'SEO_MAESTRO_VERSION' ) ) {
    define( 'SEO_MAESTRO_VERSION', '1.0.0' );
}
if ( ! defined( 'SEO_MAESTRO_DIR' ) ) {
    define( 'SEO_MAESTRO_DIR', __DIR__ );
}
if ( ! defined( 'SEO_MAESTRO_URL' ) ) {
    define( 'SEO_MAESTRO_URL', 'https://example.com/wp-content/plugins/seo-maestro/' );
}
if ( ! defined( 'SEO_MAESTRO_BASENAME' ) ) {
    define( 'SEO_MAESTRO_BASENAME', 'seo-maestro/seo-maestro.php' );
}
