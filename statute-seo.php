<?php
/**
 * Plugin Name: Statute SEO
 * Plugin URI: https://example.com/statute-seo
 * Description: Statute SEO — The Standard of Search. AI-powered SEO authority for WordPress.
 * Version: 1.0.0
 * Author: Your Company
 * Author URI: https://example.com
 * License: GPL-2.0+
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: statute-seo
 * Domain Path: /languages
 * Requires at least: 6.4
 * Requires PHP: 8.0
 */

defined( 'ABSPATH' ) || exit;

define( 'STATUTE_SEO_VERSION', '1.0.0' );
define( 'STATUTE_SEO_DIR', __DIR__ );
define( 'STATUTE_SEO_URL', plugin_dir_url( __FILE__ ) );
define( 'STATUTE_SEO_BASENAME', plugin_basename( __FILE__ ) );

$autoload = STATUTE_SEO_DIR . '/vendor/autoload.php';
if ( file_exists( $autoload ) ) {
require_once $autoload;
}

use StatuteSeo\Activate;
use StatuteSeo\Frontend\Breadcrumbs;
use StatuteSeo\Plugin;
use StatuteSeo\Services\ScoreHistoryCron;

add_action( 'plugins_loaded', 'statute_seo_init', 10 );

/**
 * Bootstrap the plugin once WordPress finishes loading plugins.
 *
 * @return void
 */
function statute_seo_init() {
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
function statute_seo_breadcrumbs( $echo_output = true ) {
    if ( ! class_exists( Breadcrumbs::class ) ) {
        return '';
    }
    $breadcrumbs = new Breadcrumbs();
    return $breadcrumbs->render( $echo_output );
}

register_activation_hook( __FILE__, 'statute_seo_activate' );
register_deactivation_hook( __FILE__, 'statute_seo_deactivate' );

/**
 * Run plugin activation tasks (option seeding, custom table creation, etc.).
 *
 * @return void
 */
function statute_seo_activate() {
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
function statute_seo_deactivate() {
    wp_clear_scheduled_hook( 'statute_seo_hourly_maintenance' );

    if ( class_exists( ScoreHistoryCron::class ) ) {
        ScoreHistoryCron::unregister();
    }

    if ( function_exists( 'as_unschedule_all_actions' ) ) {
        as_unschedule_all_actions( 'statute_seo_migrate_plugin' );
    }

    flush_rewrite_rules();
}
