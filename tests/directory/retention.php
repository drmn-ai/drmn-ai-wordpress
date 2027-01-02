<?php
/** Test the directory ZIP on the runner's throwaway MySQL installation, just before uninstall. */
declare(strict_types=1);

use DoormanAi\WordPress\Plugin;
use DoormanAi\WordPress\Privacy;
use DoormanAi\WordPress\VisitorRequests;

if ( 'cli' !== PHP_SAPI || 'github-hosted' !== getenv( 'RUNNER_ENVIRONMENT' ) ) {
	exit( 2 );
}
require $argv[1] . '/wp-load.php';
if ( ! defined( 'DOORMAN_DIRECTORY_QA' ) || 'directory_qa' !== DB_NAME ) {
	exit( 2 );
}
$privacy = new Privacy( Plugin::instance() );
$table   = $wpdb->prefix . 'doormanai_leads';
$forms   = array();
$old     = time() - 45 * DAY_IN_SECONDS;
foreach ( array( 'open' => 0, 'expired' => $old, 'recent' => time() ) as $id => $resolved ) {
	$forms[] = array( 'inbox_id' => $id, 'resolved_at' => (string) $resolved );
	$row     = array(
		'name'        => $id,
		'email'       => 'retention@example.test',
		'summary'     => 'Test',
		'created_at'  => $old,
		'resolved_at' => $resolved,
	);
	if ( ! $wpdb->insert( $table, $row ) ) {
		throw new RuntimeException( 'Could not seed a retention test lead' );
	}
}
delete_option( 'doorman_ai_privacy' );
update_option( VisitorRequests::OPTION, $forms, false );
$verify = static function ( array $expected ) use ( $table, $wpdb ): void {
	$leads = $wpdb->get_col( $wpdb->prepare( 'SELECT name FROM %i WHERE email = %s', $table, 'retention@example.test' ) );
	$forms = array_column( get_option( VisitorRequests::OPTION ), 'inbox_id' );
	sort( $leads );
	sort( $forms );
	if ( $expected !== $leads || $expected !== $forms ) {
		throw new RuntimeException( 'Incorrect retention of leads or visitor requests' );
	}
};
$privacy->tidy();
$verify( array( 'expired', 'open', 'recent' ) );
update_option( 'doorman_ai_privacy', array( 'days' => 30 ), false );
$privacy->tidy();
$verify( array( 'open', 'recent' ) );
echo "PASS default retention and 30-day cleanup of resolved requests and leads\n";

// Seed otherwise intermittent diagnostics and check them again after WordPress deletes the plugin.
update_option( 'doorman_ai_table_error', array( 'error' => 'fixture' ), false );
update_option( 'doorman_ai_table_repairs', array( 'notes' => array( 'fixture' ) ), false );
foreach ( array( 'doorman_ai_repair_wait', 'doorman_ai_provider_check', 'doorman_ai_activated', 'dai_overview' ) as $key ) {
	set_transient( $key, 'fixture', 600 );
}
