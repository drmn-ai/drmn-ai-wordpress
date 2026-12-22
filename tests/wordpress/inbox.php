<?php
/** Run only in a fresh, disposable WordPress Playground with the plugin mounted as doorman-ai. */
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
function verify_inbox( bool $ok, string $label ): void {
	if ( ! $ok ) {
		throw new RuntimeException( $label . ' ' . $GLOBALS['wpdb']->last_error );
	}
}
wp_set_current_user( 1 );
$plugin = Plugin::instance();
$db = $plugin->db();
$table = $db->prefix() . 'leads';
verify_inbox( ! get_option( Plugin::DB_VERSION_OPTION ) && ! get_option( VisitorRequests::OPTION ), 'fresh site only' );
// Simulate the 0.3.15 layout and an older lead already sent by email.
$db->run( "CREATE TABLE {$table} (
	id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, name VARCHAR(100) NOT NULL,
	email VARCHAR(200) NOT NULL, summary TEXT NOT NULL, page VARCHAR(500) NOT NULL DEFAULT '',
	channel VARCHAR(16) NOT NULL DEFAULT 'web', mailed TINYINT NOT NULL DEFAULT 0,
	created_at BIGINT NOT NULL, PRIMARY KEY (id), KEY created_at (created_at) )" );
$db->run( "INSERT INTO {$table} (name,email,summary,channel,mailed,created_at) VALUES ('Jo','jo@example.test','<script>unsafe</script>','voice',1,100)" );
update_option( Plugin::DB_VERSION_OPTION, '5' );
$legacy = new Privacy( $plugin );
verify_inbox( 'Jo' === ( $legacy->request( 'lead-1-0' )['name'] ?? '' ), 'legacy lead export before upgrade' );
verify_inbox( null === $legacy->request( 'lead-1-1' ), 'legacy lead rejects invalid revision' );
$index = new ReflectionMethod( Privacy::class, 'records' );
verify_inbox( 'lead-1-0' === ( $index->invoke( $legacy, 'leads', '', 1 )[0]['key'] ?? '' ), 'legacy lead is visible' );
$db->run( "ALTER TABLE {$table} ADD COLUMN inbox_version BIGINT NOT NULL DEFAULT 0" );
verify_inbox( 'Jo' === ( $legacy->request( 'lead-1-0' )['name'] ?? '' ), 'partial upgrade keeps lead accessible' );
$plugin->maybeInstall();
verify_inbox( '6' === get_option( Plugin::DB_VERSION_OPTION ), 'upgrade' );
$plugin->repairTables();
$inbox = new Inbox( $plugin );
$store = new VisitorRequests( $plugin );
$form = array( 'at' => gmdate( 'c', 101 ), 'name' => 'Visitor', 'contact' => 'jo@example.test', 'topic' => 'Callback', 'mailed' => '0' );
update_option( VisitorRequests::OPTION, array( $form, $form ), false );
$twins = $store->recent();
$first = VisitorRequests::token( $twins[0] );
verify_inbox( $first !== VisitorRequests::token( $twins[1] ) && $twins === $store->recent(), 'legacy duplicates have distinct stable identities' );
verify_inbox( $store->setResolved( $first, true ) && ! $store->setResolved( $first, true ), 'stale legacy action cannot resolve the other form' );
verify_inbox( empty( $store->recent()[1]['resolved_at'] ), 'second legacy form remains open' );
update_option( VisitorRequests::OPTION, array( $form ), false );
verify_inbox( array( 'open' => 2, 'unsent' => 1, 'resolved' => 0 ) === $inbox->counts(), 'old rows survive repeated upgrades' );
$open = $inbox->items( 'open', 1 );
verify_inbox( 2 === count( $open ) && 'Callback' === $open[0]['summary'] && 'Jo' === $open[1]['name'], 'combined queue order' );
verify_inbox( array( $open[0] ) === $inbox->items( 'unsent', 1 ), 'email filter' );
$_GET = array( 'view' => 'inbox' );
ob_start();
( new Admin( $plugin ) )->page();
$html = ob_get_clean();
verify_inbox( str_contains( $html, 'Mark resolved' ) && str_contains( $html, '&lt;script&gt;' ) && ! str_contains( $html, '<script>unsafe' ), 'escaped admin view' );
verify_inbox( str_contains( $html, wp_create_nonce( 'doorman_inbox_' . get_current_blog_id() . '_resolve_' . $open[1]['key'] ) ), 'form nonce bound to site, operation and record' );
add_filter( 'wp_die_handler', static fn() => static function () { throw new RuntimeException( 'denied' ); } );
add_filter( 'wp_redirect', static function ( $to ) {
	verify_inbox( str_contains( $to, 'view=inbox' ), 'return to inbox' );
	throw new RuntimeException( 'redirect' );
} );
add_filter( 'pre_wp_mail', static function () { throw new RuntimeException( 'unexpected email' ); } );
$post = static function ( string $key, string $op, bool $valid = true, string $method = 'POST' ) use ( $inbox ) {
	$_SERVER['REQUEST_METHOD'] = $method;
	$nonce = wp_create_nonce( 'doorman_inbox_' . get_current_blog_id() . '_' . $op . '_' . $key );
	$_POST = $_REQUEST = array( 'record' => $key, 'operation' => $op, '_wpnonce' => $valid ? $nonce : 'invalid' );
	try {
		$inbox->handle();
	} catch ( RuntimeException $e ) {
		return $e->getMessage();
	}
	throw new RuntimeException( 'handler did not exit' );
};
foreach ( $open as $row ) {
	$key = $row['key'];
	wp_set_current_user( 0 );
	verify_inbox( 'denied' === $post( $key, 'resolve' ), 'admin only' );
	wp_set_current_user( 1 );
	verify_inbox( 'denied' === $post( $key, 'resolve', false ), 'nonce' );
	verify_inbox( 'denied' === $post( $key, 'resolve', true, 'GET' ), 'post only' );
	verify_inbox( 'redirect' === $post( $key, 'resolve' ), 'resolve ' . $key );
	verify_inbox( 1 === $inbox->counts()['resolved'] && 1 === $inbox->counts()['open'], 'resolved count' );
	$resolved = $inbox->items( 'resolved', 1 )[0];
	verify_inbox( $resolved['contact'] === $row['contact'] && $resolved['mailed'] === $row['mailed'], 'contact and email status unchanged' );
	verify_inbox( 'redirect' === $post( $resolved['key'], 'reopen' ), 'reopen' );
	verify_inbox( 'denied' === $post( $key, 'resolve' ), 'stale version' );
}
verify_inbox( 2 === $inbox->counts()['open'] && 1 === $inbox->counts()['unsent'], 'reopened counts' );
for ( $i = 0; $i < 40; ++$i ) {
	$db->run( "INSERT INTO {$table} (name,email,summary,created_at) VALUES ('Test','test@example.test','Question',?)", array( 90 + $i ) );
}
$both = array_merge( $inbox->items( 'open', 1 ), $inbox->items( 'open', 2 ), $inbox->items( 'open', 3 ) );
verify_inbox( 42 === count( array_unique( array_column( $both, 'key' ) ) ), 'stable pagination and ties' );
$token = VisitorRequests::token( $store->recent()[0] );
verify_inbox( null !== $store->record( $token, true ) && 41 === $inbox->counts()['open'], 'removed requests disappear' );
echo 'PASS inbox upgrade, rendering, permissions, form and lead status, stale changes, pagination and deletion on WordPress ' . $GLOBALS['wp_version'];
