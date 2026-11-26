<?php
/**
 * Plugin Name: Statute SEO
 * Plugin URI: https://statuteseo.com/
 * Description: Statute SEO — The Standard of Search. AI-powered SEO authority for WordPress.
 * Version: 1.0.0
 * Author: Lindeni Mahlalela
 * License: GPL-2.0+
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: statute-seo
 * Domain Path: /languages
 * Requires at least: 6.9
 * Requires PHP: 8.1
 */

defined( 'ABSPATH' ) || exit;

define( 'STATUTE_SEO_VERSION', '1.0.0' );
define( 'STATUTE_SEO_DIR', __DIR__ );
define( 'STATUTE_SEO_URL', plugin_dir_url( __FILE__ ) );
define( 'STATUTE_SEO_BASENAME', plugin_basename( __FILE__ ) );

defined( 'STATUTE_SEO_API_BASE_URL' ) || define( 'STATUTE_SEO_API_BASE_URL', 'https://api.statuteseo.com' );
defined( 'STATUTE_SEO_OAUTH_BASE_URL' ) || define( 'STATUTE_SEO_OAUTH_BASE_URL', 'https://connect.statuteseo.com' );
defined( 'STATUTE_SEO_HUB_BASE_URL' ) || define( 'STATUTE_SEO_HUB_BASE_URL', 'https://hub.statuteseo.com' );

$statute_seo_autoload = STATUTE_SEO_DIR . '/vendor/autoload.php';
if ( ! file_exists( $statute_seo_autoload ) ) {
    add_action(
        'admin_notices',
        static function () {
            global $pagenow;
            if ( 'plugins.php' !== $pagenow ) {
                return;
            }
            echo '<div class="notice notice-error"><p>';
            echo esc_html__( 'Statute SEO is missing its Composer dependencies. Run "composer install" inside the plugin directory.', 'statute-seo' );
            echo '</p></div>';
        }
    );
    return;
}
require_once $statute_seo_autoload;

$statute_seo_action_scheduler = STATUTE_SEO_DIR . '/vendor/woocommerce/action-scheduler/action-scheduler.php';
if ( ! file_exists( $statute_seo_action_scheduler ) ) {
    add_action(
        'admin_notices',
        static function () {
            global $pagenow;
            if ( 'plugins.php' !== $pagenow ) {
                return;
            }
            echo '<div class="notice notice-error"><p>';
            echo esc_html__( 'Statute SEO requires the Action Scheduler library, which is missing from vendor/. Reinstall Composer dependencies.', 'statute-seo' );
            echo '</p></div>';
        }
    );
    return;
}
require_once $statute_seo_action_scheduler;

use StatuteSeo\Activate;
use StatuteSeo\Frontend\Breadcrumbs;
use StatuteSeo\Jobs\JobDispatcher;
use StatuteSeo\Plugin;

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
    if ( class_exists( JobDispatcher::class ) ) {
        JobDispatcher::unschedule_all_plugin_groups();
    }

    flush_rewrite_rules();
}
