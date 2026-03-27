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

// Always remove capabilities.
if ( class_exists( 'SeoMaestro\RoleManager\CapabilityManager' ) ) {
	\SeoMaestro\RoleManager\CapabilityManager::get()->remove_capabilities();
}

// Only perform full data cleanup if the user opted in.
$settings       = get_option( 'seo_maestro_settings', array() );
$delete_all     = isset( $settings['general']['delete_data_on_uninstall'] ) && $settings['general']['delete_data_on_uninstall'];

if ( ! $delete_all ) {
	return;
}

global $wpdb;

// Delete plugin options.
$option_keys = array(
	'seo_maestro_settings',
	'seo_maestro_openai_key_encrypted',
	'seo_maestro_logs',
	'seo_maestro_db_version',
);
foreach ( $option_keys as $option_key ) {
	delete_option( $option_key );
}

// Batch delete all post meta with _seo_maestro_ prefix.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
		$wpdb->esc_like( '_seo_maestro_' ) . '%'
	)
);

// Batch delete all term meta with _seo_maestro_ prefix.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->termmeta} WHERE meta_key LIKE %s",
		$wpdb->esc_like( '_seo_maestro_' ) . '%'
	)
);

// Batch delete all user meta with _seo_maestro_ prefix.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s",
		$wpdb->esc_like( '_seo_maestro_' ) . '%'
	)
);

// Delete all transients with seo_maestro_ prefix.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_seo_maestro_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_seo_maestro_' ) . '%'
	)
);

// Drop custom tables.
$tables = array(
	$wpdb->prefix . 'seo_maestro_404_logs',
);
foreach ( $tables as $table ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "DROP TABLE IF EXISTS $table" );
}

// Clear Action Scheduler hooks for the seo-maestro group.
if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( '', array(), 'seo-maestro' );
}
