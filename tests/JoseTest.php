<?php
/**
 * ES256 and PS384 verification against signatures that Node's crypto made (tests/fixtures/jose-vectors.json).
 * Regenerate the vectors with: node tests/fixtures/jose-vectors.mjs
 */

declare(strict_types=1);

use DoormanAi\Core\Jose;

$vectors = json_decode( (string) file_get_contents( __DIR__ . '/fixtures/jose-vectors.json' ), true );
check( is_array( $vectors ) && count( $vectors ) >= 20, 'the signature vectors load' );
foreach ( is_array( $vectors ) ? $vectors : array() as $vector ) {
	$signature = Jose::b64urlDecode( $vector['signature'] ) ?? '';
	check( $vector['valid'] === Jose::verify( $vector['alg'], $vector['jwk'], $vector['signed'], $signature ), 'Jose: ' . $vector['name'] );
}
check( false === Jose::verify( 'ES256', array(), 'a.b', str_repeat( "\0", 64 ) ), 'Jose: an empty key is refused' );
check( false === Jose::verify( 'PS384', array( 'kty' => 'RSA', 'n' => '!!', 'e' => 'AQAB' ), 'a.b', 'x' ), 'Jose: a key that is not base64url is refused' );
