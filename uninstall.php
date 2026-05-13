<?php
/**
 * Fired when the plugin is uninstalled (deleted).
 *
 * @package StatuteSeo
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$autoload = dirname( __FILE__ ) . '/vendor/autoload.php';
if ( file_exists( $autoload ) ) {
	require_once $autoload;
}

// Always remove capabilities.
if ( class_exists( 'StatuteSeo\RoleManager\CapabilityManager' ) ) {
	\StatuteSeo\RoleManager\CapabilityManager::get()->remove_capabilities();
}

// Only perform full data cleanup if the user opted in.
$settings       = get_option( 'statute_seo_settings', array() );
$delete_all     = isset( $settings['general']['delete_data_on_uninstall'] ) && $settings['general']['delete_data_on_uninstall'];

if ( ! $delete_all ) {
	return;
}

global $wpdb;

// Delete plugin options.
$option_keys = array(
	'statute_seo_settings',
	'statute_seo_openai_key_encrypted',
	'statute_seo_logs',
	'statute_seo_db_version',
);
foreach ( $option_keys as $option_key ) {
	delete_option( $option_key );
}

// Batch delete all post meta with _statute_seo_ prefix.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
		$wpdb->esc_like( '_statute_seo_' ) . '%'
	)
);

// Batch delete all term meta with _statute_seo_ prefix.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->termmeta} WHERE meta_key LIKE %s",
		$wpdb->esc_like( '_statute_seo_' ) . '%'
	)
);

// Batch delete all user meta with _statute_seo_ prefix.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s",
		$wpdb->esc_like( '_statute_seo_' ) . '%'
	)
);

// Delete all transients with statute_seo_ prefix.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
$wpdb->query(
	$wpdb->prepare(
		"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
		$wpdb->esc_like( '_transient_statute_seo_' ) . '%',
		$wpdb->esc_like( '_transient_timeout_statute_seo_' ) . '%'
	)
);

// Drop custom tables.
$tables = array(
	$wpdb->prefix . 'statute_seo_404_logs',
);
foreach ( $tables as $table ) {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	$wpdb->query( "DROP TABLE IF EXISTS $table" );
}

// Clear Action Scheduler hooks for the statute-seo group.
if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( '', array(), 'statute-seo' );
}
