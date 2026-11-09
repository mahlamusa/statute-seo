<?php
/**
 * Bootstrap for PHPStan: define plugin constants without loading WordPress.
 */
if ( ! defined( 'STATUTE_SEO_VERSION' ) ) {
    define( 'STATUTE_SEO_VERSION', '1.0.0' );
}
if ( ! defined( 'STATUTE_SEO_DIR' ) ) {
    define( 'STATUTE_SEO_DIR', __DIR__ );
}
if ( ! defined( 'STATUTE_SEO_URL' ) ) {
    define( 'STATUTE_SEO_URL', 'https://example.com/wp-content/plugins/statute-seo/' );
}
if ( ! defined( 'STATUTE_SEO_BASENAME' ) ) {
    define( 'STATUTE_SEO_BASENAME', 'statute-seo/statute-seo.php' );
}
if ( ! defined( 'STATUTE_SEO_HUB_BASE_URL' ) ) {
    define( 'STATUTE_SEO_HUB_BASE_URL', 'https://hub.statuteseo.com' );
}
