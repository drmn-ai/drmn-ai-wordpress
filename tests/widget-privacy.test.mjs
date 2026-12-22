import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';

const source = readFileSync( new URL( '../assets/widget.js', import.meta.url ), 'utf8' );
const { JSDOM } = await import( 'jsdom' ).catch( () => ( {} ) );

test( 'agreement blocks deep links, chat, and voice until the visitor agrees', { skip: ! JSDOM }, async ( t ) => {
	const { window } = new JSDOM( '<!doctype html><body><a href="#doorman-chat=Hello">Ask</a></body>', {
		url: 'https://shop.example/#doorman-chat=Hello', runScripts: 'outside-only', pretendToBeVisual: true,
	} );
	t.after( () => window.close() );
	let calls = 0;
	window.fetch = async ( url, init ) => {
		assert.equal( JSON.parse( init.body ).notice_ack, 'current-notice' );
		calls++;
		return { json: async () => ( { reply: 'Hello!' } ) };
	};
	window.DoormanAi = {
		rest: 'https://shop.example/wp-json/doorman-ai/v1/', chat: true, voice: true, requireAck: true, noticeVersion: 'current-notice',
		privacyNotice: 'Test <b>notice</b>', text: { greeting: 'Hi', input: 'Type', send: 'Send' },
	};
	window.eval( source );
	const widget = window.document.querySelector( 'doorman-ai-widget' );
	const root = widget.shadowRoot;
	assert.equal( root.querySelector( '.privacy p' ).textContent, 'Test <b>notice</b>' );
	assert.equal( root.querySelector( '.privacy b' ), null );
	assert.equal( root.querySelector( 'form' ).inert, true );
	const link = window.document.querySelector( 'a' );
	link.click();
	assert.equal( root.querySelector( 'textarea' ).value, 'Hello' );
	await widget.send();
	await widget.postMessages( [ { role: 'user', content: 'Hello' } ] );
	await widget.startCall();
	widget.resumeCall( [] );
	assert.ok( ! widget.call );
	assert.equal( calls, 0 );
	root.querySelector( '.privacy button' ).click();
	assert.equal( root.querySelector( 'form' ).inert, false );
	assert.equal( calls, 0 );
	link.click();
	await new Promise( setImmediate );
	assert.equal( calls, 1 );
	link.click();
	assert.equal( calls, 1 );
} );

test( 'changed notice preserves both drafts, displays all 300 code points and gates WordPress forms and call leads', { skip: ! JSDOM }, async ( t ) => {
	const { window } = new JSDOM( '<!doctype html><body></body>', {
		url: 'https://shop.example/', runScripts: 'outside-only', pretendToBeVisual: true,
	} );
	t.after( () => window.close() );
	const notice = '🌊'.repeat( 299 ) + '!';
	const version = 'b'.repeat( 64 );
	const requests = [];
	window.fetch = async ( url, init ) => {
		const body = JSON.parse( init.body );
		requests.push( { url, body } );
		if ( body.notice_ack !== version ) {
			return { status: 409, ok: false, json: async () => ( { error: 'notice_required', notice, notice_version: version } ) };
		}
		return { status: 200, ok: true, json: async () => ( { ok: true, saved: true, delivered: false, message: 'Saved' } ) };
	};
	window.DoormanAi = {
		rest: '/wp-json/doorman-ai/v1/', chat: true, voice: true, leadCapture: true,
		text: { greeting: 'Hi', input: 'Type', send: 'Send', saved: 'Saved' },
	};
	window.eval( source );
	const widget = window.document.querySelector( 'doorman-ai-widget' );
	const root = widget.shadowRoot;
	widget.input.value = 'First question';
	widget.send();
	widget.input.value = 'Second draft';
	await new Promise( setImmediate );
	assert.equal( root.querySelector( '.privacy p' ).textContent, notice );
	assert.equal( widget.input.value, 'First question\nSecond draft' );
	assert.equal( widget.history.length, 0 );
	assert.equal( ( await widget.submitLead( {} ) ).saved, false );
	root.querySelector( '.privacy button' ).click();
	assert.equal( requests.length, 1 );
	assert.equal( ( await widget.submitLead( { name: 'Jo' } ) ).saved, true );
	assert.equal( requests[1].body.name, 'capture_lead' );
	assert.equal( requests[1].body.notice_ack, version );
	assert.ok( requests[1].url.endsWith( '/tool' ) );
	const box = window.document.createElement( 'div' );
	const inputs = { name: { value: 'Jo' }, contact: { value: 'jo@example.test' } };
	const button = {};
	widget.noticeAck = 'stale';
	await widget.sendRequest( box, inputs, button, {} );
	assert.equal( button.disabled, false );
	assert.ok( root.querySelector( '.privacy button' ) );
	root.querySelector( '.privacy button' ).click();
	await widget.sendRequest( box, inputs, button, {} );
	assert.equal( requests.at( -1 ).body.notice_ack, version );
	assert.equal( requests.at( -1 ).body.contact, 'jo@example.test' );
	widget.noticeAck = 'stale';
	const first = 'x'.repeat( 1999 );
	const second = '🌊'.repeat( 1000 );
	widget.input.value = first;
	widget.send();
	widget.input.value = second;
	await new Promise( setImmediate );
	assert.equal( widget.input.value, first );
	root.querySelector( '.privacy button' ).click();
	const swap = root.querySelector( 'button.draft' );
	swap.click();
	assert.equal( widget.input.value, second );
	swap.click();
	assert.equal( widget.input.value, first );
	const count = requests.length;
	widget.send();
	await new Promise( setImmediate );
	assert.equal( requests.length, count + 1 );
	assert.equal( requests.at( -1 ).body.messages.at( -1 ).content, first );
	swap.click();
	assert.equal( widget.input.value, second );
	assert.equal( root.querySelector( 'button.draft' ), null );
	assert.equal( requests.length, count + 1 );
} );
