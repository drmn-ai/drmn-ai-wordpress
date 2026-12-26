<?php
/** Run on its own with php tests/connected-admin.php. No network or WordPress install. */
declare(strict_types=1);

use DoormanAi\WordPress\ConnectedAdmin;
use DoormanAi\WordPress\Plugin;

require __DIR__ . '/phpunit/bootstrap.php';
function apply_filters( $hook, $value, ...$rest ) { return $value; }
function set_url_scheme( $url, $scheme ) { return $url; }
function get_pages( $query ) { return array(); }
function get_posts( $query ) { return array(); }
function get_post_types( $query ) { return array( 'post' ); }
function wp_remote_post( $url, $request ) {
	$GLOBALS['sent'][] = json_decode( $request['body'], true );
	return array();
}
function wp_remote_retrieve_response_code( $response ) { return 200; }
function wp_remote_retrieve_body( $response ) {
	return '{"choices":[{"message":{"content":"Draft answer"}}]}';
}
function expect( bool $ok, string $label ): void {
	if ( ! $ok ) {
		throw new RuntimeException( $label );
	}
}

$wpdb = new DoormanTestWpdb();
$settings = array( 'api_key' => 'private-key', 'requests_email' => 'private@example.org', 'business' => 'Live facts', 'chat_enabled' => 1 );
$GLOBALS['doorman_test_options'][ Plugin::OPTION ] = $settings;
set_transient( 'dai_overview', 'Saved site cache', 600 );
$admin = new ConnectedAdmin( Plugin::instance() );
$data = $admin->dispatch( array( 'op' => 'read' ) );
expect( ! str_contains( json_encode( $data ), 'private' ), 'No keys or private addresses in the snapshot' );
expect( isset( $data['usage']['requests'], $data['integrations']['Website & commerce']['WooCommerce'] ), 'Usage and capabilities present' );
$input = array(
	'base' => $data['settings'],
	'changes' => array( 'business' => 'Trial facts', 'instructions' => 'Give a short answer' ),
	'message' => 'Can I visit?',
	'channel' => 'web',
	'op' => 'test',
);
foreach ( array( 'api_key', 'base_url', 'requests_email', 'model', 'capabilities' ) as $key ) {
	expect( null === ConnectedAdmin::patch( array( $key => 'unauthorized' ) ), 'Reject unrelated settings' );
}
expect( null === ConnectedAdmin::patch( array( 'chat_enabled' => 'true' ) ), 'Strict booleans' );
expect( null === ConnectedAdmin::patch( array( 'instructions' => str_repeat( 'a', 4001 ) ) ), 'Reject oversized changes' );
expect( 'disabled' === $admin->dispatch( array_replace( $input, array( 'changes' => array( 'chat_enabled' => false ) ) ) ), 'Respect draft channel switch' );
expect( 'invalid' === $admin->dispatch( array_replace( $input, array( 'op' => 'publish' ) ) ), 'No publishing endpoint' );
expect( array( 'fields' => $input['changes'] ) === $admin->dispatch( array_replace( $input, array( 'op' => 'review' ) ) ), 'Review contains only changed fields' );
expect( empty( $GLOBALS['sent'] ), 'No automatic model request' );
foreach ( array( 'web', 'agent' ) as $channel ) {
	$input['channel'] = $channel;
	$result = $admin->dispatch( $input );
	expect( 'Draft answer' === $result['answer'], 'Test gets an answer' );
	$body = end( $GLOBALS['sent'] );
	$prompt = json_encode( $body );
	expect( ! isset( $body['tools'] ) && str_contains( $prompt, 'Trial facts' ) && ! str_contains( $prompt, 'Live facts' ), 'Draft-only context, no tools' );
	expect( ( 'agent' === $channel ) === str_contains( $prompt, 'Test assistant' ), 'Correct visitor channel' );
}
expect( 'Saved site cache' === get_transient( 'dai_overview' ), 'Live knowledge cache intact' );
expect( $settings === get_option( Plugin::OPTION ), 'No settings saved' );
$input['base']['business'] = 'Earlier facts';
expect( 'stale' === $admin->dispatch( $input ), 'Reject outdated edits' );
echo "Connected Admin checks passed\n";
