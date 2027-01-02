<?php
/**
 * Removes drmn.ai's tables and settings when the plugin is deleted, on every site of a network.
 *
 * @package DoormanAi
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

// Even deactivated copies still own the shared data. Check before touching any site
// or network records. During bulk deletion WP_UNINSTALL_PLUGIN can name an earlier file.
foreach ( array( 'doorman-ai/doorman-ai.php', 'drmn-ai/drmn-ai.php' ) as $doorman_ai_entry ) {
	$doorman_ai_file = WP_PLUGIN_DIR . '/' . $doorman_ai_entry;
	if ( is_file( $doorman_ai_file ) && realpath( dirname( $doorman_ai_file ) ) !== __DIR__ ) {
		return;
	}
}

/** Removes one site's tables, settings, visitor requests, alerts and sign-in transients. */
$doorman_ai_uninstall_site = static function (): void {
	global $wpdb;
	foreach ( array( 'sessions', 'jtis', 'conversations', 'events', 'requests', 'grants', 'codes', 'tokens', 'bindings', 'leads' ) as $doorman_ai_table ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'doormanai_' . $doorman_ai_table ) );
	}
	delete_option( 'doorman_ai_settings' );
	delete_option( 'doorman_ai_privacy' );
	delete_option( 'doorman_ai_shopper' );
	// Include the optional local credentials, unfinished visits, per-admin locks and daily step counters.
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'doorman\\_ai\\_shopper\\_lock\\_%' OR option_name LIKE 'doorman\\_ai\\_shopper\\_steps\\_%' OR option_name LIKE '\\_transient\\_%dai\\_shopper\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	delete_option( 'doorman_ai_db_version' );
	delete_option( 'doorman_ai_table_repairs' );
	delete_option( 'doorman_ai_table_error' );
	delete_option( 'doorman_ai_tables_lock' );
	delete_transient( 'doorman_ai_repair_wait' );
	delete_transient( 'doorman_ai_provider_check' );
	delete_transient( 'doorman_ai_activated' );
	delete_transient( 'dai_overview' );
	wp_clear_scheduled_hook( 'doorman_ai_tidy' );
	delete_option( 'doorman_ai_migrated' );
	delete_option( 'doorman_ai_visitor_requests' );
	delete_option( 'doorman_ai_provider_health' );
	delete_option( 'doorman_ai_provider_alerts' );
	delete_option( 'doorman_ai_usage' );
	delete_option( 'doorman_ai_google' );
	delete_option( 'doorman_ai_booking_lock' );
	delete_option( 'doorman_ai_provider_lists' );
	delete_transient( 'doorman_ai_google_access' );
	wp_clear_scheduled_hook( 'doorman_ai_provider_probe' );
	wp_clear_scheduled_hook( 'doorman_ai_refresh_lists' );
	wp_clear_scheduled_hook( 'doorman_ai_refresh_lists', array( 'soon' ) );
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE 'doorman\\_ai\\_alert\\_mail\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_doorman\\_ai\\_sample\\_%' OR option_name LIKE '\\_transient\\_timeout\\_doorman\\_ai\\_sample\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\\_transient\\_%dai\\_signin\\_%' OR option_name LIKE '\\_transient\\_timeout\\_dai\\_signin\\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
};

if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $doorman_ai_site ) {
		switch_to_blog( (int) $doorman_ai_site );
		$doorman_ai_uninstall_site();
		restore_current_blog();
	}
} else {
	$doorman_ai_uninstall_site();
}
// User meta is shared by the whole network.
delete_metadata( 'user', 0, 'doorman_ai_alert_dismissed', '', true );
// Site transients are network-wide. Leave a new generation in place so a lookup that
// started with no generation cannot write the release cache back after this cleanup.
set_site_transient( 'doorman_ai_github_release_gen', 'g' . bin2hex( random_bytes( 8 ) ), 30 * DAY_IN_SECONDS );
delete_site_transient( 'doorman_ai_github_release' );
