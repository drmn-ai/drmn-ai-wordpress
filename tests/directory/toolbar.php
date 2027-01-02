<?php
/** Check the actual WordPress toolbar hook on the disposable site. */
declare(strict_types=1);

use DoormanAi\WordPress\Admin;

require_once $argv[1] . '/wp-load.php';
require_once ABSPATH . WPINC . '/class-wp-admin-bar.php';
if ( ! defined( 'DOORMAN_DIRECTORY_QA' ) || ! DOORMAN_DIRECTORY_QA ) {
	throw new RuntimeException( 'Only use this test on the directory fixture' );
}
if ( false === has_action( 'admin_bar_menu', array( Admin::class, 'toolbar' ) ) ) {
	throw new RuntimeException( 'Toolbar missing from front-end requests' );
}
$check = static function ( int $id, bool $expected ): void {
	wp_set_current_user( $id );
	$bar = new WP_Admin_Bar();
	Admin::toolbar( $bar );
	if ( $expected !== (bool) $bar->get_node( 'drmn-ai' ) || $expected !== (bool) $bar->get_node( 'drmn-ai-chat' ) ) {
		throw new RuntimeException( 'Unexpected toolbar visibility' );
	}
};
$check( 0, false );
$check( 1, true );
$editor = wp_insert_user(
	array(
		'user_login' => 'toolbar-editor',
		'user_pass'  => wp_generate_password( 32 ),
		'role'       => 'editor',
	)
);
if ( is_wp_error( $editor ) ) {
	throw new RuntimeException( 'Could not create the test editor' );
}
try {
	$check( $editor, false );
} finally {
	wp_set_current_user( 1 );
	require_once ABSPATH . 'wp-admin/includes/user.php';
	wp_delete_user( $editor );
}
echo "PASS toolbar visibility for administrator, editor and signed-out visitor\n";
