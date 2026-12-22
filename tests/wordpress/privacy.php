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
	$r->set_body( wp_json_encode( $body ) );
	return $r;
};
add_filter( 'doorman_ai_voice_ready', '__return_true' );
$version = Privacy::noticeVersion( Privacy::settings() );
foreach ( array( array(), array( 'notice_ack' => true ), array( 'notice_ack' => 'stale' ) ) as $body ) {
	check_privacy( 409 === $rest->chat( $request( $body ) )->get_status(), 'chat needs current agreement' );
	check_privacy( 409 === $rest->voiceSession( $request( $body ) )->get_status(), 'voice needs current agreement' );
}
// With agreement, normal empty-message validation runs without contacting a provider.
check_privacy( 400 === $rest->chat( $request( array( 'notice_ack' => $version ) ) )->get_status(), 'accepted current notice' );
check_privacy( 'ok' === $submit( 'settings', $save + array( 'notice' => 'Updated notice' ) ), 'update notice' );
check_privacy( 409 === $rest->voiceSession( $request( array( 'notice_ack' => $version ) ) )->get_status(), 'reject outdated notice' );
remove_filter( 'doorman_ai_voice_ready', '__return_true' );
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
$id = 'cnv_12345678901234567890';
$db->run( "INSERT INTO {$prefix}conversations(id,owner_key,client_id,client_name,version,context,created_at,updated_at) VALUES (?,'owner','test','Test','1','{}',10,10)", array( $id ) );
$db->run( "INSERT INTO {$prefix}events(conversation_id,event_id,type,body,created_at) VALUES (?,'ev','message','{}',10)", array( $id ) );
check_privacy( 'denied' === $submit( $id, $delete ), 'active conversation protected' );
$db->run( "UPDATE {$prefix}conversations SET closed=1 WHERE id=?", array( $id ) );
check_privacy( 'ok' === $submit( $id, $delete ), 'delete closed' );
check_privacy( ! $db->all( "SELECT * FROM {$prefix}events WHERE conversation_id=?", array( $id ) ), 'events deleted' );
echo 'PASS privacy links, masking, access, settings, expiry, exact search, deletion and conversations';
