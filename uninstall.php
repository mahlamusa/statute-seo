<?php
/**
 * Fired when the plugin is uninstalled (deleted).
 *
 * @package SeoMaestro
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$autoload = dirname( __FILE__ ) . '/vendor/autoload.php';
if ( file_exists( $autoload ) ) {
	require_once $autoload;
}

if ( class_exists( 'SeoMaestro\RoleManager\CapabilityManager' ) ) {
	\SeoMaestro\RoleManager\CapabilityManager::get()->remove_capabilities();
}
