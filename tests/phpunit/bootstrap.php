<?php
/**
 * WordPress stand-ins for the settings tests. The plugin's own suite does not load this file.
 */

declare(strict_types=1);

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__, 2 ) . '/' );
}

$GLOBALS['doorman_test_options']  = array();
$GLOBALS['doorman_test_deleted']  = array();
$GLOBALS['doorman_test_transients'] = array();
$GLOBALS['doorman_test_mail']       = array();

if ( ! function_exists( 'get_option' ) ) {
	function get_option( string $option, $default = false ) {
		return array_key_exists( $option, $GLOBALS['doorman_test_options'] ) ? $GLOBALS['doorman_test_options'][ $option ] : $default;
	}
}

if ( ! function_exists( 'delete_transient' ) ) {
	function delete_transient( string $key ): bool {
		$GLOBALS['doorman_test_deleted'][] = $key;
		unset( $GLOBALS['doorman_test_transients'][ $key ] );
		return true;
	}
}

if ( ! function_exists( 'did_action' ) ) {
	/** Always refreshed, so one test's saved settings do not leak into the next. */
	function did_action( string $hook ): int {
		return 1;
	}
}

if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $value ): string {
		$value = preg_replace( '/[\r\n\t ]+/', ' ', strip_tags( (string) $value ) );
		return trim( (string) $value );
	}
}

if ( ! function_exists( 'sanitize_textarea_field' ) ) {
	function sanitize_textarea_field( $value ): string {
		return trim( strip_tags( (string) $value ) );
	}
}

if ( ! function_exists( 'sanitize_email' ) ) {
	function sanitize_email( $email ): string {
		$email = trim( (string) $email );
		return filter_var( $email, FILTER_VALIDATE_EMAIL ) ? $email : '';
	}
}

if ( ! function_exists( 'sanitize_hex_color' ) ) {
	function sanitize_hex_color( $color ) {
		$color = trim( (string) $color );
		return preg_match( '/^#([A-Fa-f0-9]{3}){1,2}$/', $color ) ? $color : '';
	}
}

if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $key ): string {
		$key = strtolower( (string) $key );
		return (string) preg_replace( '/[^a-z0-9_\-]/', '', $key );
	}
}

if ( ! function_exists( 'esc_url_raw' ) ) {
	function esc_url_raw( $url, $protocols = null ): string {
		$url = trim( (string) $url );
		if ( '' === $url ) {
			return '';
		}
		$parts = parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}
		$allowed = is_array( $protocols ) ? $protocols : array( 'http', 'https' );
		if ( ! in_array( strtolower( (string) $parts['scheme'] ), $allowed, true ) ) {
			return '';
		}
		return $url;
	}
}

if ( ! function_exists( 'esc_url' ) ) {
	function esc_url( $url ): string {
		return esc_url_raw( $url, array( 'http', 'https' ) );
	}
}

if ( ! function_exists( 'untrailingslashit' ) ) {
	function untrailingslashit( $value ): string {
		return rtrim( (string) $value, '/\\' );
	}
}

if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( $value ) {
		return is_string( $value ) ? stripslashes( $value ) : $value;
	}
}

if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $data, int $options = 0, int $depth = 512 ) {
		$json = json_encode( $data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | $options, $depth );
		return false === $json ? false : $json;
	}
}

if ( ! function_exists( 'add_query_arg' ) ) {
	function add_query_arg( $key, $value = false, $url = '' ): string {
		if ( is_array( $key ) ) {
			$params = $key;
			$url    = (string) $value;
		} else {
			$params = array( $key => $value );
			$url    = (string) $url;
		}
		$parts = explode( '?', $url, 2 );
		$base  = $parts[0];
		$query = array();
		if ( isset( $parts[1] ) ) {
			parse_str( $parts[1], $query );
		}
		foreach ( $params as $name => $param ) {
			$query[ $name ] = $param;
		}
		return $base . '?' . http_build_query( $query );
	}
}

if ( ! function_exists( '__' ) ) {
	function __( string $text, string $domain = 'default' ): string {
		return $text;
	}
}

if ( ! function_exists( 'wp_kses' ) ) {
	function wp_kses( $content, $allowed_html, $allowed_protocols = array() ): string {
		return (string) $content;
	}
}

if ( ! function_exists( 'esc_textarea' ) ) {
	function esc_textarea( $text ): string {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_html' ) ) {
	function esc_html( $text ): string {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_attr' ) ) {
	function esc_attr( $text ): string {
		return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
	}
}

if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( string $text, string $domain = 'default' ): string {
		return esc_html( $text );
	}
}

if ( ! function_exists( 'esc_attr__' ) ) {
	function esc_attr__( string $text, string $domain = 'default' ): string {
		return esc_attr( $text );
	}
}

if ( ! function_exists( 'esc_html_e' ) ) {
	function esc_html_e( string $text, string $domain = 'default' ): void {
		echo esc_html( $text );
	}
}

if ( ! function_exists( 'selected' ) ) {
	function selected( $selected, $current = true, bool $echo = true ): string {
		$result = (string) $selected === (string) $current ? ' selected="selected"' : '';
		if ( $echo ) {
			echo $result;
		}
		return $result;
	}
}

if ( ! function_exists( 'checked' ) ) {
	function checked( $checked, $current = true, bool $echo = true ): string {
		$result = (string) $checked === (string) $current ? ' checked="checked"' : '';
		if ( $echo ) {
			echo $result;
		}
		return $result;
	}
}

if ( ! function_exists( 'settings_fields' ) ) {
	function settings_fields( string $group ): void {
		echo '<input type="hidden" name="option_page" value="' . esc_attr( $group ) . '">';
	}
}

if ( ! function_exists( 'submit_button' ) ) {
	function submit_button(): void {
		echo '<button type="submit">Save Changes</button>';
	}
}

if ( ! function_exists( 'add_action' ) ) {
	function add_action( ...$args ): void {}
}

if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( ...$args ): void {}
}

if ( ! function_exists( 'do_action' ) ) {
	function do_action( ...$args ): void {}
}

if ( ! function_exists( 'wp_timezone_string' ) ) {
	function wp_timezone_string(): string {
		return 'America/Los_Angeles';
	}
}

if ( ! function_exists( 'wp_timezone' ) ) {
	function wp_timezone(): DateTimeZone {
		return new DateTimeZone( wp_timezone_string() );
	}
}

foreach ( array( 'MINUTE_IN_SECONDS' => 60, 'HOUR_IN_SECONDS' => 3600, 'DAY_IN_SECONDS' => 86400 ) as $doorman_const => $doorman_value ) {
	if ( ! defined( $doorman_const ) ) {
		define( $doorman_const, $doorman_value );
	}
}

/** Thrown by the redirect and wp_die stand-ins, in place of the exit that follows them in WordPress. */
final class DoormanTestStop extends RuntimeException {
	public function __construct( public string $kind, public string $target = '', public int $status = 0 ) {
		parent::__construct( $kind . ' ' . $target );
	}
}

if ( ! function_exists( 'get_transient' ) ) {
	function get_transient( string $key ) {
		return $GLOBALS['doorman_test_transients'][ $key ] ?? false;
	}
}

if ( ! function_exists( 'set_transient' ) ) {
	function set_transient( string $key, $value, int $ttl = 0 ): bool {
		$GLOBALS['doorman_test_transients'][ $key ] = $value;
		return true;
	}
}

if ( ! function_exists( 'update_option' ) ) {
	function update_option( string $option, $value, $autoload = null ): bool {
		$GLOBALS['doorman_test_options'][ $option ] = $value;
		return true;
	}
}

if ( ! function_exists( 'delete_option' ) ) {
	function delete_option( string $option ): bool {
		unset( $GLOBALS['doorman_test_options'][ $option ] );
		return true;
	}
}

if ( ! function_exists( 'wp_mail' ) ) {
	function wp_mail( $to, $subject, $message, $headers = '' ): bool {
		$GLOBALS['doorman_test_mail'][] = array( 'to' => $to, 'subject' => $subject, 'message' => $message );
		return true;
	}
}

if ( ! function_exists( 'wp_salt' ) ) {
	function wp_salt( string $scheme = 'auth' ): string {
		return 'test-salt';
	}
}

if ( ! function_exists( 'home_url' ) ) {
	function home_url( string $path = '' ): string {
		return 'https://shop.example' . $path;
	}
}

if ( ! function_exists( 'admin_url' ) ) {
	function admin_url( string $path = '' ): string {
		return 'https://shop.example/wp-admin/' . $path;
	}
}

if ( ! function_exists( 'wp_nonce_url' ) ) {
	function wp_nonce_url( string $url, $action = -1, string $name = '_wpnonce' ): string {
		return $url . ( str_contains( $url, '?' ) ? '&' : '?' ) . $name . '=test-nonce';
	}
}

if ( ! function_exists( 'wp_create_nonce' ) ) {
	function wp_create_nonce( $action = -1 ): string {
		return 'test-nonce';
	}
}

if ( ! function_exists( 'human_time_diff' ) ) {
	function human_time_diff( int $from, int $to = 0 ): string {
		return max( 1, (int) round( ( ( $to ?: time() ) - $from ) / 3600 ) ) . ' hours';
	}
}

if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( string $url, int $component = -1 ) {
		return parse_url( $url, $component );
	}
}

if ( ! function_exists( 'get_bloginfo' ) ) {
	function get_bloginfo( string $show = '' ): string {
		return 'name' === $show ? 'Test Shop' : '';
	}
}

if ( ! function_exists( 'wp_specialchars_decode' ) ) {
	function wp_specialchars_decode( string $text, $quote = ENT_NOQUOTES ): string {
		return htmlspecialchars_decode( $text, ENT_QUOTES );
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ): bool {
		return false;
	}
}

if ( ! function_exists( 'current_user_can' ) ) {
	function current_user_can( $capability, ...$args ): bool {
		return ! empty( $GLOBALS['doorman_test_caps'][ $capability ] );
	}
}

if ( ! function_exists( 'check_admin_referer' ) ) {
	function check_admin_referer( string $action ): bool {
		if ( ( $GLOBALS['doorman_test_nonce'] ?? '' ) !== $action ) {
			throw new DoormanTestStop( 'die', 'nonce', 403 );
		}
		return true;
	}
}

if ( ! function_exists( 'get_current_user_id' ) ) {
	function get_current_user_id(): int {
		return 1;
	}
}

if ( ! function_exists( 'wp_generate_password' ) ) {
	function wp_generate_password( int $length = 12, bool $special = true ): string {
		return str_repeat( 's', $length );
	}
}

if ( ! function_exists( 'wp_die' ) ) {
	function wp_die( $message = '', $title = '', $args = array() ): void {
		throw new DoormanTestStop( 'die', (string) $message, (int) ( $args['response'] ?? 500 ) );
	}
}

if ( ! function_exists( 'wp_redirect' ) ) {
	function wp_redirect( string $location, int $status = 302 ): bool {
		throw new DoormanTestStop( 'redirect', $location );
	}
}

if ( ! function_exists( 'wp_safe_redirect' ) ) {
	function wp_safe_redirect( string $location, int $status = 302 ): bool {
		throw new DoormanTestStop( 'redirect', $location );
	}
}

if ( ! function_exists( 'esc_html__' ) ) {
	function esc_html__( string $text, string $domain = 'default' ): string {
		return $text;
	}
}

/** The options table, for the booking lock. Only the three statements the lock sends are understood. */
final class DoormanTestWpdb {
	public string $options = 'wp_options';
	public string $prefix  = 'wp_';
	/** @var array<string,string> */
	public array $rows = array();

	public function prepare( string $sql, ...$args ): string {
		$args = isset( $args[0] ) && is_array( $args[0] ) ? $args[0] : $args;
		return vsprintf( str_replace( '%s', "'%s'", $sql ), array_map( 'addslashes', array_map( 'strval', $args ) ) );
	}

	public function query( string $sql ) {
		if ( preg_match( "/^INSERT IGNORE INTO \S+ \(option_name, option_value, autoload\) VALUES \('([^']*)', '([^']*)'/", $sql, $m ) ) {
			if ( isset( $this->rows[ $m[1] ] ) ) {
				return 0;
			}
			$this->rows[ $m[1] ] = $m[2];
			return 1;
		}
		if ( preg_match( "/^UPDATE \S+ SET option_value = '([^']*)' WHERE option_name = '([^']*)' AND option_value = '([^']*)'/", $sql, $m ) ) {
			if ( ( $this->rows[ $m[2] ] ?? null ) !== $m[3] ) {
				return 0;
			}
			$this->rows[ $m[2] ] = $m[1];
			return 1;
		}
		if ( preg_match( "/^DELETE FROM \S+ WHERE option_name = '([^']*)'/", $sql, $m ) ) {
			$had = isset( $this->rows[ $m[1] ] );
			unset( $this->rows[ $m[1] ] );
			return $had ? 1 : 0;
		}
		return false;
	}

	public function get_var( string $sql ) {
		return preg_match( "/WHERE option_name = '([^']*)'/", $sql, $m ) ? ( $this->rows[ $m[1] ] ?? null ) : null;
	}
}

if ( ! isset( $GLOBALS['wpdb'] ) ) {
	$GLOBALS['wpdb'] = new DoormanTestWpdb();
}

require dirname( __DIR__, 2 ) . '/src/autoload.php';

if ( ! function_exists( 'is_email' ) ) {
	function is_email( $email ) {
		return false !== filter_var( (string) $email, FILTER_VALIDATE_EMAIL ) ? (string) $email : false;
	}
}

if ( ! class_exists( 'WP_REST_Request' ) ) {
	/** Only what the plugin's own routes read. */
	class WP_REST_Request {
		/** @param array<string,mixed> $params @param array<string,string> $headers */
		public function __construct( public array $params = array(), public array $headers = array() ) {}

		public function get_param( string $key ) {
			return $this->params[ $key ] ?? null;
		}

		public function get_header( string $key ): ?string {
			return $this->headers[ strtolower( $key ) ] ?? null;
		}
	}
}

if ( ! class_exists( 'WP_REST_Response' ) ) {
	class WP_REST_Response {
		/** @var array<string,string> */
		public array $headers = array();

		public function __construct( public $data = null, public int $status = 200 ) {}

		public function header( string $key, string $value ): void {
			$this->headers[ $key ] = $value;
		}

		public function get_status(): int {
			return $this->status;
		}

		public function get_data() {
			return $this->data;
		}
	}
}
