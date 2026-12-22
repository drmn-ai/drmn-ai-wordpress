<?php
/**
 * Run only in a disposable WordPress Playground. The plugin must be mounted as doorman-ai.
 * The account service and model are intercepted before network I/O.
 */
declare(strict_types=1);
use DoormanAi\WordPress\Plugin;
use DoormanAi\WordPress\Shopper;

if ( ! defined( 'DOORMAN_SHOPPER_TEST' ) ) {
	exit;
}
// wp_send_json() ends the script with die outside AJAX mode, which would skip the handlers below.
if ( ! defined( 'DOING_AJAX' ) ) {
	define( 'DOING_AJAX', true );
}
require_once '/wordpress/wp-load.php';
require_once WP_PLUGIN_DIR . '/doorman-ai/doorman-ai.php';
function demand( bool $ok, string $name ): void {
	if ( ! $ok ) {
		throw new RuntimeException( 'FAILED ' . $name );
	}
}
wp_set_current_user( 1 );
$plugin = Plugin::instance();
$shopper = new Shopper( $plugin );
$requests = array();
$ai = array();
$connected = true;
$block = true;
$bad_report = true;
$fake = static function ( $response, $args, $url ) use ( &$requests, &$ai, &$connected, &$block, &$bad_report ) {
	$ok = static fn( $out ) => array( 'response' => array( 'code' => 200 ), 'body' => wp_json_encode( $out ) );
	if ( str_starts_with( $url, 'https://app.drmn.ai/api/wordpress?action=' ) ) {
		$requests[] = array( $url, $args );
		demand( empty( $args['body'] ) && ! str_contains( $args['user-agent'], home_url() ), 'no data in account request' );
		demand( 0 === $args['redirection'] && ! str_contains( $args['headers']['Authorization'], 'test-provider-secret' ), 'no redirect or key sharing' );
		if ( $block ) {
			return new WP_Error( 'offline' );
		}
		if ( str_ends_with( $url, 'disconnect' ) ) {
			$connected = false;
		}
		return $ok( array( 'connected' => $connected, 'profiles' => array_fill_keys(
			array( 'budget', 'skeptic', 'returning', 'comparing' ), array( 'First question', 'Follow up', 'Review' )
		) ) );
	}
	if ( 'https://api.x.ai/v1/chat/completions' !== $url ) {
		return new WP_Error( 'external request refused' );
	}
	$body = json_decode( $args['body'], true );
	$ai[] = $body;
	$prompt = $body['messages'][0]['content'];
	$text = match ( $prompt ) {
		'First question' => 'What is included?',
		'Follow up'      => 'What about refunds?',
		'Review'         => 'malformed',
		default          => 'See the trial.',
	};
	if ( 'Review' === $prompt && ! $bad_report ) {
		$entry = array( 'status' => 'partial', 'reply' => 2, 'finding' => 'Trial mentioned.', 'suggestion' => 'Add refund details.' );
		$text = wp_json_encode( array( 'summary' => 'Unsure', 'answer' => $entry, 'confidence' => $entry, 'nextStep' => $entry ) );
	}
	return $ok( array( 'choices' => array( array( 'message' => array( 'content' => $text ) ) ) ) );
};
add_filter( 'pre_http_request', $fake, 10, 3 );
$die = static fn() => static function () { throw new RuntimeException( 'wp_die' ); };
add_filter( 'wp_die_handler', $die );
add_filter( 'wp_die_ajax_handler', $die );
$ajax = static function ( string $op, array $args = array(), bool $valid = true ) use ( $shopper ) {
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_POST = $_REQUEST = array( 'nonce' => $valid ? wp_create_nonce( 'doorman_ai_shopper' ) : 'invalid', 'op' => $op ) + $args;
	ob_start();
	try {
		$shopper->ajax();
	} catch ( RuntimeException $e ) {
		if ( 'wp_die' !== $e->getMessage() ) {
			throw $e;
		}
	}
	$raw = ob_get_clean();
	$out = json_decode( $raw, true );
	demand( is_array( $out ), 'JSON response ' . $op . ' ' . substr( $raw, 0, 160 ) );
	return $out['data'];
};
update_option( Plugin::OPTION, array( 'api_key' => 'test-provider-secret', 'instructions' => 'PRIVATE CONFIG', 'requests_enabled' => true ) );
$original = get_option( Plugin::OPTION );
$start = array( 'goal' => 'Find a trial', 'profile' => 'budget' );
ob_start();
$shopper->panel();
$page = ob_get_clean();
demand( str_contains( $page, 'Connect a free' ) && ! str_contains( $page, 'test-provider-secret' ), 'optional panel' );
demand( 'denied' === $ajax( 'connect', array(), false ), 'nonce' );
wp_set_current_user( 0 );
demand( 'denied' === $ajax( 'connect' ), 'owner only' );
wp_set_current_user( 1 );
demand( 'account' === $ajax( 'start', $start ) && empty( $requests ) && empty( $ai ), 'disconnected and no external calls' );
$pair = $ajax( 'connect' )['pair'];
demand( empty( $requests ) && strlen( $pair ) === 64, 'no implicit connection' );
demand( 'service' === $ajax( 'check' ), 'handles unavailable account backend' );
$block = false;
demand( $ajax( 'check' )['connected'], 'connected' );
demand( hash( 'sha256', get_option( Shopper::OPTION ) ) === $pair, 'bound to the installation' );
foreach ( array( 'budget', 'returning', 'comparing', 'skeptic' ) as $profile ) {
	$ai = array();
	$start['profile'] = $profile;
	$run = $ajax( 'start', $start );
	demand( ! isset( $run['guide'] ) && ! isset( $run['connection'] ) && isset( $run['id'] ), 'no credential in run' );
	$next = static fn( int $step ) => $ajax( 'next', array( 'id' => $run['id'], 'step' => (string) $step, 'turns' => 'forged' ) );
	for ( $n = 0; $n < 4; ++$n ) {
		$current = $next( $n );
		demand( is_array( $current ) && $n + 1 === count( $current['turns'] ), 'turn ' . $n . ' ' . $profile . ' ' . ( is_string( $current ) ? $current : '' ) );
		$next( $n );
	}
	demand( count( $ai ) === 4, 'no repeated model calls on stale steps' );
	if ( $bad_report ) {
		demand( 'provider' === $next( 4 ) && 4 === count( $ajax( 'restore' )['turns'] ), 'evidence retained' );
		$bad_report = false;
	}
	$done = $next( 4 );
	demand( 'Unsure' === $done['report']['summary'] && 3 === count( $done['report']['findings'] ), 'report' );
	demand( ! str_contains( wp_json_encode( $ai ), 'forged' ) && ! isset( $ai[1]['tools'] ) && ! isset( $ai[3]['tools'] ), 'no tools or injected messages' );
	demand( ! str_contains( wp_json_encode( $ai[0] ), 'PRIVATE CONFIG' ) && str_contains( wp_json_encode( $ai[1] ), 'PRIVATE CONFIG' ), 'separate contexts' );
	demand( ( 'comparing' === $profile ) === str_contains( wp_json_encode( $ai[1] ), 'personal AI agent acting' ), 'agent channel' );
}
$ajax( 'clear', array( 'id' => bin2hex( random_bytes( 16 ) ) ) );
demand( $run['id'] === $ajax( 'restore' )['id'], 'a stale tab does not clear a newer visit' );
$ajax( 'clear', array( 'id' => $run['id'] ) );
demand( array() === $ajax( 'restore' ), 'cleared' );
demand( $ajax( 'disconnect' )['removed'] && ! get_option( Shopper::OPTION ), 'disconnect' );
demand( 'account' === $ajax( 'start', $start ) && get_option( Plugin::OPTION ) === $original, 'no change to live configuration' );
demand( ! get_option( 'doorman_ai_visitor_requests' ), 'no customer request' );
$store = new \DoormanAi\WordPress\VisitorRequests( $plugin );
$row = array( 'contact' => 'one@example.test', 'topic' => 'Example' );
$other = array( 'contact' => 'two@example.test' );
update_option( $store::OPTION, array( $other, $row ), false );
list( $other, $row ) = $store->recent();
$token = $store::token( $row );
demand( $row === $store->record( $token, false ) && count( $store->recent() ) === 2, 'local request export' );
demand( null === $store->record( 'wrong', true ), 'invalid request token' );
demand( $row === $store->record( $token, true ) && array( $other ) === $store->recent(), 'local request deletion' );
demand( null === $store->record( $token, true ), 'stale removal' );
file_put_contents( '/verification/passed.txt', 'PASS WordPress ' . $GLOBALS['wp_version'] . ', four profiles, retry, capability, nonce, clear, disconnect and no live edits.' );
