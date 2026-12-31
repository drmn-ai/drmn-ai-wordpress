<?php
/**
 * Run only in a disposable WordPress Playground with the plugin mounted as drmn-ai.
 * The WooCommerce stand-ins test detection only and never return customer data.
 */
declare(strict_types=1);

use DoormanAi\WordPress\Admin;
use DoormanAi\WordPress\Integrations;
use DoormanAi\WordPress\Plugin;

if ( ! defined( 'DOORMAN_INTEGRATIONS_TEST' ) ) {
	exit;
}
define( 'WP_ADMIN', true );
require_once '/wordpress/wp-load.php';
require_once ABSPATH . 'wp-admin/includes/admin.php';
wp_set_current_user( 1 );
add_filter( 'pre_http_request', static fn() => new WP_Error( 'offline' ) );
function verify_integration( bool $ok, string $name ): void {
	if ( ! $ok ) {
		throw new RuntimeException( 'FAILED ' . $name );
	}
}
$activate = activate_plugin( 'drmn-ai/drmn-ai.php' );
verify_integration( ! is_wp_error( $activate ), 'Plugin activation' );
$plugin = Plugin::instance();
$header = get_plugin_data( DOORMAN_AI_FILE, false, false );
verify_integration( 'drmn.ai' === $header['Name'] && 'drmn-ai' === $header['TextDomain'], 'Directory name and translation domain' );
foreach ( array( 'doorman-connected' => new \DoormanAi\WordPress\ConnectedAdmin( $plugin ), 'doorman-shopper' => new \DoormanAi\WordPress\Shopper( $plugin ) ) as $handle => $screen ) {
	$screen->assets( 'settings_page_doorman-ai' );
	verify_integration( 'drmn-ai' === ( wp_scripts()->registered[ $handle ]->textdomain ?? null ), 'Script translation domain for ' . $handle );
}
$settings = array(
	'voice_provider' => 'gemini',
	'voice_enabled' => true,
	'capabilities' => array(
		'woocommerce' => array( 'enabled' => true ),
		'woocommerce-orders' => array( 'enabled' => false ),
	),
);
add_option( Plugin::OPTION, array() );
update_option( Plugin::OPTION, $settings );
$before = get_option( Plugin::OPTION );
$_GET['page'] = 'doorman-ai';
$_GET['tab'] = 'integrations';
ob_start();
( new Admin( $plugin ) )->page();
$html = ob_get_clean();
verify_integration( str_contains( $html, 'nav-tab-active" data-tab="integrations"' ), 'Active integrations tab' );
$panel = explode( 'id="doorman-panel-integrations">', $html, 2 )[1] ?? '';
$panel = explode( 'id="doorman-panel-alerts">', $panel, 2 )[0];
foreach ( array( 'Needs WooCommerce', 'Shopify', 'Separate install', 'Planned', 'Book appointments in the chat (Google Calendar)', 'Google Gemini (Live)' ) as $label ) {
	verify_integration( str_contains( $panel, $label ), $label );
}
verify_integration( ! str_contains( $panel, '>gemini</th>' ), 'No provider ID in the inventory' );
verify_integration( get_option( Plugin::OPTION ) === $before, 'Rendering leaves settings unchanged' );
if ( ! class_exists( 'WooCommerce' ) && ! function_exists( 'wc_get_orders' ) ) {
	class WooCommerce {}
	function wc_get_orders() {
		throw new RuntimeException( 'Unexpected order lookup' );
	}
}
$commerce = Integrations::groups( $plugin )['Website & commerce'];
verify_integration( 'detected' === $commerce['WooCommerce'], 'Active WooCommerce' );
verify_integration( 'enabled' === $commerce['Products, stock, cart and guest orders'], 'Guest access' );
verify_integration( 'off' === $commerce['Personal agent orders'], 'Independent agent permissions' );
echo 'Passed WordPress ' . get_bloginfo( 'version' ) . ' plugin ' . DOORMAN_AI_VERSION . ': activation, Integrations tab, provider label, calendar, Shopify, planned, WooCommerce detection, separate permissions, unchanged settings.';
