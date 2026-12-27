// Checks the request form and booking button the chat widget draws: node tests/widget-request-form.test.mjs
// The widget has no build step and no exports, so this reads the methods out of its source and runs them
// against a tiny stand-in for the DOM.
import { readFileSync } from 'node:fs';

const source = readFileSync( new URL( '../assets/widget.js', import.meta.url ), 'utf8' );
const method = ( head ) => {
	const at = source.indexOf( `\t\t${ head }` );
	const end = source.indexOf( '\n\t\t}\n', at );
	if ( at < 0 || end < 0 ) {
		console.error( `${ head } not found in assets/widget.js` );
		process.exit( 2 );
	}
	return source.slice( at, end + 4 );
};
const fn = ( name ) => {
	const found = source.match( new RegExp( `\\tfunction ${ name }\\([^)]*\\) \\{\\n[\\s\\S]*?\\n\\t\\}\\n` ) );
	if ( ! found ) {
		console.error( `${ name }() not found in assets/widget.js` );
		process.exit( 2 );
	}
	return found[ 0 ];
};

class El {
	constructor( tag ) { this.tagName = tag.toUpperCase(); this.children = []; this.attrs = {}; this.listeners = {}; this.value = ''; this.textContent = ''; this.className = ''; this.parent = null; }
	appendChild( c ) { c.parent = this; this.children.push( c ); return c; }
	append( ...cs ) { cs.forEach( ( c ) => this.appendChild( c ) ); }
	remove() { if ( this.parent ) { this.parent.children = this.parent.children.filter( ( c ) => c !== this ); this.parent = null; } }
	setAttribute( k, v ) { this.attrs[ k ] = v; }
	addEventListener( type, f ) { this.listeners[ type ] = f; }
	focus() { focused = this; }
	click() { return this.listeners.click && this.listeners.click(); }
	all() { return [ this, ...this.children.flatMap( ( c ) => ( c.all ? c.all() : [] ) ) ]; }
}
let focused = null;
const document = { createElement: ( tag ) => new El( tag ), createTextNode: ( text ) => ( { text } ) };
let posted = null;
let answer = { ok: true, status: 200, body: { ok: true, message: 'Thanks, passed on.' } };
const fetch = async ( url, opts ) => { posted = { url, body: JSON.parse( opts.body ) }; return { ok: answer.ok, json: async () => answer.body }; };
const t = { book: 'Pick a time', formSend: 'Send request', formCancel: 'Not now', formMissing: 'Name and contact, please.', sent: 'Request sent.', error: 'Oops' };

const make = ( cfg ) => new Function( 'document', 'fetch', 'cfg', 't', `
	${ fn( 'safeHttps' ) }
	return class {
		constructor() { this.log = document.createElement( 'div' ); this.history = []; this.openForm = null; }
		add( kind, text ) { const el = document.createElement( 'div' ); el.className = kind; el.textContent = text; this.log.appendChild( el ); return el; }
		${ method( 'bookingButton() {' ) }
		${ method( 'requestForm( prefill ) {' ) }
		${ method( 'needsAgreement( res, data ) {' ) }
		${ method( 'async sendRequest( box, inputs, button, err ) {' ) }
	};
` )( document, fetch, cfg, t );

let failed = 0;
let count = 0;
const check = ( ok, name ) => { count++; failed += ok ? 0 : 1; console.log( `${ ok ? 'ok  ' : 'FAIL' } ${ name }` ); };

const W = make( { rest: '/wp-json/doorman-ai/v1/', booking: 'https://calendar.app.google/abc123', requestHint: 'what the consultation is for' } );
let w = new W();
w.bookingButton();
const link = w.log.all().find( ( e ) => e.tagName === 'A' );
check( link && link.href === 'https://calendar.app.google/abc123' && link.target === '_blank' && link.rel === 'noopener' && link.textContent === 'Pick a time', 'the booking button opens the calendar in a new tab' );

const Bad = make( { rest: '/', booking: 'javascript:alert(1)' } );
w = new Bad();
w.bookingButton();
check( w.log.children.length === 0, 'a booking address that is not https draws nothing' );

w = new W();
w.requestForm( { name: 'Ana', contact: '', topic: 'Wardrobe review', when: 42, notes: '' } );
const box = w.log.children[ 0 ];
const inputs = box.all().filter( ( e ) => e.tagName === 'INPUT' || e.tagName === 'TEXTAREA' );
check( inputs.length === 5, 'the form has five fields' );
check( inputs[ 0 ].value === 'Ana' && inputs[ 2 ].value === 'Wardrobe review' && inputs[ 3 ].value === '', 'it is filled in from the chat, and a non-text value is left empty' );
check( inputs[ 2 ].placeholder === 'what the consultation is for', 'the owner\'s hint shows in the topic box' );
check( focused === inputs[ 1 ], 'focus goes to the first missing detail' );

const buttons = box.all().filter( ( e ) => e.tagName === 'BUTTON' );
const send = buttons.find( ( b ) => b.textContent === 'Send request' );
posted = null;
await send.click();
check( posted === null && box.all().find( ( e ) => e.className === 'err' ).textContent === 'Name and contact, please.', 'nothing is sent without a way to reply' );

inputs[ 1 ].value = ' ana@example.com ';
await send.click();
check( posted && posted.url === '/wp-json/doorman-ai/v1/request' && posted.body.contact === 'ana@example.com' && posted.body.name === 'Ana', 'Send request posts the fields, trimmed' );
check( ! w.log.children.includes( box ) && w.log.children.some( ( e ) => e.textContent === 'Thanks, passed on.' ), 'the form gives way to the server\'s thanks' );
check( w.history.length === 1 && w.history[ 0 ].role === 'assistant', 'the conversation learns the request went' );

w = new W();
w.requestForm( {} );
const box2 = w.log.children[ 0 ];
const in2 = box2.all().filter( ( e ) => e.tagName === 'INPUT' || e.tagName === 'TEXTAREA' );
in2[ 0 ].value = 'Bo';
in2[ 1 ].value = '+1 408 555 0100';
answer = { ok: false, body: { message: 'Too many today.' } };
const send2 = box2.all().find( ( e ) => e.tagName === 'BUTTON' && e.textContent === 'Send request' );
await send2.click();
check( w.log.children.includes( box2 ) && box2.all().find( ( e ) => e.className === 'err' ).textContent === 'Too many today.' && ! send2.disabled, 'a refusal keeps the form and shows why' );

w.requestForm( { name: 'Again' } );
check( w.log.children.length === 1, 'a new form replaces an open one' );
const cancel = w.log.children[ 0 ].all().find( ( e ) => e.tagName === 'BUTTON' && e.textContent === 'Not now' );
cancel.click();
check( w.log.children.length === 0 && w.openForm === null, 'Not now closes the form' );

console.log( `${ count } checks, ${ failed } failed` );
process.exit( failed ? 1 : 0 );
