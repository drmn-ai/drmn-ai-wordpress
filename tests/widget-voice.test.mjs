// Exercise the shipped widget's current transport and event handlers without a real microphone or network.
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { runInNewContext } from 'node:vm';

const source = readFileSync( new URL( '../assets/widget.js', import.meta.url ), 'utf8' );
const rest = 'https://shop.example/wp-json/doorman-ai/v1/';

async function setup( session, queued = [] ) {
	let widget, mic, interval;
	const sent = [], lines = [], played = [], events = [], classes = new Set();
	const track = { enabled: true, stop() { this.stopped = true; } };
	const stream = { getAudioTracks: () => [ track ], getTracks: () => [ track ] };
	const button = () => ( {
		classList: { add() {}, remove() {}, toggle() {} }, setAttribute() {}, querySelector: () => ( {} ),
	} );
	const sandbox = {
		window: { DoormanAi: { rest, text: { error: 'Error', listening: 'Listening' } } },
		document: { querySelector() {}, addEventListener() {}, createTextNode: ( text ) => text },
		HTMLElement: class {},
		customElements: { define( tag, Widget ) { widget = new Widget(); } },
		location: { origin: 'https://shop.example', href: 'https://shop.example/' },
		navigator: { mediaDevices: { getUserMedia: async () => stream } },
		AudioContext: class {
			audioWorklet = { addModule() {} };
			createMediaStreamSource() { return { connect() {}, disconnect() {} }; }
			close() {}
		},
		AudioWorkletNode: class { constructor() { mic = this.port = {}; } },
		WebSocket: class {
			constructor( url, protocols = [] ) { this.protocols = Array.from( protocols ); this.readyState = 1; }
			send( value ) { sent.push( typeof value === 'string' ? JSON.parse( value ) : value ); }
			close() { this.readyState = 3; }
		},
		fetch: async ( url ) => ( {
			ok: true,
			json: async () => url === rest + 'voice/session' ? session :
				url === rest + 'tool' ? { price: '9', action: { type: 'add_to_cart' } } : { pages: [] },
		} ),
		setInterval( fn ) { interval = fn; }, clearInterval() {}, setTimeout() {}, clearTimeout() {},
		btoa, ArrayBuffer, Uint8Array, Int16Array,
	};
	runInNewContext( source, sandbox );
	Object.assign( widget, {
		form: { classList: { toggle( name, on ) { if ( on ) classes.add( name ); else classes.delete( name ); } } },
		talk: button(), mute: button(), history: [], log: {}, collectActions: () => [],
		add( kind, textContent ) {
			const line = { kind, textContent, dataset: {}, appendChild( text ) { this.textContent += text; } };
			lines.push( line );
			return line;
		},
		play( call, delta ) { played.push( delta ); }, playPcm( call, pcm ) { played.push( pcm ); },
		stopPlayback() { events.push( 'barge' ); }, armHangUp() { events.push( 'turn' ); },
		keepCallLines() {},
	} );
	await widget.startCall();
	const call = widget.call;
	assert.ok( call?.ws, 'session connected' );
	call.queued.push( ...queued );
	call.ws.onopen();
	const emit = ( data ) => call.ws.onmessage( { data: data instanceof ArrayBuffer ? data : JSON.stringify( data ) } );
	const speak = ( data ) => mic.onmessage( { data } );
	return { widget, call, sent, lines, played, events, emit, speak, tick: () => interval(), track, classes };
}

const pcm = new Uint8Array( [ 1, 2 ] ).buffer;
const deepgram = { provider: 'deepgram', token: 'jwt', url: 'wss://shop.example', settings: { type: 'Settings' } };

test( 'Vapi keeps pending calls open, suppresses queued echoes and respects mute and hangup', async () => {
	const vapi = { provider: 'vapi', sample_rate: 24000, url: 'wss://test.vapi.ai/session', max_seconds: 120 };
	const { widget, call, sent, emit, speak, track, classes, lines } = await setup( vapi, [ 'One', 'Two' ] );
	assert.deepEqual( sent.splice( 0 ).map( turn => turn.message.content ), [ 'One', 'Two' ] );
	for ( const transcript of [ 'One', ' Two ', 'Three' ] ) {
		emit( { type: 'transcript', role: 'user', transcriptType: 'final', transcript } );
	}
	assert.deepEqual( lines.slice( 1 ).map( line => line.textContent ), [ 'One', 'Two', 'Three' ] );
	emit( { type: 'hang' } );
	assert.equal( widget.call, call );
	widget.toggleMute();
	assert.equal( track.enabled, false );
	speak( pcm );
	assert.deepEqual( sent.splice( 0 ), [ new ArrayBuffer( pcm.byteLength ) ], 'Vapi receives silence, never microphone bytes' );
	widget.toggleMute();
	speak( pcm );
	assert.equal( sent.shift(), pcm );
	emit( { type: 'status-update', status: 'ended' } );
	assert.deepEqual( sent, [ { type: 'end-call' } ] );
	assert.equal( widget.call, null );
	assert.equal( classes.has( 'in-call' ), false );
	assert.ok( track.stopped );
} );

test( 'Deepgram negotiates protocols, gates raw audio, mutes and keeps silent sessions alive', async () => {
	const custom = await setup( { ...deepgram, protocols: [ 'bearer', 'from-server' ] } );
	assert.deepEqual( custom.call.ws.protocols, [ 'bearer', 'from-server' ] );
	const { widget, call, sent, emit, speak, tick, track, classes } = await setup( deepgram );
	assert.deepEqual( call.ws.protocols, [ 'bearer', 'jwt' ] );
	assert.ok( classes.has( 'in-call' ) );
	tick();
	assert.deepEqual( sent, [] );
	emit( { type: 'Welcome' } );
	emit( { type: 'Welcome' } );
	speak( pcm );
	assert.deepEqual( sent, [ deepgram.settings ] );
	widget.toggleMute();
	assert.equal( track.enabled, false );
	emit( { type: 'SettingsApplied' } );
	assert.equal( sent.length, 1, 'discard pending audio on mute' );
	tick();
	assert.deepEqual( sent.pop(), { type: 'KeepAlive' } );
	speak( pcm );
	assert.deepEqual( sent.pop(), new ArrayBuffer( pcm.byteLength ), 'Deepgram receives silence while muted' );
	tick();
	assert.equal( sent.length, 1, 'no extra keepalive while silence is flowing' );
	widget.toggleMute();
	assert.equal( track.enabled, true );
	speak( pcm );
	tick();
	assert.equal( sent.pop(), pcm );
	widget.sendVoiceText( call, 'Hello' );
	assert.deepEqual( sent.pop(), { type: 'InjectUserMessage', content: 'Hello' } );
	widget.endCall( true );
	assert.equal( classes.has( 'in-call' ), false );
	assert.ok( track.stopped && widget.mute.hidden );
} );

test( 'Deepgram handles audio, transcripts, interruptions, errors and tool replies', async () => {
	const { widget, call, sent, lines, played, events, emit } = await setup( deepgram );
	emit( pcm );
	assert.equal( played[ 0 ].buffer, pcm );
	emit( { type: 'UserStartedSpeaking' } );
	emit( { type: 'ConversationText', role: 'assistant', content: 'Sure.' } );
	emit( { type: 'ConversationText', role: 'user', content: 'Hi' } );
	emit( { type: 'ConversationText', role: 'assistant', content: 'mm', conversational_behavior: 'backchannel' } );
	emit( { type: 'AgentAudioDone' } );
	emit( { type: 'Error' } );
	assert.deepEqual( events, [ 'barge', 'turn' ] );
	assert.deepEqual( lines.slice( 1 ).map( l => [ l.kind, l.textContent ] ), [ [ 'bot', 'Sure.' ], [ 'me', 'Hi' ], [ 'note', 'Error' ] ] );
	const fn = { id: 'fc-1', name: 'lookup_product', client_side: true, arguments: '{}', thought_signature: 'sig' };
	emit( { type: 'FunctionCallRequest', functions: [ fn ] } );
	await new Promise( setImmediate );
	const reply = sent.pop();
	assert.equal( reply.type, 'FunctionCallResponse' );
	assert.equal( reply.id, fn.id );
	assert.equal( reply.name, fn.name );
	assert.equal( reply.thought_signature, 'sig' );
	assert.equal( JSON.parse( reply.content ).price, '9' );
	assert.equal( JSON.parse( reply.content ).action, undefined );
	const search = { ...fn, id: 'fc-2', name: 'search_site' };
	emit( { type: 'FunctionCallRequest', functions: [ search ] } );
	emit( { type: 'FunctionCallCancelled', functions: [ search, {}, { id: 'fc-3' } ] } );
	await new Promise( setImmediate );
	assert.ok( call.cancelled['fc-2'] && call.cancelled['fc-3'] );
	assert.deepEqual( sent, [] );
	await widget.onDeepgramFunction( call, { ...search, id: 'fc-4' } );
	assert.equal( sent.pop().name, 'search_site' );
} );

test( 'xAI protocol, PCM encoding, text input, turn events and tool replies', async () => {
	const xai = { token: 'abc', session: {} };
	assert.equal( ( await setup( xai ) ).call.provider, 'xai' );
	const { widget, call, sent, lines, played, events, emit, speak } = await setup( { ...xai, provider: 'xai' } );
	assert.deepEqual( call.ws.protocols, [ 'xai-client-secret.abc' ] );
	assert.equal( sent.shift().type, 'session.update' );
	speak( pcm );
	assert.deepEqual( sent.shift(), { type: 'input_audio_buffer.append', audio: 'AQI=' } );
	widget.sendVoiceText( call, 'Hello' );
	assert.deepEqual( sent.splice( 0 ), [
		{ type: 'conversation.item.create', item: { type: 'message', role: 'user', content: [ { type: 'input_text', text: 'Hello' } ] } },
		{ type: 'response.create' },
	] );
	emit( pcm );
	emit( { type: 'response.output_audio.delta', delta: 'QQ==' } );
	emit( { type: 'input_audio_buffer.speech_started' } );
	emit( { type: 'response.created' } );
	emit( { type: 'response.audio_transcript.delta', delta: 'Hi' } );
	emit( { type: 'response.done' } );
	emit( { type: 'error' } );
	assert.deepEqual( played, [ 'QQ==' ] );
	assert.deepEqual( events, [ 'barge', 'turn' ] );
	assert.deepEqual( lines.slice( 1 ).map( l => l.textContent ), [ 'Hi', 'Error' ] );
	for ( const name of [ 'lookup_product', 'search_site' ] ) {
		emit( { type: 'response.function_call_arguments.done', name, call_id: name, arguments: '{}' } );
		await new Promise( setImmediate );
		const output = sent.shift().item;
		assert.equal( output.type, 'function_call_output' );
		assert.equal( output.call_id, name );
		const result = JSON.parse( output.output );
		assert.equal( result.action, undefined );
		if ( name === 'lookup_product' ) assert.equal( result.price, '9' );
		else assert.deepEqual( result.pages, [] );
		assert.deepEqual( sent.shift(), { type: 'response.create' } );
	}
} );
