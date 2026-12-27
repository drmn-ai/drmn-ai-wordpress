<?php
/** Run only in a disposable Playground, on a fresh installation. */
declare(strict_types=1);
use DoormanAi\WordPress\Admin;
use DoormanAi\WordPress\Plugin;
use DoormanAi\WordPress\Privacy;
use DoormanAi\WordPress\Inbox;
use DoormanAi\WordPress\VisitorRequests;
if ( ! defined( 'DOORMAN_INBOX_TEST' ) ) {
	exit;
}
require_once '/wordpress/wp-load.php';
require_once WP_PLUGIN_DIR . '/doorman-ai/doorman-ai.php';
function check_privacy( bool $ok, string $name ): void {
	if ( ! $ok ) {
		throw new RuntimeException( $name . ' ' . $GLOBALS['wpdb']->last_error );
	}
}
wp_set_current_user( 1 );
update_option( Plugin::OPTION, array( 'requests_enabled' => 1 ) );
$plugin = Plugin::instance();
check_privacy( ! get_option( Plugin::DB_VERSION_OPTION ) && ! get_option( VisitorRequests::OPTION ), 'fresh database' );
$plugin->maybeInstall();
$privacy = new Privacy( $plugin );
$admin   = new Admin( $plugin );
$inbox   = new Inbox( $plugin );
$db      = $plugin->db();
$prefix  = $db->prefix();
$old     = time() - 45 * DAY_IN_SECONDS;
foreach ( array( 0, $old, time() ) as $at ) {
	$db->run( "INSERT INTO {$prefix}leads(name,email,summary,created_at,resolved_at) VALUES ('Jane Smith','jane@example.test','Private question',?,?)", array( $old, $at ) );
}
$form = array( 'at' => gmdate( 'c' ), 'name' => 'Jane Smith', 'contact' => 'jane@example.test', 'topic' => 'Private question', 'mailed' => '0' );
update_option( VisitorRequests::OPTION, array( $form, $form + array( 'resolved_at' => $old ) ), false );
$privacy->tidy();
check_privacy( 3 === $inbox->counts()['resolved'], 'default never expires' );
$show = static function ( array $args ) use ( $admin ): string {
	$_GET = $args;
	ob_start();
	$admin->page();
	return ob_get_clean();
};
$open = $inbox->items( 'open', 1 );
check_privacy( 2 === count( $open ), 'both linked types' );
foreach ( $open as $r ) {
	$k = $r['key'];
	$html = $show( array( 'view' => 'privacy', 'record' => $k ) );
	check_privacy( str_contains( $html, 'View in inbox' ) && str_contains( $html, 'Export JSON' ) && ! str_contains( $html, 'Mark resolved' ), 'privacy links' );
	check_privacy( ! str_contains( $html, 'jane@example' ) && ! str_contains( $html, 'Private question' ), 'masked' );
	$html = $show( array( 'view' => 'inbox', 'record' => $k ) );
	check_privacy( str_contains( $html, 'Manage visitor data' ) && str_contains( $html, 'Private question' ) && ! str_contains( $html, 'Delete permanently' ) && 1 === substr_count( $html, '<details' ), 'single inbox link' );
}
add_filter( 'wp_die_handler', static fn() => static function () { throw new RuntimeException( 'denied' ); } );
add_filter( 'wp_redirect', static function ( $to ) { throw new RuntimeException( str_contains( $to, 'view=privacy' ) ? 'ok' : 'wrong redirect' ); } );
$submit = static function ( string $key, array $data, bool $valid = true ) use ( $privacy ) {
	$_SERVER['REQUEST_METHOD'] = 'POST';
	$_POST = $_REQUEST = $data + array( 'record' => $key, '_wpnonce' => $valid ? wp_create_nonce( 'doorman_privacy_' . get_current_blog_id() . '_' . $key ) : 'bad' );
	try {
		$privacy->handle();
	} catch ( RuntimeException $e ) {
		return $e->getMessage();
	}
	throw new RuntimeException( 'handler did not exit' );
};
$save = array( 'operation' => 'save', 'days' => '30', 'agree' => 'yes' );
check_privacy( 'denied' === $submit( 'settings', $save ), 'agreement needs notice' );
check_privacy( 'denied' === $submit( 'settings', array( 'days' => '-1', 'notice' => 'abc' ) + $save ), 'bad duration' );
check_privacy( 'ok' === $submit( 'settings', $save + array( 'notice' => 'Example notice' ) ), 'save privacy' );
check_privacy( Privacy::settings()['agree'] && 'Example notice' === Privacy::settings()['notice'], 'saved' );
$rest = new \DoormanAi\WordPress\Rest( $plugin );
$request = static function ( array $body ): WP_REST_Request {
	$r = new WP_REST_Request( 'POST' );
	$r->set_header( 'Content-Type', 'application/json' );
	$r->set_header( 'Origin', home_url() );
	$r->set_body( wp_json_encode( $body ) );
	return $r;
};
add_filter( 'doorman_ai_voice_ready', '__return_true' );
$version = Privacy::noticeVersion( Privacy::settings() );
foreach ( array( array(), array( 'notice_ack' => true ), array( 'notice_ack' => 'stale' ) ) as $body ) {
	foreach ( array( 'chat', 'voiceSession', 'visitorRequest', 'tool' ) as $method ) {
		$response = $rest->$method( $request( $body + array( 'name' => 'capture_lead' ) ) );
		$data = $response->get_data();
		check_privacy( 409 === $response->get_status() && 'notice_required' === $data['error'] && 'Example notice' === $data['notice'] && $version === $data['notice_version'], $method . ' needs current agreement ' . $response->get_status() );
		check_privacy( 'no-store' === $response->get_headers()['Cache-Control'], 'uncached notice' );
	}
}
// With agreement, normal empty-message validation runs without contacting a provider.
check_privacy( 400 === $rest->chat( $request( array( 'notice_ack' => $version ) ) )->get_status(), 'accepted current notice' );
check_privacy( 'ok' === $submit( 'settings', $save + array( 'notice' => 'Updated notice' ) ), 'update notice' );
check_privacy( 409 === $rest->voiceSession( $request( array( 'notice_ack' => $version ) ) )->get_status(), 'reject outdated notice' );
remove_filter( 'doorman_ai_voice_ready', '__return_true' );
// Simulate an older cached policy after the owner disabled or extended expiry.
$cached = Privacy::settings();
foreach ( array( 0, 90 ) as $days ) {
	update_option( 'doorman_ai_privacy', array( 'days' => $days ) + $cached, false );
	wp_cache_set( 'doorman_ai_privacy', maybe_serialize( $cached ), 'options' );
	check_privacy( 30 === Privacy::settings()['days'], 'old policy is cached' );
	$privacy->tidy();
	check_privacy( 3 === $inbox->counts()['resolved'], 'saved policy protects both stores' );
	wp_cache_delete( 'doorman_ai_privacy', 'options' );
}
update_option( 'doorman_ai_privacy', $cached, false );
$privacy->tidy();
check_privacy( array( 'open' => 2, 'unsent' => 2, 'resolved' => 1 ) === $inbox->counts(), 'expires only old resolved form and lead' );
$_POST = $_REQUEST = array( '_wpnonce' => wp_create_nonce( 'doorman_privacy_' . get_current_blog_id() . '_search' ), 'find' => 'JANE@example.test' );
check_privacy( 2 === substr_count( $show( array( 'view' => 'privacy', 'kind' => 'leads' ) ), 'class="card visitor-data"' ), 'email search' );
$_POST['find'] = 'unrelated@example.test';
check_privacy( str_contains( $show( array( 'view' => 'privacy', 'kind' => 'leads' ) ), 'No matching' ), 'email filter' );
$delete = array( 'operation' => 'delete', 'confirmed' => 'yes' );
foreach ( $open as $r ) {
	$k = $r['key'];
	check_privacy( 'denied' === $submit( $k, array( 'operation' => 'delete' ) ), 'require confirmation' );
	check_privacy( 'denied' === $submit( $k, $delete, false ), 'nonce' );
	wp_set_current_user( 0 );
	check_privacy( 'denied' === $submit( $k, $delete ), 'administrator' );
	wp_set_current_user( 1 );
	check_privacy( 'ok' === $submit( $k, $delete ), 'delete' );
	check_privacy( 'denied' === $submit( $k, $delete ), 'repeated delete' );
	check_privacy( str_contains( $show( array( 'view' => 'inbox', 'record' => $k ) ), 'changed or was removed' ), 'no fallback to unrelated record' );
}
check_privacy( 0 === $inbox->counts()['open'], 'removed from both views' );
add_filter( 'pre_wp_mail', '__return_false' );
$capture = array( 'name' => 'capture_lead', 'arguments' => array( 'email' => 'test@example.org', 'name' => 'Jo', 'summary' => 'Request from a call' ), 'channel' => 'voice' );
$capture['notice_ack'] = Privacy::noticeVersion( Privacy::settings() );
$result = $rest->tool( $request( $capture ) )->get_data();
check_privacy( ( $result['saved'] ?? false ) && false === $result['delivered'] && 1 === $inbox->counts()['unsent'], 'voice lead saved when mail fails' );
$id = 'cnv_12345678901234567890';
$db->run( "INSERT INTO {$prefix}conversations(id,owner_key,client_id,client_name,version,context,created_at,updated_at) VALUES (?,'owner','test','Test','1','{}',10,10)", array( $id ) );
$service = $plugin->conversations();
$session = array( 'owner_key' => 'owner', 'account' => 1 );
( new ReflectionMethod( $service, 'checkAccount' ) )->invoke( $service, $session, $id );
check_privacy( ( new ReflectionMethod( $service, 'storeRequest' ) )->invoke( $service, $session, 'accepted', $id, "/{$id}/messages", 'hash', 'message', 202 ), 'store a request for a live conversation' );
( new ReflectionMethod( $service, 'addEvent' ) )->invoke( $service, $id, 'message', array( 'text' => 'Private' ) );
check_privacy( 'denied' === $submit( $id, $delete ), 'active conversation protected' );
$export = new ReflectionMethod( Privacy::class, 'conversation' );
check_privacy( 1 === count( $export->invoke( $privacy, $id )['events'] ), 'transcript intact' );
$break_read = static fn( $sql ) => str_contains( $sql, "JOIN {$prefix}events" ) ? "SELECT * FROM {$prefix}missing" : $sql;
add_filter( 'query', $break_read );
check_privacy( null === $export->invoke( $privacy, $id ), 'failed event query blocks export' );
remove_filter( 'query', $break_read );
$db->run( "UPDATE {$prefix}events SET body='corrupt' WHERE conversation_id=?", array( $id ) );
check_privacy( null === $export->invoke( $privacy, $id ), 'invalid transcript blocks export' );
$key = hash( 'sha256', "owner\noriginal" );
$db->run( "INSERT INTO {$prefix}requests (rkey,conversation_id,path,body_hash,kind,status) VALUES (?,?,'/','private','message',201)", array( $key, $id ) );
$db->run( "UPDATE {$prefix}conversations SET closed=1 WHERE id=?", array( $id ) );
check_privacy( 'ok' === $submit( $id, $delete ), 'delete closed' );
try {
	$service->start( $session, '{"id":"original","message":{"author":{"type":"user"},"text":"Private"}}', array() );
	check_privacy( false, 'erased start replayed' );
} catch ( \DoormanAi\Core\PapError $e ) {
	check_privacy( 404 === $e->status(), 'replay refused after deletion' );
}
$marker = $db->all( "SELECT * FROM {$prefix}requests WHERE rkey=?", array( $key ) )[0];
check_privacy( '' === $marker['body_hash'] && '' === $marker['conversation_id'] && 'erased' === $marker['kind'], 'receipt stripped' );
// Resume writes admitted just before the conversation was erased.
( new ReflectionMethod( $service, 'addEvent' ) )->invoke( $service, $id, 'message', array( 'text' => 'late' ) );
foreach ( array( 'storeRequest' => array( $session, 'late', $id, "/{$id}/messages", 'hash', 'message', 202 ), 'checkAccount' => array( $session, $id ) ) as $method => $args ) {
	try {
		( new ReflectionMethod( $service, $method ) )->invokeArgs( $service, $args );
	} catch ( \DoormanAi\Core\PapError $e ) {
		// The deleted conversation cannot accept this write.
	}
}
foreach ( array( 'requests', 'bindings', 'events' ) as $table ) {
	check_privacy( ! $db->all( "SELECT * FROM {$prefix}{$table} WHERE conversation_id=?", array( $id ) ), 'no late ' . $table );
}
$db->run( "UPDATE {$prefix}requests SET path='/erased/20000101000000' WHERE rkey=?", array( $key ) );
$service->tidy( DAY_IN_SECONDS, 90 * DAY_IN_SECONDS );
check_privacy( ! $db->all( "SELECT * FROM {$prefix}requests WHERE rkey=?", array( $key ) ), 'marker expires' );
check_privacy( ! $db->all( "SELECT * FROM {$prefix}events WHERE conversation_id=?", array( $id ) ), 'events deleted' );
echo 'PASS privacy links, masking, access, settings, expiry, exact search, deletion and conversations';
