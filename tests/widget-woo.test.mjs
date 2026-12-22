import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const source = readFileSync( new URL( '../assets/widget.js', import.meta.url ), 'utf8' );
const { JSDOM } = await import( 'jsdom' ).catch( () => ( {} ) );

test( 'WooCommerce adds once after a click and only follows the site cart contract', { skip: ! JSDOM }, async ( t ) => {
	const { window } = new JSDOM( '<!doctype html><body></body>', { url: 'https://shop.example/', runScripts: 'outside-only' } );
	t.after( () => window.close() );
	const rest = 'https://shop.example/wp-json/doorman-ai/v1/';
	const item = { product_id: 3, variation_id: 5, quantity: 2 };
	const action = { type: 'add_to_cart', label: 'Add <tea> to cart', ...item };
	const requests = [];
	window.DoormanAi = { rest, cart: true, chat: true, nonce: 'test', text: { error: 'Failed', send: 'Send' } };
	window.fetch = async ( url, init ) => {
		if ( url === rest + 'chat' ) return { json: async () => ( { reply: 'Try tea', actions: [ action, { ...action, quantity: 11 }, { ...action, product_id: '4bad' } ] } ) };
		requests.push( { url, init } );
		return requests.length === 1
			? { ok: false, json: async () => ( { code: 'cart_unavailable', url: 'https://other.example', message: 'Try again' } ) }
			: { ok: true, json: async () => ( { message: 'Added' } ) };
	};
	window.eval( source );
	const widget = window.document.querySelector( 'doorman-ai-widget' );
	const ask = () => widget.postMessages( [ { role: 'user', content: 'Tea' } ] );
	await ask();
	const root = widget.shadowRoot;
	assert.equal( root.querySelectorAll( '.cart' ).length, 1 );
	const button = root.querySelector( '.cart' );
	assert.equal( button.textContent, action.label );
	assert.equal( requests.length, 0 );
	button.click();
	button.click();
	await new Promise( setImmediate );
	assert.equal( requests.length, 1 );
	assert.equal( button.disabled, false );
	assert.equal( root.querySelector( '.actions a' ), null );
	assert.match( root.textContent, /Try again/ );
	button.click();
	await new Promise( setImmediate );
	assert.ok( button.disabled );
	assert.equal( requests.length, 2 );
	assert.equal( requests[1].url, rest + 'cart/add' );
	assert.equal( requests[1].init.headers['X-WP-Nonce'], 'test' );
	assert.deepEqual( JSON.parse( requests[1].init.body ), item );
	window.DoormanAi.cart = false;
	await ask();
	assert.equal( root.querySelectorAll( '.cart' ).length, 1 );
} );
