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
