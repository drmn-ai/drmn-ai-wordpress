// The Play buttons next to the voice lists in Settings → Doorman.ai: node tests/settings-play.test.mjs
// Runs the settings script from src/WordPress/Admin.php against a small stand-in page, with the
// provider's answer and the browser's audio player faked.
import { readFileSync } from 'node:fs';

const php = readFileSync( new URL( '../src/WordPress/Admin.php', import.meta.url ), 'utf8' );
const found = php.match( /echo <<<'JS'\n([\s\S]*?)\nJS;/ );
if ( ! found ) {
	console.error( 'settings script not found in src/WordPress/Admin.php' );
	process.exit( 2 );
}
const script = found[ 1 ];

let failed = 0;
function check( ok, name ) {
	failed += ok ? 0 : 1;
	console.log( `${ ok ? 'ok  ' : 'FAIL' } ${ name }` );
}

function element( tag, props = {} ) {
	const listeners = {};
	const classes = new Set( ( props.className || '' ).split( ' ' ).filter( Boolean ) );
	const el = {
		tagName: tag,
		textContent: '',
		hidden: false,
		disabled: false,
		value: '',
		attrs: {},
		children: [],
		parent: null,
		...props,
		classList: {
			add: ( c ) => classes.add( c ),
			remove: ( c ) => classes.delete( c ),
			toggle: ( c, on ) => ( ( on === undefined ? ! classes.has( c ) : on ) ? classes.add( c ) : classes.delete( c ) ),
			contains: ( c ) => classes.has( c ),
		},
		addEventListener: ( type, fn ) => { ( listeners[ type ] ||= [] ).push( fn ); },
		fire: async ( type ) => { for ( const fn of listeners[ type ] || [] ) { await fn( {} ); } },
		getAttribute( name ) { return this.attrs[ name ] ?? null; },
		setAttribute( name, value ) { this.attrs[ name ] = String( value ); },
		closest( sel ) { let n = this; while ( n ) { if ( sel === 'tr' && n.tagName === 'tr' ) { return n; } n = n.parent; } return null; },
		querySelector( sel ) { return this.find( sel )[ 0 ] || null; },
		find( sel ) {
			const out = [];
			const walk = ( n ) => n.children.forEach( ( c ) => { if ( matches( c, sel ) ) { out.push( c ); } walk( c ); } );
			walk( this );
			return out;
		},
		append( ...kids ) { kids.forEach( ( k ) => { k.parent = this; this.children.push( k ); } ); return this; },
	};
	return el;
}
function matches( el, sel ) {
	if ( sel === 'select' ) { return el.tagName === 'select'; }
	if ( sel.startsWith( '.' ) ) { return el.classList.contains( sel.slice( 1 ) ); }
	return false;
}

function page( voice, provider ) {
	const select = element( 'select', { value: voice } );
	const button = element( 'button', { className: 'button doorman-play', attrs: { 'data-provider': provider } } );
	const status = element( 'span', { className: 'doorman-play-status' } );
	const custom = element( 'input', { className: 'doorman-custom', value: 'my-own-voice' } );
	const hidden = element( 'input', { className: 'doorman-preset-value' } );
	const row = element( 'tr', { className: 'doorman-preset' } ).append( element( 'td' ).append( select, hidden, custom, button, status ) );
	return { row, select, button, status };
}

function harness( rows ) {
	const sent = [];
	const players = [];
	const sockets = [];
	const waiting = [];
	const root = element( 'html' );
	const voiceProvider = element( 'select', { value: 'deepgram' } );
	const doc = {
		documentElement: root,
		getElementById: ( id ) => ( id === 'fd-voice_provider' ? voiceProvider : null ),
		querySelector: () => null,
		querySelectorAll: ( sel ) => {
			if ( sel === '.doorman-play' ) { return rows.map( ( r ) => r.button ); }
			if ( sel === '.doorman-preset select' ) { return rows.map( ( r ) => r.select ); }
			return [];
		},
	};
	class FakeAudio {
		constructor( src ) { this.src = src; this.paused = true; this.listeners = {}; players.push( this ); }
		addEventListener( type, fn ) { ( this.listeners[ type ] ||= [] ).push( fn ); }
		play() { this.paused = false; return FakeAudio.fails ? Promise.reject( new Error( 'NotAllowed' ) ) : Promise.resolve(); }
		pause() { this.paused = true; }
		end() { ( this.listeners.ended || [] ).forEach( ( fn ) => fn() ); }
	}
	class FakeWebSocket {
		constructor( url, protocols ) { this.url = url; this.protocols = protocols; this.messages = []; this.listeners = {}; sockets.push( this ); }
		addEventListener( type, fn ) { this.listeners[type] = fn; }
		close() { this.closed = true; }
		send( value ) { this.messages.push( JSON.parse( value ) ); }
		message( data ) { this.listeners.message( { data: JSON.stringify( data ) } ); }
	}
	class FakeForm { constructor() { this.fields = {}; } append( k, v ) { this.fields[ k ] = v; } }
	class FakeAbort { constructor() { this.signal = { aborted: false }; } abort() { this.signal.aborted = true; } }
	// Each request waits until the test answers it, so a late answer can be tried.
	const fetch = ( url, init ) => new Promise( ( resolve, reject ) => {
		const request = { url, fields: init.body.fields, signal: init.signal };
		sent.push( request );
		waiting.push( { request, answer: ( answer ) => ( request.signal && request.signal.aborted ? reject( new Error( 'AbortError' ) ) : resolve( { json: async () => answer } ) ) } );
	} );
	const catalog = {
		custom: '__custom__',
		chat: { xai: { baseUrl: 'https://api.x.ai/v1' } },
		think: {},
		preview: { url: '/wp-admin/admin-ajax.php', action: 'doorman_ai_voice_preview', nonce: 'n1', loading: 'Getting a sample…', playing: 'Playing', stop: 'Stop', play: 'Play', failed: 'Couldn\'t play this voice.', blocked: 'The browser blocked playback. Click Play again.' },
	};
	const location = { hash: '', search: '', pathname: '/wp-admin/options-general.php' };
	const win = { doormanAiCatalog: catalog, fetch, AbortController: FakeAbort, WebSocket: FakeWebSocket };
	new Function( 'window', 'document', 'doormanAiCatalog', 'fetch', 'FormData', 'Audio', 'location', 'history', 'URLSearchParams', 'AbortController', script )(
		win, doc, catalog, fetch, FakeForm, FakeAudio, location, {}, URLSearchParams, FakeAbort
	);
	const settle = () => new Promise( ( r ) => setTimeout( r, 0 ) );
	return {
		sent, players, sockets, voiceProvider, FakeAudio,
		async answer( i, answer ) { waiting[ i ].answer( answer ); await settle(); },
		settle,
	};
}

async function run( { answer, playFails = false, voice = 'flux-jordan-en', provider = 'deepgram' } ) {
	const row = page( voice, provider );
	const h = harness( [ row ] );
	h.FakeAudio.fails = playFails;
	await row.button.fire( 'click' );
	await h.answer( 0, answer );
	return { ...row, sent: h.sent, players: h.players };
}

{
	const r = await run( { answer: { success: true, data: { audio: 'UklGRg==', type: 'audio/wav' } } } );
	check( r.sent.length === 1 && r.sent[ 0 ].fields.provider === 'deepgram' && r.sent[ 0 ].fields.voice === 'flux-jordan-en' && r.sent[ 0 ].fields._ajax_nonce === 'n1', 'Play asks for the chosen voice with the nonce' );
	check( r.players.length === 1 && r.players[ 0 ].src === 'data:audio/wav;base64,UklGRg==', 'the sample plays from the answer' );
	check( r.button.textContent === 'Stop' && r.status.textContent === 'Playing: flux-jordan-en', 'the button turns into Stop while it plays' );
	r.players[ 0 ].end();
	check( r.button.textContent === 'Play' && r.status.textContent === '', 'the button goes back to Play when the sample ends' );
}
{
	const r = await run( { answer: { success: true, data: { url: 'https://static.deepgram.com/examples/Aura-2-zeus.wav' } }, voice: 'aura-2-zeus-en' } );
	check( r.players[ 0 ].src === 'https://static.deepgram.com/examples/Aura-2-zeus.wav', 'a published Deepgram recording plays from its address' );
	await r.button.fire( 'click' );
	check( r.players[ 0 ].paused && r.button.textContent === 'Play' && r.sent.length === 1, 'pressing Stop stops it without asking again' );
}
{
	const r = await run( { answer: { success: false, data: { message: 'Save an OpenAI key first.' } }, provider: 'openai', voice: 'marin' } );
	check( r.status.textContent === 'Save an OpenAI key first.' && r.status.classList.contains( 'is-error' ) && r.players.length === 0, 'the reason is shown when there is no sample' );
	check( ! r.button.disabled, 'the button works again after an error' );
}
{
	const r = await run( { answer: { success: true, data: { audio: 'AA==', type: 'audio/mpeg' } }, playFails: true } );
	check( r.status.textContent === 'The browser blocked playback. Click Play again.' && r.button.textContent === 'Play', 'a blocked autoplay says to click again' );
}
{
	const r = await run( { answer: { success: true, data: { audio: 'AA==', type: 'audio/mpeg' } }, voice: '__custom__' } );
	check( r.sent[ 0 ].fields.voice === 'my-own-voice', 'a Custom voice plays the typed id' );
}

{
	const jordan = page( 'flux-jordan-en', 'deepgram' );
	const h = harness( [ jordan ] );
	await jordan.button.fire( 'click' );
	jordan.select.value = 'flux-cole-en';
	await jordan.select.fire( 'change' );
	await h.answer( 0, { success: true, data: { audio: 'AA==', type: 'audio/mpeg' } } );
	check( h.players.length === 0 && ! jordan.button.disabled && jordan.status.textContent === '', 'a sample asked for before the voice changed never plays' );
	check( h.sent[ 0 ].signal.aborted, 'the request for the old voice is cancelled' );
	await jordan.button.fire( 'click' );
	await h.answer( 1, { success: true, data: { audio: 'AQ==', type: 'audio/mpeg' } } );
	check( h.sent[ 1 ].fields.voice === 'flux-cole-en' && h.players.length === 1 && h.players[ 0 ].src.endsWith( 'AQ==' ), 'Play then plays the newly chosen voice' );
}
{
	const deepgram = page( 'flux-jordan-en', 'deepgram' );
	const openai = page( 'marin', 'openai' );
	const h = harness( [ deepgram, openai ] );
	await deepgram.button.fire( 'click' );
	await openai.button.fire( 'click' );
	await h.answer( 1, { success: true, data: { audio: 'Ag==', type: 'audio/mpeg' } } );
	await h.answer( 0, { success: true, data: { audio: 'AA==', type: 'audio/mpeg' } } );
	check( h.players.length === 1 && h.players[ 0 ].src.endsWith( 'Ag==' ), 'pressing another Play drops the first request, so only one sample plays' );
	check( ! deepgram.button.disabled && deepgram.status.textContent === '', 'the first Play button is ready again' );
	await h.voiceProvider.fire( 'change' );
	check( h.players[ 0 ].paused && openai.button.textContent === 'Play', 'changing the voice provider stops the sample' );
}
{
	const a = page( 'flux-jordan-en', 'deepgram' );
	const b = page( 'Kore', 'gemini' );
	const h = harness( [ a, b ] );
	await a.button.fire( 'click' );
	await h.answer( 0, { success: true, data: { audio: 'AA==', type: 'audio/mpeg' } } );
	await b.button.fire( 'click' );
	check( h.players[ 0 ].paused && a.button.textContent === 'Play', 'starting another sample stops the one playing' );
}

const grant = { success: true, data: { realtime: { token: 'ek_d34db33f0123', model: 'gpt-realtime-2.1-mini', text: 'The fixed sample.' } } };
{
	const openai = page( 'marin', 'openai' );
	const h = harness( [ openai ] );
	await openai.button.fire( 'click' );
	await h.answer( 0, grant );
	const ws = h.sockets[0];
	check( ws.url === 'wss://api.openai.com/v1/realtime?model=gpt-realtime-2.1-mini' && ws.protocols.join( ',' ) === 'realtime,openai-insecure-api-key.ek_d34db33f0123', 'OpenAI sample starts the fixed endpoint using only the ephemeral credential' );
	ws.message( { type: 'session.created' } );
	ws.message( { type: 'session.created' } );
	const request = ws.messages[0];
	check( ws.messages.length === 1 && request.type === 'response.create' && request.response.conversation === 'none' && request.response.tool_choice === 'none' && request.response.input[0].content[0].text === 'The fixed sample.', 'OpenAI sample sends one fixed text request with no tools' );
	ws.message( { type: 'response.created', response: { id: 'sample' } } );
	ws.message( { type: 'response.output_audio.delta', response_id: 'different', delta: 'AQI=' } );
	ws.message( { type: 'response.output_audio.delta', response_id: 'sample', delta: 'AAAAAA==' } );
	ws.message( { type: 'response.done', response: { id: 'sample', status: 'completed' } } );
	await h.settle();
	const wave = Buffer.from( h.players[0].src.split( ',' )[1], 'base64' );
	check( ws.closed && wave.toString( 'ascii', 0, 4 ) === 'RIFF' && wave.readUInt32LE( 24 ) === 24000 && wave.readUInt32LE( 40 ) === 4 && wave.subarray( 44 ).equals( Buffer.alloc( 4 ) ), 'OpenAI plays only its complete matching 24 kHz WAV and closes the socket' );
}
{
	const openai = page( 'marin', 'openai' );
	const h = harness( [ openai ] );
	await openai.button.fire( 'click' );
	await h.answer( 0, grant );
	const ws = h.sockets[0];
	ws.message( { type: 'session.created' } );
	await h.voiceProvider.fire( 'change' );
	ws.message( { type: 'response.created', response: { id: 'sample' } } );
	ws.message( { type: 'response.output_audio.delta', response_id: 'sample', delta: 'AAAAAA==' } );
	ws.message( { type: 'response.done', response: { id: 'sample', status: 'completed' } } );
	await h.settle();
	check( ws.closed && h.players.length === 0 && openai.button.textContent === 'Play' && ! openai.button.disabled, 'switching providers cancels a pending OpenAI sample and ignores late audio' );
}
{
	const openai = page( 'marin', 'openai' );
	const h = harness( [ openai ] );
	await openai.button.fire( 'click' );
	await h.answer( 0, grant );
	const ws = h.sockets[0];
	ws.message( { type: 'session.created' } );
	ws.message( { type: 'response.created', response: { id: 'sample' } } );
	ws.message( { type: 'response.output_audio.delta', response_id: 'sample', delta: 'AAAAAA==' } );
	ws.message( { type: 'response.done', response: { id: 'sample', status: 'incomplete' } } );
	await h.settle();
	check( ws.closed && h.players.length === 0 && openai.status.classList.contains( 'is-error' ), 'OpenAI partial output is not played and exposes a safe error' );
	check( openai.button.textContent === 'Play' && ! openai.button.disabled, 'a failed OpenAI sample restores Play' );
	await openai.button.fire( 'click' );
	await h.answer( 1, grant );
	const retry = h.sockets[1];
	retry.message( { type: 'session.created' } );
	retry.message( { type: 'response.created', response: { id: 'retry' } } );
	retry.message( { type: 'response.output_audio.delta', response_id: 'retry', delta: 'AAAAAA==' } );
	retry.message( { type: 'response.done', response: { id: 'retry', status: 'completed' } } );
	await h.settle();
	check( h.players.length === 1 && openai.button.textContent === 'Stop', 'Play retries after an incomplete response' );
	h.players[0].end();
	await openai.button.fire( 'click' );
	await h.settle();
	check( h.players.length === 2 && h.sent.length === 2 && h.sockets.length === 2, 'replaying the last completed OpenAI sample does not mint a new grant' );
}

if ( failed ) {
	console.error( `${ failed } failed` );
	process.exit( 1 );
}
