<?php
/** Replay WordPress Delete on the inactive GitHub plugin in the disposable directory test. */
declare(strict_types=1);

if ( 'cli' !== PHP_SAPI || 'github-hosted' !== getenv( 'RUNNER_ENVIRONMENT' ) ) {
	exit( 2 );
}
require $argv[1] . '/wp-load.php';
if ( ! defined( 'DOORMAN_DIRECTORY_QA' ) || ! DOORMAN_DIRECTORY_QA || 'directory_qa' !== DB_NAME ) {
	exit( 2 );
}
require_once ABSPATH . 'wp-admin/includes/plugin.php';
require_once ABSPATH . 'wp-admin/includes/file.php';
wp_set_current_user( 1 );
$old = 'doorman-ai/doorman-ai.php';
if ( ! is_uninstallable_plugin( $old ) || is_plugin_active( $old ) || ! is_plugin_active( 'drmn-ai/drmn-ai.php' ) ) {
	throw new RuntimeException( 'Expected inactive 0.3.18 and active directory plugin' );
}
foreach ( array( 'plugin_action_links_', 'network_admin_plugin_action_links_' ) as $prefix ) {
	$links = apply_filters( $prefix . $old, array( 'delete' => 'Delete' ) );
	if ( isset( $links['delete'] ) || ! isset( $links['drmn-shared'] ) ) {
		throw new RuntimeException( 'Missing shared data warning on the Plugins screen' );
	}
}
$table = $wpdb->prefix . 'doormanai_leads';
$row   = array(
	'name'        => 'Cam',
	'email'       => 'switch@example.test',
	'summary'     => 'Arrange pickup',
	'created_at'  => time(),
	'resolved_at' => 0,
);
if ( ! $wpdb->insert( $table, $row ) ) {
	throw new RuntimeException( 'Could not seed the Inbox lead' );
}
// Fail if core reaches uninstall.php, silently skips the test, or blocks an unrelated plugin.
do_action( 'pre_uninstall_plugin', 'another/another.php', array() );
$blocked = new RuntimeException( 'Blocked unsafe uninstall' );
add_filter(
	'wp_die_handler',
	static fn() => static function ( $message, $title, $args ) use ( $blocked ): void {
		if ( 409 !== $args['response'] || ! str_contains( $message, 'Inbox' ) ) {
			throw new RuntimeException( 'Unexpected deletion error' );
		}
		throw $blocked;
	}
);
try {
	delete_plugins( array( $old ) );
	throw new RuntimeException( 'Legacy Delete was not blocked' );
} catch ( RuntimeException $e ) {
	if ( $blocked !== $e ) {
		throw $e;
	}
}
$settings = get_option( 'doorman_ai_settings' );
if ( ! is_file( WP_PLUGIN_DIR . '/' . $old )
	|| 'fixture-only' !== $settings['api_key'] || 'fixture-voice' !== $settings['deepgram_api_key']
	|| 'Cam' !== $settings['assistant_name'] || 'Avery' !== get_option( 'doorman_ai_visitor_requests' )[0]['name']
	|| $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
	throw new RuntimeException( 'Shared records were lost' );
}
echo "PASS legacy Delete protects settings, keys and Inbox data\n";
