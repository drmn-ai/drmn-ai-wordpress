<?php
/** Simulate a host missing OpenSSL verification, using an existing public interoperability fixture. */
declare(strict_types=1);

use DoormanAi\Core\Jose;
use DoormanAi\WordPress\Admin;
use DoormanAi\WordPress\Plugin;

require $argv[1] . '/wp-load.php';
$fixture = json_decode( file_get_contents( __DIR__ . '/../fixtures/jose-vectors.json' ), true, 512, JSON_THROW_ON_ERROR )[0];
if ( function_exists( 'openssl_verify' ) || ! $fixture['valid'] ||
	Jose::verify( $fixture['alg'], $fixture['jwk'], $fixture['signed'], Jose::b64urlDecode( $fixture['signature'] ) ) ) {
	throw new RuntimeException( 'Missing verification support must fail closed' );
}
add_filter( 'pre_http_request', static fn() => new WP_Error( 'offline' ) );
$admin = new Admin( Plugin::instance() );
$status = new ReflectionMethod( Admin::class, 'status' );
if ( ! in_array( 'OpenSSL', array_column( $status->invoke( $admin ), 1 ), true ) ) {
	throw new RuntimeException( 'Missing OpenSSL warning' );
}
echo "PASS unavailable OpenSSL and administrator notice\n";
