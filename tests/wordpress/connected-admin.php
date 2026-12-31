<?php
/** Disposable WP Playground only. Intercept every HTTP request. */
declare(strict_types=1);
use DoormanAi\WordPress\ConnectedAdmin;
use DoormanAi\WordPress\Plugin;
if ( ! defined( 'DOORMAN_CONNECT_TEST' ) ) {
	exit;
}
define( 'DOING_AJAX', true );
require '/wordpress/wp-load.php';
require WP_PLUGIN_DIR . '/drmn-ai/drmn-ai.php';
$admin = new ConnectedAdmin( Plugin::instance() );
$expect = static function ( bool $ok, string $label ) {
	if ( ! $ok ) {
		throw new RuntimeException( $label );
	}
};
add_filter( 'wp_die_ajax_handler', static fn() => static function () { throw new RuntimeException( 'wp_die' ); } );
add_filter( 'pre_http_request', static function ( $response, $args, $url ) {
	if ( 'https://api.x.ai/v1/chat/completions' !== $url || ! str_contains( $args['body'], 'New draft' ) || str_contains( $args['body'], '"tools"' ) ) {
		throw new RuntimeException( 'Unexpected provider request' );
	}
	return array( 'response' => array( 'code' => 200 ), 'body' => '{"choices":[{"message":{"content":"Mock answer"}}]}' );
}, 10, 3 );
$run = static function ( array $data, bool $nonce = true ) use ( $admin ) {
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_POST = $_REQUEST = array( 'nonce' => $nonce ? wp_create_nonce( 'doorman_admin_preview' ) : 'bad', 'request' => wp_slash( wp_json_encode( $data ) ) );
	ob_start();
	try {
		$admin->ajax();
	} catch ( RuntimeException $e ) {
		if ( 'wp_die' !== $e->getMessage() ) {
			throw $e;
		}
	}
	return json_decode( ob_get_clean(), true )['data'];
};
wp_set_current_user( 0 );
$read = array( 'op' => 'read' );
$expect( 'denied' === $run( $read ), 'No anonymous clients' );
wp_set_current_user( 1 );
$expect( 'denied' === $run( $read, false ), 'Check the nonce' );
$saved = array( 'business' => 'Live', 'api_key' => 'mock-secret' );
update_option( Plugin::OPTION, $saved );
set_transient( 'dai_overview', 'Live', 100 );
$data = $run( $read );
$expect( ! str_contains( wp_json_encode( $data ), 'mock-secret' ), 'Private key stays local' );
$expect( isset( $data['siteName'], $data['today']['dailyVoice'], $data['today']['dailyReplies'] ), 'Site name and daily totals' );
$expect( is_int( $data['openRequests'] ) && ! isset( $data['requests'] ), 'Only the open request count' );
$input = array( 'op' => 'test', 'base' => $data['settings'], 'changes' => array( 'business' => 'New draft' ), 'message' => 'Can I visit?', 'channel' => 'agent' );
$expect( array( 'answer' => 'Mock answer' ) === $run( $input ), 'Preview with a draft' );
$expect( 'Live' === get_transient( 'dai_overview' ) && $saved === get_option( Plugin::OPTION ), 'Saved facts and settings unchanged' );
echo 'WordPress preview passed';
