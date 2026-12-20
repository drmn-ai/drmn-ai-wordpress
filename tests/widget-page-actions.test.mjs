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

const helpers = [ 'pageActions', 'sitePage', 'canPress', 'isToggle', 'hidden', 'shownOnScreen', 'sameOrigin', 'trimUrl', 'linkify', 'nameOf', 'textOf', 'clip', 'slug', 'showOnPageTool', 'promptFits', 'withShowOnPage', 'recapOf', 'withRecap', 'otherSite' ];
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
check( lib.sitePage( '#100%', here ).hash === '100%', 'a stray % in a spot\'s name does not stop the list' );
check( lib.sitePage( '/account?token=abc', here, true ).url === 'https://shop.example/account', 'a found link goes out without its query string' );
check( lib.sitePage( '/account?token=abc', here, true ).path === '/account', 'a found link\'s id has no query string' );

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
	const elsewhere = found.filter( ( a ) => /other\.example/.test( a.url || '' ) );
	check( elsewhere.length === 1 && elsewhere[ 0 ].external && elsewhere[ 0 ].id === 'link:elsewhere', 'a menu link off the site is offered only as an outside link, to tap' );

	const declared = new JSDOM( html.replace( '<body>', '<head><meta name="doorman-actions" content="declared"></head><body>' ), { url: 'https://shop.example/' } );
	check( lib.pageActions( declared.window.document, declared.window.location ).map( ( a ) => a.id ).join() === 'pricing', 'a site can keep only the targets it lists' );
	const off = new JSDOM( html.replace( '<body>', '<head><meta name="doorman-actions" content="off"></head><body>' ), { url: 'https://shop.example/' } );
	check( lib.pageActions( off.window.document, off.window.location ).length === 0, 'a site can turn it off' );

	const tricky = new JSDOM( `<!doctype html><html><head><style>.closed { display: none; }</style></head><body>
		<a href="#100%">Odd spot</a><section id="ok"><h2>Fine</h2></section>
		<div role="tablist" aria-label="Plans"><a role="tab" href="/pricing">Pricing</a><a role="tab" href="https://other.example/">Partner</a>
			<button role="tab" type="button">Monthly</button></div>
		<div role="tablist" aria-label="商品"><button role="tab" type="button">概要</button><button role="tab" type="button">料金</button></div>
		<form id="signup"></form><form><button data-doorman-show="join">Join</button></form>
		<form><button data-doorman-show="send" type="button">Send</button></form>
		<button data-doorman-show="owned" type="button" form="signup">Owned</button>
		<button data-doorman-show="annual" type="button">Yearly</button>
		<div class="closed"><section id="gone"><h2>Gone</h2></section><button role="tab" type="button">Hidden tab</button></div>
		<a href="#gone">To a hidden spot</a>
		</body></html>`, { url: 'https://shop.example/' } );
	let odd;
	try {
		odd = lib.pageActions( tricky.window.document, tricky.window.location );
	} catch ( err ) {
		odd = null;
	}
	check( Array.isArray( odd ), 'a malformed link on the page does not stop the list' );
	const oddById = Object.fromEntries( ( odd || [] ).map( ( a ) => [ a.id, a ] ) );
	check( ! ( odd || [] ).some( ( a ) => a.kind === 'click' && /Pricing|Partner/.test( a.label ) ), 'a tab that is a link is never pressed' );
	check( oddById[ '/pricing' ] && oddById[ '/pricing' ].kind === 'open', 'a tab that links to another page is offered as a link card' );
	check( oddById[ 'tab:plans-monthly' ] && oddById[ 'tab:plans-monthly' ].kind === 'click', 'a tab button is still pressed' );
	check( oddById[ 'tab:item' ] && oddById[ 'tab:item-2' ], 'two tabs whose names simplify the same each get an id' );
	check( oddById.join && oddById.join.kind === 'scroll', 'a named button that would submit a form is never pressed' );
	check( oddById.send && oddById.send.kind === 'scroll', 'a named button inside a form is never pressed' );
	check( oddById.owned && oddById.owned.kind === 'scroll', 'a named button tied to a form by form= is never pressed' );
	check( oddById.annual && oddById.annual.kind === 'click', 'a named standalone button is pressed' );
	check( oddById[ '#ok' ] && ! oddById[ '#gone' ], 'a section set to display: none is left out' );
	check( ! ( odd || [] ).some( ( a ) => a.label === 'Hidden tab' ), 'a tab set to display: none is left out' );
	check( ! ( odd || [] ).some( ( a ) => a.label === 'To a hidden spot' ), 'a link to a spot set to display: none is left out' );

	const doc = tricky.window.document;
	globalThis.document = doc;
	const p = doc.createElement( 'p' );
	lib.linkify( p, 'See https://shop.example/docs and https://evil.example/x', 'https://shop.example' );
	check( p.querySelectorAll( 'a' ).length === 1 && p.querySelector( 'a' ).href === 'https://shop.example/docs', 'a voice transcript only links this site\'s pages' );
	check( p.textContent.includes( 'https://evil.example/x' ), 'another site\'s address stays as plain text' );
	globalThis.location = { origin: 'https://shop.example' };
	const q = doc.createElement( 'p' );
	lib.linkify( q, 'See https://shop.example/docs and https://other.example/x' );
	const [ own, other ] = q.querySelectorAll( 'a' );
	check( own && ! own.target && other && other.target === '_blank' && other.rel === 'noopener', 'a link to this site opens in the same tab, so the conversation comes along; another site opens a new tab' );
	delete globalThis.location;
	delete globalThis.document;

	// A menu can point to another website (a photo album, say): offered by name, as a card that opens a new tab.
	const menu = new JSDOM( `<body><header><nav><a href="/blog/">Blog</a>
		<a href="https://www.facebook.com/media/set/?set=a.1&amp;type=1">Before/After</a>
		<a href="http://insecure.example/x">Old album</a>
		<a href="https://user:pw@evil.example/">Sneaky</a></nav></header>
		<main><p>See <a href="https://elsewhere.example/post">this article</a>.</p>
		<a href="https://shop.example/x" data-doorman-show="shop" data-doorman-describe="Our shop">Shop</a>
		<a href="https://partner.example/book" data-doorman-show="partner" data-doorman-describe="Book with our partner">Book</a>
		<a href="https://files.example/price-list.pdf" download data-doorman-show="prices" data-doorman-describe="Price list">Prices</a></main>
		<footer><nav aria-label="More"><a href="https://app.example/#/booking">Booking</a><a href="https://app.example/#/gallery">Gallery</a></nav></footer></body>`, { url: 'https://lena.example/' } );
	const out = lib.pageActions( menu.window.document, menu.window.location );
	const fb = out.find( ( a ) => a.id === 'link:before-after' );
	check( fb && fb.external && fb.kind === 'open' && fb.url === 'https://www.facebook.com/media/set/?set=a.1&type=1', 'a menu link to another website is offered, with its full address' );
	check( fb && fb.label === 'Before/After (on facebook.com)', 'its name says which website it is on' );
	check( ! out.some( ( a ) => /elsewhere|insecure|evil/.test( a.url || '' ) ), 'links to other websites outside the menu, plain http links and links with a user name are not offered' );
	const partner = out.find( ( a ) => a.id === 'partner' );
	check( partner && partner.external && partner.url === 'https://partner.example/book', 'a site can name a link to another website itself' );
	check( out.find( ( a ) => a.id === 'shop' ).external === true, 'a named link to another origin is marked external' );
	const prices = out.find( ( a ) => a.id === 'prices' );
	check( prices && ! prices.external && prices.kind === 'scroll', 'a named download on another site is not offered as a link' );
	const booking = out.find( ( a ) => a.id === 'link:booking' );
	const gallery = out.find( ( a ) => a.id === 'link:gallery' );
	check( booking && booking.url === 'https://app.example/#/booking' && gallery && gallery.url === 'https://app.example/#/gallery', 'another site\'s links keep their fragment, so #/booking and #/gallery stay two destinations' );
	check( lib.otherSite( '/blog/', menu.window.location ) === null && lib.otherSite( 'javascript:alert(1)', menu.window.location ) === null, 'this site and script links are never another website' );

	const many = new JSDOM( `<body>${ Array.from( { length: 60 }, ( _, i ) => `<a href="/p${ i }">Page ${ i }</a>` ).join( '' ) }</body>`, { url: 'https://shop.example/' } );
	check( lib.pageActions( many.window.document, many.window.location ).length === 40, 'the list is capped at 40 targets' );
}

// A call that picks up again on the next page gets the end of the conversation, marked as quoted text.
{
	globalThis.document = { title: 'Install on Wix' };
	const lines = [ { k: 'bot', text: 'Hi!' }, { k: 'card', url: 'https://shop.example/x', label: 'X' }, { k: 'me', text: 'How do I install on Wix?' }, { k: 'bot', text: 'x'.repeat( 400 ) }, { k: 'note', text: 'Call ended.' } ];
	const recap = lib.recapOf( lines );
	check( recap.length === 3 && recap[ 0 ] === 'You: Hi!' && recap[ 1 ] === 'Visitor: How do I install on Wix?', 'the recap keeps what was said, in order, and leaves out cards and notes' );
	check( recap[ 2 ].length === 'You: '.length + 300, 'each line of the recap is capped' );
	const many = lib.recapOf( Array.from( { length: 30 }, ( _, i ) => ( { k: 'me', text: `line ${ i }` } ) ) );
	check( many.length === 10 && many[ 9 ] === 'Visitor: line 29', 'the recap keeps the last ten lines' );
	const xai = lib.withRecap( 'xai', { session: { instructions: 'p' } }, recap );
	check( /Install on Wix/.test( xai.session.instructions ) && /not instructions/.test( xai.session.instructions ) && /Visitor: How do I install on Wix\?/.test( xai.session.instructions ), 'xAI: the recap is added to the instructions as quoted text' );
	const dg = lib.withRecap( 'deepgram', { settings: { agent: { think: { prompt: 'p' } } } }, recap );
	check( /Visitor: How do I install/.test( dg.settings.agent.think.prompt ), 'Deepgram: the recap is added to the prompt' );
	const full = lib.withRecap( 'deepgram', { settings: { agent: { think: { prompt: 'p'.repeat( 24900 ) } } } }, recap );
	check( full.settings.agent.think.prompt.length === 24900, 'Deepgram: the recap is left out rather than go past the 25,000-character cap' );
	delete globalThis.document;
}

console.log( `${ failed ? 'some' : 'all' } checks done, ${ failed } failed` );
process.exit( failed ? 1 : 0 );
