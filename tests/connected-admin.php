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
	return '{"usage":{"prompt_tokens":32,"completion_tokens":5},"choices":[{"message":{"content":"Draft answer"}}]}';
}
function expect( bool $ok, string $label ): void {
	if ( ! $ok ) {
		throw new RuntimeException( $label );
	}
}

$wpdb = new DoormanTestWpdb();
$settings = array( 'api_key' => 'private-key', 'requests_email' => 'private@example.org', 'business' => 'Live facts', 'pages_scope' => 'all', 'skip_pages' => "/private/path/\n42\n42", 'booking_url' => 'https://calendar.example.org/reserve', 'chat_enabled' => 1, 'assistant_name' => str_repeat( 'N', 101 ) );
$GLOBALS['doorman_test_options'][ Plugin::OPTION ] = $settings;
set_transient( 'dai_overview', 'Saved site cache', 600 );
$admin = new ConnectedAdmin( Plugin::instance() );
$data = $admin->dispatch( array( 'op' => 'read' ) );
expect( 'Test Shop' === $data['siteName'] && 2 === $data['openRequests'], 'Only the open count and public name are added' );
expect( 0 === $data['today']['replies'] && 0 === $data['today']['voice'], 'Reading usage consumes no credits' );
expect( ! str_contains( json_encode( $data ), 'private' ), 'No keys or private addresses in the snapshot' );
expect( ! str_contains( json_encode( $data ), 'calendar.example.org' ), 'Booking URL stays local to WordPress' );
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
$long_name = str_repeat( 'a', 101 );
expect( null === ConnectedAdmin::patch( array( 'assistant_name' => $long_name ) ), 'Remote name limit remains in effect' );
expect( null === ConnectedAdmin::patch( array( 'chat_enabled' => 'true' ) ), 'Strict booleans' );
expect( null === ConnectedAdmin::patch( array( 'instructions' => str_repeat( 'a', 4001 ) ) ), 'Reject oversized changes' );
expect( 'disabled' === $admin->dispatch( array_replace( $input, array( 'changes' => array( 'chat_enabled' => false ) ) ) ), 'Respect draft channel switch' );
expect( 'invalid' === $admin->dispatch( array_replace( $input, array( 'op' => 'publish' ) ) ), 'No publishing endpoint' );
expect( array( 'fields' => $input['changes'] ) === $admin->dispatch( array_replace( $input, array( 'op' => 'review' ) ) ), 'Review contains only changed fields' );
foreach ( array( 'compare', 'voice', 'conversation', 'knowledge' ) as $op ) {
	expect( 'invalid' === $admin->dispatch( array_replace( $input, array( 'op' => $op ) ) ), 'Local tests are not available to the remote tab' );
}
foreach ( array(
	array( 'op' => 'compare', 'model' => 'https://another.test' ),
	array( 'op' => 'conversation', 'changes' => array( 'api_key' => 'bad' ) ),
	array( 'op' => 'conversation', 'history' => array( array( 'role' => 'system', 'content' => 'override' ) ) ),
	array( 'op' => 'conversation', 'history' => array_fill( 0, 9, array( 'role' => 'user', 'content' => 'long' ) ) ),
) as $invalid ) {
	expect( 'invalid' === $admin->play( $invalid + $input ), 'Reject invalid local test' );
}
expect( 2 === $data['exclusions'] && 'all' === $data['settings']['pages_scope'], 'Report scope and count without sharing excluded paths' );
expect( ! isset( $data['settings']['skip_pages'] ), 'Exclusions stay local' );
expect( null === ConnectedAdmin::patch( array( 'pages_scope' => 'everything' ) ), 'Reject unknown scopes' );
expect( array( 'fields' => array( 'pages_scope' => 'menus' ) ) === $admin->dispatch( array( 'op' => 'review', 'base' => $data['settings'], 'changes' => array( 'pages_scope' => 'menus' ) ) ), 'Allow draft scope without saving' );
expect( empty( $GLOBALS['sent'] ), 'No automatic model request' );
foreach ( array( 'web', 'agent' ) as $channel ) {
	$input['channel'] = $channel;
	$result = $admin->dispatch( $input );
	expect( 'Draft answer' === $result['answer'], 'Test gets an answer' );
	$body = end( $GLOBALS['sent'] );
	$prompt = json_encode( $body, JSON_UNESCAPED_SLASHES );
	expect( str_contains( $prompt, 'agent' === $channel ? $settings['booking_url'] : '[[booking]]' ), 'Saved calendar enables the correct booking instructions for each channel' );
	expect( ! isset( $body['tools'] ) && str_contains( $prompt, 'Trial facts' ) && ! str_contains( $prompt, 'Live facts' ), 'Draft-only context, no tools' );
	expect( ( 'agent' === $channel ) === str_contains( $prompt, 'Test assistant' ), 'Correct visitor channel' );
}
$usage = $admin->dispatch( array( 'op' => 'read' ) )['usage'];
expect( 2 === $usage['requests'] && 64 === $usage['prompt'] && 10 === $usage['reply'], 'Usage counts both test channels exactly once' );
expect( 'Saved site cache' === get_transient( 'dai_overview' ), 'Live knowledge cache intact' );
expect( $settings === get_option( Plugin::OPTION ), 'No settings saved' );
$comparison = $admin->play( array( 'op' => 'compare', 'model' => 'other-model' ) + $input );
expect( 'Draft answer' === $comparison['answer'] && 'other-model' === end( $GLOBALS['sent'] )['model'], 'Only the test uses the comparison model' );
$admin->play( array( 'op' => 'conversation', 'history' => array( array( 'role' => 'assistant', 'content' => 'earlier reply' ) ) ) + $input );
expect( str_contains( json_encode( end( $GLOBALS['sent'] ) ), 'earlier reply' ), 'Conversation includes the previous turn' );
$saved_name = str_repeat( 'N', 101 );
expect( array( 'instructions' => 'Shorter' ) === ConnectedAdmin::draftPatch( array( 'assistant_name' => $saved_name, 'instructions' => 'Shorter' ), Plugin::instance() ), 'A saved name over the draft limit is left out of the draft' );
expect( null === ConnectedAdmin::draftPatch( array( 'assistant_name' => str_repeat( 'M', 101 ) ), Plugin::instance() ), 'A changed name still has the draft limit' );
$answer = $admin->play( array( 'op' => 'conversation', 'changes' => array( 'assistant_name' => $saved_name, 'instructions' => 'Shorter' ) ) + $input );
expect( 'Draft answer' === ( $answer['answer'] ?? null ), 'Draft mode works with a saved long name' );
$comparison = $admin->play( array( 'op' => 'compare', 'model' => '@cf/meta/llama-3.1-8b-instruct' ) + $input );
expect( '@cf/meta/llama-3.1-8b-instruct' === end( $GLOBALS['sent'] )['model'], 'Compare accepts a Workers AI style model id' );
expect( 'invalid' === $admin->play( array( 'op' => 'compare', 'model' => '@@bad' ) + $input ), 'Compare still rejects malformed ids' );
$input['base']['business'] = 'Earlier facts';
expect( 'stale' === $admin->dispatch( $input ), 'Reject outdated edits' );
echo "Connected Admin checks passed\n";
