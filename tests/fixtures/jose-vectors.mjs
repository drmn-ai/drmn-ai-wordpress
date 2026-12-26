// Writes jose-vectors.json: signatures made with Node's own crypto, for JoseTest.php to check
// against the plugin's ES256 and PS384 verification. Run: node tests/fixtures/jose-vectors.mjs
import { generateKeyPairSync, sign } from 'node:crypto';
import { writeFileSync } from 'node:fs';

const b64u = ( buf ) => Buffer.from( buf ).toString( 'base64url' );
const vectors = [];
const add = ( name, alg, jwk, signed, signature, valid ) => vectors.push( { name, alg, jwk, signed, signature: b64u( signature ), valid } );

const ec = generateKeyPairSync( 'ec', { namedCurve: 'P-256' } );
const ecJwk = ec.publicKey.export( { format: 'jwk' } );
const ecOther = generateKeyPairSync( 'ec', { namedCurve: 'P-256' } ).publicKey.export( { format: 'jwk' } );
const msg = 'eyJhbGciOiJFUzI1NiJ9.eyJpc3MiOiJodHRwczovL2FnZW50LmV4YW1wbGUifQ';
const esSig = sign( 'sha256', Buffer.from( msg ), { key: ec.privateKey, dsaEncoding: 'ieee-p1363' } );
add( 'ES256 good signature', 'ES256', ecJwk, msg, esSig, true );
add( 'ES256 other message', 'ES256', ecJwk, msg + 'x', esSig, false );
add( 'ES256 other key', 'ES256', ecOther, msg, esSig, false );
const flipped = Buffer.from( esSig ); flipped[ 10 ] ^= 1;
add( 'ES256 changed signature', 'ES256', ecJwk, msg, flipped, false );
add( 'ES256 DER signature is refused', 'ES256', ecJwk, msg, sign( 'sha256', Buffer.from( msg ), ec.privateKey ), false );
add( 'ES256 with an RSA key', 'ES256', { kty: 'RSA', n: 'AQAB', e: 'AQAB' }, msg, esSig, false );
const ec384 = generateKeyPairSync( 'ec', { namedCurve: 'P-384' } ).publicKey.export( { format: 'jwk' } );
add( 'ES256 with a P-384 key', 'ES256', ec384, msg, esSig, false );

for ( const bits of [ 2048, 3072, 4096 ] ) {
	const rsa = generateKeyPairSync( 'rsa', { modulusLength: bits } );
	const jwk = rsa.publicKey.export( { format: 'jwk' } );
	const ps = sign( 'sha384', Buffer.from( msg ), { key: rsa.privateKey, padding: 6, saltLength: 48 } );
	add( `PS384 ${ bits }-bit good signature`, 'PS384', jwk, msg, ps, true );
	add( `PS384 ${ bits }-bit other message`, 'PS384', jwk, msg + 'x', ps, false );
	add( `PS384 ${ bits }-bit salt of 32 bytes`, 'PS384', jwk, msg, sign( 'sha384', Buffer.from( msg ), { key: rsa.privateKey, padding: 6, saltLength: 32 } ), false );
	add( `PS384 ${ bits }-bit PKCS#1 v1.5 signature`, 'PS384', jwk, msg, sign( 'sha384', Buffer.from( msg ), rsa.privateKey ), false );
	add( `PS384 ${ bits }-bit SHA-256 hash`, 'PS384', jwk, msg, sign( 'sha256', Buffer.from( msg ), { key: rsa.privateKey, padding: 6, saltLength: 48 } ), false );
}
// A modulus that isn't a whole number of bytes: 2049 bits, so the encoded message is one byte shorter.
const odd = generateKeyPairSync( 'rsa', { modulusLength: 2049 } );
add( 'PS384 2049-bit good signature', 'PS384', odd.publicKey.export( { format: 'jwk' } ), msg, sign( 'sha384', Buffer.from( msg ), { key: odd.privateKey, padding: 6, saltLength: 48 } ), true );
const small = generateKeyPairSync( 'rsa', { modulusLength: 1024 } );
add( 'PS384 1024-bit key is too short', 'PS384', small.publicKey.export( { format: 'jwk' } ), msg, sign( 'sha384', Buffer.from( msg ), { key: small.privateKey, padding: 6, saltLength: 48 } ), false );
add( 'PS384 with an EC key', 'PS384', ecJwk, msg, esSig, false );
add( 'Unknown algorithm', 'RS256', ecJwk, msg, esSig, false );

writeFileSync( new URL( './jose-vectors.json', import.meta.url ), JSON.stringify( vectors, null, '\t' ) + '\n' );
console.log( `${ vectors.length } vectors` );
