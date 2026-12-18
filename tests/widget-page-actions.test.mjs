// Showing things on the page while the doorman talks: node tests/widget-page-actions.test.mjs
// The widget has no build step and no exports, so this reads the helpers out of its source.
// The checks on reading a real page need jsdom (npm i jsdom); without it they are skipped.
import { readFileSync } from 'node:fs';

const source = readFileSync( new URL( '../assets/widget.js', import.meta.url ), 'utf8' );

function extract( name ) {
	const found = source.match( new RegExp( `\\tfunction ${ name }\\([\\s\\S]*?\\n\\t\\}\\n` ) );
	if ( ! found ) {
		console.error( `${ name }() not found in assets/widget.js` );
		process.exit( 2 );
	}
	return found[ 0 ];
}

function constant( name ) {
	const found = source.match( new RegExp( `\\tconst ${ name } = [\\s\\S]*?;\\n` ) );
	if ( ! found ) {
		console.error( `${ name } not found in assets/widget.js` );
		process.exit( 2 );
	}
	return found[ 0 ];
}

const helpers = [ 'pageActions', 'sitePage', 'isToggle', 'hidden', 'nameOf', 'textOf', 'clip', 'slug', 'showOnPageTool', 'withShowOnPage' ];
const lib = new Function( `${ [ 'MAX_ACTIONS', 'MAX_LABEL', 'SHOW_NOTE' ].map( constant ).join( '\n' ) }\n${ helpers.map( extract ).join( '\n' ) }\nreturn { ${ helpers.join( ', ' ) } };` )();

let failed = 0;
function check( ok, name ) {
	failed += ok ? 0 : 1;
	console.log( `${ ok ? 'ok  ' : 'FAIL' } ${ name }` );
}

const here = new URL( 'https://shop.example/' );
check( lib.sitePage( '/docs/wix', here ).url === 'https://shop.example/docs/wix', 'a link to another page of the site is kept' );
check( lib.sitePage( '/docs/', here ).path === '/docs', 'a trailing slash is left off the id' );
check( lib.sitePage( '#early', here ).hash === 'early', 'a link to a spot on this page is a scroll' );
check( lib.sitePage( 'https://other.example/', here ) === null, 'a link to another site is never offered' );
check( lib.sitePage( 'javascript:alert(1)', here ) === null, 'a script link is never offered' );
check( lib.sitePage( 'mailto:a@shop.example', here ) === null, 'a mail link is never offered' );
check( lib.sitePage( '/', here ) === null, 'a link back to this same page is left out' );

check( lib.slug( 'Sample businesses: Boutique hotel' ) === 'sample-businesses-boutique-hotel', 'a tab id is a short slug of its name' );
check( lib.clip( '  a\n  b ' ) === 'a b', 'labels are tidied' );

const list = [ { id: '#plugins', label: 'Plugins' }, { id: '/docs/wix', label: 'Install on Wix' } ];
const tool = lib.showOnPageTool( list );
check( tool.name === 'show_on_page' && tool.type === 'function', 'the tool is a function named show_on_page' );
check( tool.parameters.properties.target.enum.join() === '#plugins,/docs/wix', 'the doorman can only pick a target from the page\'s list' );
check( /\/docs\/wix: Install on Wix/.test( tool.description ), 'each target is described to the doorman' );
check( /never read a web address aloud/i.test( tool.description ), 'the doorman is told not to read addresses aloud' );

const names = ( fns ) => fns.map( ( f ) => f.name ).join();
const xai = lib.withShowOnPage( 'xai', { session: { instructions: 'p', tools: [ { name: 'search_site' } ] } }, list );
check( names( xai.session.tools ) === 'search_site,show_on_page', 'xAI: show_on_page is added after the server\'s tools' );
check( names( lib.withShowOnPage( 'xai', xai, list ).session.tools ) === 'search_site,show_on_page', 'xAI: it is never added twice' );
check( xai.session.instructions.startsWith( 'p\n\n' ) && /show_on_page/.test( xai.session.instructions ), 'xAI: the voice is told how to use it' );
check( xai.session.instructions.split( 'show_on_page tool' ).length === 2, 'xAI: the note is never added twice' );
const dg = lib.withShowOnPage( 'deepgram', { settings: { agent: { think: { prompt: 'p', functions: [ { name: 'search_site' } ] } } } }, list );
check( names( dg.settings.agent.think.functions ) === 'search_site,show_on_page', 'Deepgram: show_on_page is added to the functions' );
check( dg.settings.agent.think.functions[ 1 ].type === undefined, 'Deepgram: the function has no OpenAI type field' );
const full = 'x'.repeat( 24990 );
const dgFull = lib.withShowOnPage( 'deepgram', { settings: { agent: { think: { prompt: full, functions: [] } } } }, list );
check( dgFull.settings.agent.think.prompt === full, 'Deepgram: a prompt near its cap is left as it is' );
check( lib.withShowOnPage( 'xai', { session: { tools: [] } }, [] ).session.tools.length === 0, 'a page with nothing to show adds no tool' );

let JSDOM = null;
try {
	( { JSDOM } = await import( 'jsdom' ) );
} catch ( err ) {
	console.log( 'skip reading a page: jsdom is not installed' );
}
if ( JSDOM ) {
	const html = `<!doctype html><html><body>
		<nav><a href="/docs">Docs</a><a href="/docs/wix">Wix</a><a href="/docs/wix/">Install on Wix</a>
		<a href="https://other.example/x">Elsewhere</a><a href="#early">Get early access</a><a href="/about"><img alt="About us"></a>
		<div hidden><a href="/docs/ai-install">AI install</a></div></nav>
		<section id="agents"><h2>Built for people, and for their agents.</h2></section>
		<section id="secret" hidden><h2>Hidden</h2></section>
		<section id="early"><h2>Early access</h2>
			<form><button type="submit" aria-pressed="false">Join</button></form></section>
		<div class="tabs" role="group" aria-label="Sample businesses">
			<button class="tab" type="button" aria-pressed="true">Corner bakery</button>
			<button class="tab" type="button" aria-pressed="false">Boutique hotel</button></div>
		<div id="pricing" data-doorman-show="pricing" data-doorman-describe="Plans and prices">x</div>
		</body></html>`;
	const dom = new JSDOM( html, { url: 'https://shop.example/' } );
	const found = lib.pageActions( dom.window.document, dom.window.location );
	const byId = Object.fromEntries( found.map( ( a ) => [ a.id, a ] ) );
	check( byId.pricing && byId.pricing.label === 'Plans and prices', 'a target the site lists itself comes first, with its own words' );
	check( found[ 0 ].id === 'pricing', 'the site\'s own targets lead the list' );
	check( byId[ '#agents' ] && byId[ '#agents' ].kind === 'scroll', 'a section with a heading is a scroll target' );
	check( ! byId[ '#secret' ], 'a hidden section is left out' );
	check( byId[ '#early' ] && byId[ '#early' ].label === 'Early access', 'a section is named by its heading' );
	check( byId[ 'tab:sample-businesses-boutique-hotel' ] && byId[ 'tab:sample-businesses-boutique-hotel' ].kind === 'click', 'a toggle in a labelled group is a tab to switch' );
	check( ! found.some( ( a ) => a.label === 'Join' ), 'a form\'s button is never pressed' );
	check( byId[ '/docs/wix' ] && byId[ '/docs/wix' ].url === 'https://shop.example/docs/wix', 'a link to another page opens it' );
	check( found.filter( ( a ) => a.id === '/docs/wix' ).length === 1, 'the same page linked twice is offered once' );
	check( byId[ '/docs/ai-install' ], 'a link in a closed menu is still offered' );
	check( byId[ '/about' ] && byId[ '/about' ].label === 'About us', 'a picture link is named by its alt text' );
	check( ! found.some( ( a ) => /other\.example/.test( a.url || '' ) ), 'links off the site are never offered' );

	const declared = new JSDOM( html.replace( '<body>', '<head><meta name="doorman-actions" content="declared"></head><body>' ), { url: 'https://shop.example/' } );
	check( lib.pageActions( declared.window.document, declared.window.location ).map( ( a ) => a.id ).join() === 'pricing', 'a site can keep only the targets it lists' );
	const off = new JSDOM( html.replace( '<body>', '<head><meta name="doorman-actions" content="off"></head><body>' ), { url: 'https://shop.example/' } );
	check( lib.pageActions( off.window.document, off.window.location ).length === 0, 'a site can turn it off' );

	const many = new JSDOM( `<body>${ Array.from( { length: 60 }, ( _, i ) => `<a href="/p${ i }">Page ${ i }</a>` ).join( '' ) }</body>`, { url: 'https://shop.example/' } );
	check( lib.pageActions( many.window.document, many.window.location ).length === 40, 'the list is capped at 40 targets' );
}

console.log( `${ failed ? 'some' : 'all' } checks done, ${ failed } failed` );
process.exit( failed ? 1 : 0 );
