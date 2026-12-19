// The invite bubble next to the chat button: node tests/widget-invite.test.mjs
// The settings checks read inviteSettings() out of the widget's source. The checks on a real page
// need jsdom (npm i jsdom); without it they are skipped.
import { readFileSync } from 'node:fs';

const source = readFileSync( new URL( '../assets/widget.js', import.meta.url ), 'utf8' );

function grab( re, name ) {
	const found = source.match( re );
	if ( ! found ) {
		console.error( `${ name } not found in assets/widget.js` );
		process.exit( 2 );
	}
	return found[ 0 ];
}
const constants = [ 'INVITE_MAX', 'INVITE_MAX_DELAY' ].map( ( n ) => grab( new RegExp( `\\tconst ${ n } = [^;]*;\\n` ), n ) ).join( '' );
const inviteSettings = new Function( `${ constants }${ grab( /\tfunction inviteSettings\([\s\S]*?\n\t\}\n/, 'inviteSettings()' ) }; return inviteSettings;` )();

let failed = 0;
function check( ok, name ) {
	failed += ok ? 0 : 1;
	console.log( `${ ok ? 'ok  ' : 'FAIL' } ${ name }` );
}

check( inviteSettings( undefined ) === null, 'no invite settings: no invite' );
check( inviteSettings( null ) === null, 'an invite set to null is off' );
check( inviteSettings( { text: '   ' } ) === null, 'an empty line is off' );
check( inviteSettings( { text: 42 } ) === null, 'a line that is not text is off' );
check( inviteSettings( { text: 'Hi\n  there' } ).text === 'Hi there', 'the line is tidied to one line' );
check( inviteSettings( { text: 'x'.repeat( 400 ) } ).text.length === 160, 'a long line is cut to 160 characters' );
check( inviteSettings( { text: 'Hi' } ).delay === 5, 'the delay is 5 seconds unless set' );
check( inviteSettings( { text: 'Hi', delay: 'soon' } ).delay === 5, 'a delay that is not a number is 5 seconds' );
check( inviteSettings( { text: 'Hi', delay: -3 } ).delay === 0, 'a negative delay is 0' );
check( inviteSettings( { text: 'Hi', delay: 999 } ).delay === 120, 'the delay is at most 120 seconds' );
check( inviteSettings( { text: '😀'.repeat( 200 ) } ).text === '😀'.repeat( 160 ), 'the cut counts characters, so emoji are kept whole' );
check( Array.from( inviteSettings( { text: 'a'.repeat( 159 ) + '😀!' } ).text ).pop() === '😀', 'an emoji at the cut is never split' );

let JSDOM = null;
try {
	( { JSDOM } = await import( 'jsdom' ) );
} catch ( e ) {
	console.log( 'skip the page checks: jsdom is not installed' );
}

const wait = ( ms ) => new Promise( ( resolve ) => setTimeout( resolve, ms ) );

// Loads the widget on a fresh page. seen: this visit already had the invite.
function page( invite, { seen = false, hash = '', position = 'bottom-right', rest = 'https://shop.example/wp-json/doorman-ai/v1/', storage = null } = {} ) {
	const dom = new JSDOM( '<!doctype html><html><body><p>Hello</p></body></html>', { url: `https://shop.example/${ hash }`, runScripts: 'outside-only', pretendToBeVisual: true } );
	const win = dom.window;
	if ( storage ) {
		for ( const [ k, v ] of Object.entries( storage ) ) {
			win.sessionStorage.setItem( k, v );
		}
	}
	if ( seen ) {
		win.sessionStorage.setItem( `doorman-ai-invite:${ rest }`, '1' );
	}
	win.DoormanAi = {
		rest,
		chat: true,
		voice: false,
		position,
		color: '#22304f',
		invite,
		text: { title: 'George', subtitle: 'AI doorman', greeting: 'Hi, I am George.', open: 'Open the assistant', close: 'Close', dismiss: 'Hide this message', input: 'Type your question', send: 'Send' },
	};
	win.eval( source );
	const host = win.document.querySelector( 'doorman-ai-widget' );
	const root = host.shadowRoot;
	return { win, host, root, bubble: root.querySelector( '.invite' ), launch: root.querySelector( '.launch' ), wrap: root.querySelector( '.wrap' ) };
}
const showing = ( p ) => p.bubble.classList.contains( 'on' );

if ( JSDOM ) {
	const a = page( { text: 'Looking for something? I can show you around.', delay: 0.05 } );
	check( ! showing( a ), 'the invite waits for its delay' );
	await wait( 120 );
	check( showing( a ), 'the invite shows after its delay' );
	check( a.bubble.querySelector( '.say' ).textContent === 'Looking for something? I can show you around.', 'the invite shows the site\'s line' );
	check( a.win.sessionStorage.getItem( 'doorman-ai-invite:https://shop.example/wp-json/doorman-ai/v1/' ) === '1', 'the visit is marked, so the next page does not show it again' );
	check( a.bubble.querySelector( '.nope' ).getAttribute( 'aria-label' ) === 'Hide this message', 'the close button says what it does' );
	a.bubble.querySelector( '.say' ).click();
	check( a.wrap.classList.contains( 'open' ), 'a tap on the invite opens the chat' );
	check( ! showing( a ), 'the invite goes away when the chat opens' );
	check( a.root.querySelector( '.log .bot' ).textContent === 'Hi, I am George.', 'the chat opens on the greeting' );

	const b = page( { text: 'Hi!', delay: 0.05 }, { seen: true } );
	await wait( 120 );
	check( ! showing( b ), 'a visit that already had the invite does not get it again' );

	const c = page( null );
	await wait( 60 );
	check( ! showing( c ), 'a site with the invite off shows none' );

	const d = page( { text: 'Hi!', delay: 0.1 } );
	d.launch.click();
	await wait( 160 );
	check( ! showing( d ), 'no invite once the visitor opened the chat themselves' );
	check( d.win.sessionStorage.getItem( 'doorman-ai-invite:https://shop.example/wp-json/doorman-ai/v1/' ) === '1', 'opening the chat counts as the visit\'s invite' );

	const e = page( { text: 'Hi!', delay: 0.05 } );
	await wait( 120 );
	e.bubble.querySelector( '.nope' ).click();
	check( ! showing( e ), 'the close button hides the invite' );
	check( ! e.wrap.classList.contains( 'open' ), 'the close button does not open the chat' );
	check( e.root.activeElement === e.launch, 'focus goes back to the chat button' );

	const f = page( { text: 'Hi!', delay: 0.05 }, { hash: '#doorman-chat' } );
	await wait( 120 );
	check( ! showing( f ), 'no invite when the page opened the chat from a #doorman-chat link' );

	const other = page( { text: 'Hi!', delay: 0.05 }, { rest: 'https://shop.example/blog/wp-json/doorman-ai/v1/', storage: { 'doorman-ai-invite:https://shop.example/wp-json/doorman-ai/v1/': '1' } } );
	await wait( 120 );
	check( showing( other ), 'another site on the same address still shows its own invite' );

	const g = page( { text: 'Hi!', delay: 0.05 }, { position: 'bottom-left' } );
	await wait( 120 );
	check( showing( g ) && g.host.classList.contains( 'bottom-left' ), 'the invite shows at the other corners too' );
}

const css = grab( /const css = `[\s\S]*?`;/, 'css' );
for ( const position of [ 'bottom-left', 'bottom-center', 'middle-right', 'middle-left' ] ) {
	check( css.includes( `:host(.${ position }) .invite {` ), `the invite has a place for ${ position }` );
}
check( css.includes( '.open .invite { display: none; }' ), 'the invite never shows over the open chat' );
check( /prefers-reduced-motion: no-preference\) \{[^\n]*\.invite\.on/.test( css ), 'the invite only fades in when motion is welcome' );

console.log( `${ failed } failed` );
process.exit( failed ? 1 : 0 );
