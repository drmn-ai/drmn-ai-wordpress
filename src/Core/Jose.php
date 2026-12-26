<?php
declare(strict_types=1);

namespace DoormanAi\Core;

defined( 'ABSPATH' ) || exit;

/**
 * JWT parsing and signature verification for the two algorithms the protocol requires:
 * ES256 and PS384. PHP's OpenSSL extension does the signature math. It has no RSA-PSS mode,
 * so PS384 recovers the encoded message with the public key and checks it as RFC 8017 says.
 */
final class Jose {

	public static function b64urlDecode( string $in ): ?string {
		if ( '' === $in || ! preg_match( '/^[A-Za-z0-9_-]+$/', $in ) ) {
			return null;
		}
		$out = base64_decode( strtr( $in, '-_', '+/' ), true );
		return false === $out ? null : $out;
	}

	public static function b64urlEncode( string $in ): string {
		return rtrim( strtr( base64_encode( $in ), '+/', '-_' ), '=' );
	}

	/**
	 * Splits a compact JWT without verifying it.
	 *
	 * @return array{header:array<string,mixed>,payload:array<string,mixed>,signed:string,signature:string}|null
	 */
	public static function parse( string $jwt ): ?array {
		if ( strlen( $jwt ) > 16384 ) {
			return null;
		}
		$parts = explode( '.', $jwt );
		if ( 3 !== count( $parts ) ) {
			return null;
		}
		$header    = self::jsonObject( self::b64urlDecode( $parts[0] ) );
		$payload   = self::jsonObject( self::b64urlDecode( $parts[1] ) );
		$signature = self::b64urlDecode( $parts[2] );
		if ( null === $header || null === $payload || null === $signature ) {
			return null;
		}
		return array(
			'header'    => $header,
			'payload'   => $payload,
			'signed'    => $parts[0] . '.' . $parts[1],
			'signature' => $signature,
		);
	}

	/** @return array<string,mixed>|null */
	private static function jsonObject( ?string $json ): ?array {
		if ( null === $json ) {
			return null;
		}
		$value = json_decode( $json, true );
		return ( is_array( $value ) && ( array() === $value || ! array_is_list( $value ) ) ) ? $value : null;
	}

	/**
	 * Verifies a signature with a public JWK. The algorithm must fit the key:
	 * ES256 needs an EC P-256 key, PS384 an RSA key of at least 2048 bits.
	 *
	 * @param array<string,mixed> $jwk
	 */
	public static function verify( string $alg, array $jwk, string $signed, string $signature ): bool {
		if ( ! function_exists( 'openssl_verify' ) ) {
			return false;
		}
		try {
			if ( 'ES256' === $alg ) {
				if ( ! self::isP256( $jwk ) || 64 !== strlen( $signature ) ) {
					return false;
				}
				$key = openssl_pkey_get_public( self::pem( self::ecSpki( $jwk ) ) );
				if ( false === $key ) {
					return false;
				}
				$der = self::der( 0x30, self::derInteger( substr( $signature, 0, 32 ) ) . self::derInteger( substr( $signature, 32 ) ) );
				return 1 === openssl_verify( $signed, $der, $key, OPENSSL_ALGO_SHA256 );
			}
			if ( 'PS384' === $alg ) {
				if ( 'RSA' !== ( $jwk['kty'] ?? null ) || ! is_string( $jwk['n'] ?? null ) || ! is_string( $jwk['e'] ?? null ) ) {
					return false;
				}
				$n = self::b64urlDecode( $jwk['n'] );
				$e = self::b64urlDecode( $jwk['e'] );
				if ( null === $n || null === $e ) {
					return false;
				}
				$n    = ltrim( $n, "\0" );
				$bits = self::bitLength( $n );
				if ( $bits < 2048 || strlen( $signature ) !== strlen( $n ) ) {
					return false;
				}
				$key = openssl_pkey_get_public( self::pem( self::rsaSpki( $n, $e ) ) );
				if ( false === $key ) {
					return false;
				}
				// s^e mod n, as a string as long as the modulus. OpenSSL refuses a signature not below n.
				$recovered = '';
				if ( ! openssl_public_decrypt( $signature, $recovered, $key, OPENSSL_NO_PADDING ) ) {
					return false;
				}
				return self::pssVerify( $signed, $recovered, $bits - 1 );
			}
		} catch ( \Throwable $e ) {
			return false;
		}
		return false;
	}

	/**
	 * EMSA-PSS-VERIFY from RFC 8017, section 9.1.2, with SHA-384, MGF1 with SHA-384, and a 48-byte salt.
	 *
	 * @param string $recovered The modulus-length result of s^e mod n.
	 * @param int    $em_bits   One less than the modulus's bit length.
	 */
	private static function pssVerify( string $message, string $recovered, int $em_bits ): bool {
		$h_len  = 48;
		$s_len  = 48;
		$em_len = intdiv( $em_bits + 7, 8 );
		// When the modulus is a whole number of bytes plus one bit, EM is one byte shorter than s^e.
		$extra = strlen( $recovered ) - $em_len;
		if ( $extra < 0 || ( $extra > 0 && '' !== trim( substr( $recovered, 0, $extra ), "\0" ) ) ) {
			return false;
		}
		$em = substr( $recovered, $extra );
		if ( $em_len < $h_len + $s_len + 2 || "\xbc" !== substr( $em, -1 ) ) {
			return false;
		}
		$masked = substr( $em, 0, $em_len - $h_len - 1 );
		$h      = substr( $em, $em_len - $h_len - 1, $h_len );
		$unused = 8 * $em_len - $em_bits;
		$top    = 0xff >> $unused;
		if ( 0 !== ( ord( $masked[0] ) & ~$top & 0xff ) ) {
			return false;
		}
		$db    = $masked ^ self::mgf1( $h, strlen( $masked ) );
		$db[0] = chr( ord( $db[0] ) & $top );
		$pad   = $em_len - $h_len - $s_len - 2;
		if ( str_repeat( "\0", $pad ) !== substr( $db, 0, $pad ) || "\x01" !== $db[ $pad ] ) {
			return false;
		}
		$salt = substr( $db, -$s_len );
		return hash_equals( $h, hash( 'sha384', str_repeat( "\0", 8 ) . hash( 'sha384', $message, true ) . $salt, true ) );
	}

	/** MGF1 with SHA-384 (RFC 8017, appendix B.2.1). */
	private static function mgf1( string $seed, int $length ): string {
		$out = '';
		for ( $counter = 0; strlen( $out ) < $length; $counter++ ) {
			$out .= hash( 'sha384', $seed . pack( 'N', $counter ), true );
		}
		return substr( $out, 0, $length );
	}

	/** Bits in an unsigned big-endian number with no leading zero bytes. */
	private static function bitLength( string $n ): int {
		if ( '' === $n ) {
			return 0;
		}
		$bits = 8 * strlen( $n );
		for ( $top = ord( $n[0] ); $top < 0x80; $top <<= 1 ) {
			--$bits;
		}
		return $bits;
	}

	/**
	 * SubjectPublicKeyInfo for an EC P-256 public key: the fixed algorithm header, then the
	 * uncompressed point 04 || x || y.
	 *
	 * @param array<string,mixed> $jwk
	 */
	private static function ecSpki( array $jwk ): string {
		$header = (string) hex2bin( '3059301306072a8648ce3d020106082a8648ce3d030107034200' );
		return $header . "\x04" . self::b64urlDecode( (string) $jwk['x'] ) . self::b64urlDecode( (string) $jwk['y'] );
	}

	/** SubjectPublicKeyInfo for an RSA public key (rsaEncryption, RFC 8017 appendix A.1.1). */
	private static function rsaSpki( string $n, string $e ): string {
		$algorithm = (string) hex2bin( '300d06092a864886f70d0101010500' );
		$key       = self::der( 0x30, self::derInteger( $n ) . self::derInteger( $e ) );
		return self::der( 0x30, $algorithm . self::der( 0x03, "\0" . $key ) );
	}

	/** A DER element: tag, definite length, contents. */
	private static function der( int $tag, string $contents ): string {
		$length = strlen( $contents );
		if ( $length < 0x80 ) {
			return chr( $tag ) . chr( $length ) . $contents;
		}
		$bytes = ltrim( pack( 'N', $length ), "\0" );
		return chr( $tag ) . chr( 0x80 | strlen( $bytes ) ) . $bytes . $contents;
	}

	/** A DER INTEGER for an unsigned big-endian number. */
	private static function derInteger( string $unsigned ): string {
		$value = ltrim( $unsigned, "\0" );
		if ( '' === $value || ord( $value[0] ) >= 0x80 ) {
			$value = "\0" . $value;
		}
		return self::der( 0x02, $value );
	}

	private static function pem( string $spki ): string {
		return "-----BEGIN PUBLIC KEY-----\n" . chunk_split( base64_encode( $spki ), 64, "\n" ) . "-----END PUBLIC KEY-----\n";
	}

	/** @param array<string,mixed> $jwk */
	public static function isP256( array $jwk ): bool {
		return 'EC' === ( $jwk['kty'] ?? null ) && 'P-256' === ( $jwk['crv'] ?? null )
			&& is_string( $jwk['x'] ?? null ) && is_string( $jwk['y'] ?? null )
			&& 32 === strlen( (string) self::b64urlDecode( $jwk['x'] ) )
			&& 32 === strlen( (string) self::b64urlDecode( $jwk['y'] ) );
	}

	/**
	 * @param array<string,mixed> $jwk
	 * @return array<string,string>
	 */
	private static function publicEc( array $jwk ): array {
		return array(
			'kty' => 'EC',
			'crv' => 'P-256',
			'x'   => (string) $jwk['x'],
			'y'   => (string) $jwk['y'],
		);
	}

	/**
	 * RFC 7638 thumbprint of an EC P-256 key.
	 *
	 * @param array<string,mixed> $jwk
	 */
	public static function thumbprint( array $jwk ): string {
		$canonical = '{"crv":"P-256","kty":"EC","x":"' . $jwk['x'] . '","y":"' . $jwk['y'] . '"}';
		return self::b64urlEncode( hash( 'sha256', $canonical, true ) );
	}

	/** True if a JWK carries private key members. */
	public static function hasPrivateMembers( array $jwk ): bool {
		foreach ( array( 'd', 'p', 'q', 'dp', 'dq', 'qi', 'k' ) as $member ) {
			if ( array_key_exists( $member, $jwk ) ) {
				return true;
			}
		}
		return false;
	}
}
