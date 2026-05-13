<?php
/**
 * Plugin Name: SEO Maestro
 * Plugin URI: https://example.com/seo-maestro
 * Description: AI-powered SEO optimization for WordPress content
 * Version: 1.0.0
 * Author: Your Company
 * Author URI: https://example.com
 * License: GPL-2.0+
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: seo-maestro
 * Domain Path: /languages
 * Requires at least: 6.4
 * Requires PHP: 8.0
 */

defined( 'ABSPATH' ) || exit;

define( 'SEO_MAESTRO_VERSION', '1.0.0' );
define( 'SEO_MAESTRO_DIR', __DIR__ );
define( 'SEO_MAESTRO_URL', plugin_dir_url( __FILE__ ) );
define( 'SEO_MAESTRO_BASENAME', plugin_basename( __FILE__ ) );

$autoload = SEO_MAESTRO_DIR . '/vendor/autoload.php';
if ( file_exists( $autoload ) ) {
require_once $autoload;
}

use SeoMaestro\Plugin;
use SeoMaestro\Activate;
use SeoMaestro\Services\ScoreHistoryCron;

add_action( 'plugins_loaded', 'seo_maestro_init', 10 );

/**
 * Bootstrap the plugin once WordPress finishes loading plugins.
 *
 * @return void
 */
function seo_maestro_init() {
    if ( ! class_exists( Plugin::class ) ) {
        return;
    }
    $plugin = Plugin::get_instance();
    $plugin->boot();
    $plugin->register_hooks();
}

/**
 * Template function for outputting breadcrumbs in theme templates.
 *
 * @param bool $echo_output Whether to echo or return. Default true.
 * @return string Breadcrumb HTML.
 */
function seo_maestro_breadcrumbs( $echo_output = true ) {
    if ( ! class_exists( 'SeoMaestro\Frontend\Breadcrumbs' ) ) {
        return '';
    }
    $breadcrumbs = new \SeoMaestro\Frontend\Breadcrumbs();
    return $breadcrumbs->render( $echo_output );
}

register_activation_hook( __FILE__, 'seo_maestro_activate' );
register_deactivation_hook( __FILE__, 'seo_maestro_deactivate' );

/**
 * Run plugin activation tasks (option seeding, custom table creation, etc.).
 *
 * @return void
 */
function seo_maestro_activate() {
    if ( class_exists( Activate::class ) ) {
        Activate::run();
    }
}

/**
 * Tear down plugin on deactivation.
 *
 * Cancels pending migration jobs so a later reactivate doesn't replay a partial migration.
 * Audit / optimisation / IndexNow / site-audit queues are intentionally preserved so they
 * resume if the user toggles the plugin off and back on.
 *
 * @return void
 */
function seo_maestro_deactivate() {
    wp_clear_scheduled_hook( 'seo_maestro_hourly_maintenance' );

    if ( class_exists( ScoreHistoryCron::class ) ) {
        ScoreHistoryCron::unregister();
    }

    if ( function_exists( 'as_unschedule_all_actions' ) ) {
        as_unschedule_all_actions( 'seo_maestro_migrate_plugin' );
    }

    flush_rewrite_rules();
}
