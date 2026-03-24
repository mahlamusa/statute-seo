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

add_action( 'plugins_loaded', 'seo_maestro_init', 10 );

function seo_maestro_init() {
	if ( ! class_exists( 'SeoMaestro\Plugin' ) ) {
		return;
	}
	$plugin = \SeoMaestro\Plugin::get_instance();
	$plugin->boot();
	$plugin->register_hooks();

	load_plugin_textdomain(
		'seo-maestro',
		false,
		dirname( SEO_MAESTRO_BASENAME ) . '/languages'
	);
}

/**
 * Template function for outputting breadcrumbs in theme templates.
 *
 * @param bool $echo Whether to echo or return. Default true.
 * @return string Breadcrumb HTML.
 */
function seo_maestro_breadcrumbs( $echo = true ) {
	if ( ! class_exists( 'SeoMaestro\Frontend\Breadcrumbs' ) ) {
		return '';
	}
	$breadcrumbs = new \SeoMaestro\Frontend\Breadcrumbs();
	return $breadcrumbs->render( $echo );
}

register_activation_hook( __FILE__, 'seo_maestro_activate' );
register_deactivation_hook( __FILE__, 'seo_maestro_deactivate' );

function seo_maestro_activate() {
	if ( class_exists( 'SeoMaestro\Database' ) && method_exists( 'SeoMaestro\Database', 'install' ) ) {
		\SeoMaestro\Database::install();
	}
	if ( false === get_option( 'seo_maestro_settings', false ) && class_exists( 'SeoMaestro\Settings' ) ) {
		add_option( 'seo_maestro_settings', \SeoMaestro\Settings::get_defaults() );
	}
	if ( ! wp_next_scheduled( 'seo_maestro_hourly_maintenance' ) ) {
		wp_schedule_event( time(), 'hourly', 'seo_maestro_hourly_maintenance' );
	}
	if ( class_exists( 'SeoMaestro\RoleManager\CapabilityManager' ) ) {
		\SeoMaestro\RoleManager\CapabilityManager::get()->create_capabilities();
	}

	// Set onboarding flag if not already completed (fresh install).
	if ( false === get_option( 'seo_maestro_onboarding_complete' ) ) {
		add_option( 'seo_maestro_onboarding_complete', false );
	}

	// Auto-generate IndexNow API key on activation if not set.
	if ( class_exists( 'SeoMaestro\Services\IndexNowService' ) ) {
		$indexnow_service = new \SeoMaestro\Services\IndexNowService();
		$indexnow_service->get_api_key(); // Auto-generates if empty.
	}

	// Flush rewrite rules so sitemap, llms.txt, and IndexNow key file URLs resolve immediately.
	if ( class_exists( 'SeoMaestro\Sitemap\SitemapRouter' ) ) {
		$sitemap_router = new \SeoMaestro\Sitemap\SitemapRouter();
		$sitemap_router->add_rewrite_rules();
	}
	if ( class_exists( 'SeoMaestro\Frontend\LlmsTxtOutput' ) ) {
		$llms_txt = new \SeoMaestro\Frontend\LlmsTxtOutput();
		$llms_txt->add_rewrite_rules();
	}
	if ( class_exists( 'SeoMaestro\Frontend\IndexNowKeyFile' ) ) {
		$indexnow_key_file = new \SeoMaestro\Frontend\IndexNowKeyFile();
		$indexnow_key_file->add_rewrite_rules();
	}
	flush_rewrite_rules();
}

function seo_maestro_deactivate() {
	wp_clear_scheduled_hook( 'seo_maestro_hourly_maintenance' );
	flush_rewrite_rules();
}
