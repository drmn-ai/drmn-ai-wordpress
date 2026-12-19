// OpenAI (WebRTC) and Gemini Live calls, end to end: node tests/widget-calls.test.mjs
// Runs the real widget in jsdom (npm i jsdom) against stand-in providers; without jsdom these checks are skipped.
// WIDGET=/path/to/widget.js picks another copy, such as the server's public/assets/widget.js.
import { readFileSync } from 'node:fs';

let jsdom;
try {
	jsdom = await import( 'jsdom' );
} catch ( err ) {
	console.log( 'jsdom is not installed: skipped' );
	process.exit( 0 );
}
const { JSDOM } = jsdom;
const source = readFileSync( process.env.WIDGET || new URL( '../assets/widget.js', import.meta.url ), 'utf8' );
const sleep = ( ms ) => new Promise( ( r ) => setTimeout( r, ms ) );
let failed = 0;
const check = ( ok, name ) => { failed += ok ? 0 : 1; console.log( `${ ok ? 'ok  ' : 'FAIL' } ${ name }` ); };

const REST = 'https://shop.example/wp-json/doorman-ai/v1/';
const TOOL = { type: 'function', name: 'search_site', description: 'Search.', parameters: { type: 'object', properties: { query: { type: 'string', description: 'Words' } }, required: [ 'query' ] } };
// 100 ms of 24 kHz PCM from the microphone, and half a second of the doorman's voice.
const MIC = new Int16Array( 2400 ).fill( 1000 ).buffer;
const VOICE_B64 = Buffer.alloc( 24000 ).toString( 'base64' );

function setup( session ) {
	const dom = new JSDOM( '<!doctype html><html><body></body></html>', { runScripts: 'outside-only', pretendToBeVisual: true, url: 'https://shop.example/' } );
	const w = dom.window;
	const t0 = performance.now();
	const sockets = [];
	const peers = [];
	const mics = [];
	const posts = [];
	class FakeWS {
		constructor( url, protocols ) { this.url = url; this.protocols = protocols; this.readyState = 0; this.sent = []; sockets.push( this ); setTimeout( () => { this.readyState = 1; this.onopen && this.onopen(); }, 5 ); }
		send( m ) { this.sent.push( typeof m === 'string' ? JSON.parse( m ) : { binary: true } ); }
		close() { this.readyState = 3; this.closed = true; }
		emit( obj ) { this.onmessage && this.onmessage( { data: JSON.stringify( obj ) } ); }
	}
	class FakeChannel {
		constructor( label ) { this.label = label; this.readyState = 'connecting'; this.sent = []; }
		send( m ) { if ( this.readyState !== 'open' ) { throw new Error( 'not open' ); } this.sent.push( JSON.parse( m ) ); }
		close() { this.readyState = 'closed'; }
		emit( obj ) { this.onmessage && this.onmessage( { data: JSON.stringify( obj ) } ); }
	}
	class FakePeer {
		constructor() { this.tracks = []; this.connectionState = 'new'; peers.push( this ); }
		addTrack( track ) { this.tracks.push( track ); }
		createDataChannel( label ) { this.channel = new FakeChannel( label ); return this.channel; }
		async createOffer() { return { type: 'offer', sdp: 'v=0 offer' }; }
		async setLocalDescription( d ) { this.local = d; }
		async setRemoteDescription( d ) {
			this.remote = d;
			setTimeout( () => { this.channel.readyState = 'open'; this.channel.onopen && this.channel.onopen(); }, 5 );
		}
		close() { this.connectionState = 'closed'; this.closed = true; }
	}
	class FakeCtx {
		constructor( opts ) { this.sampleRate = opts && opts.sampleRate; this.state = 'running'; this.destination = {}; this.modules = []; this.audioWorklet = { addModule: async ( m ) => { this.modules.push( m ); } }; }
		get currentTime() { return ( performance.now() - t0 ) / 1000; }
		createMediaStreamSource() { return { connect() {}, disconnect() {} }; }
		createBuffer( ch, len, rate ) { return { duration: len / rate, getChannelData: () => new Float32Array( len ) }; }
		createBufferSource() {
			const ctx = this;
			const node = { connect() {}, disconnect() {}, stop() { clearTimeout( node.t ); },
				start( at ) { node.t = setTimeout( () => node.onended && node.onended(), Math.max( 0, ( at + node.buffer.duration - ctx.currentTime ) * 1000 ) ); } };
			return node;
		}
		close() { this.state = 'closed'; }
	}
	w.AudioContext = FakeCtx;
	w.AudioWorkletNode = class { constructor() { this.port = {}; mics.push( this ); } connect() {} disconnect() {} };
	w.WebSocket = FakeWS;
	w.RTCPeerConnection = FakePeer;
	const track = { kind: 'audio', stop() { track.stopped = true; } };
	Object.defineProperty( w.navigator, 'mediaDevices', { value: { getUserMedia: async () => ( { getTracks: () => [ track ], getAudioTracks: () => [ track ] } ) } } );
	w.fetch = async ( url, init ) => {
		posts.push( { url, init } );
		if ( url === REST + 'chat' ) {
			return { ok: true, json: async () => ( { reply: 'Yes, we ship to Canada in 5 days.' } ) };
		}
		if ( url === REST + 'voice/session' ) {
			return { ok: true, json: async () => JSON.parse( JSON.stringify( session ) ) };
		}
		if ( url.startsWith( REST + 'search' ) ) {
			return { ok: true, json: async () => ( { pages: [ { title: 'Gift cards', url: 'https://shop.example/gift-cards', text: 'From $10.' } ] } ) };
		}
		if ( url === REST + 'tool' ) {
			return { ok: true, json: async () => ( { status: 'shipped', action: { type: 'add_to_cart' } } ) };
		}
		if ( url === 'https://api.openai.com/v1/realtime/calls' ) {
			return { ok: true, text: async () => 'v=0 answer' };
		}
		return { ok: false, json: async () => ( {} ) };
	};
	w.DoormanAi = { rest: REST, worklet: 'w.js', chat: true, voice: true, color: '#333', position: 'bottom-right',
		text: { title: 'Eve', subtitle: '', close: 'Close', input: 'Message', talk: 'Talk', stop: 'Stop', send: 'Send', open: 'Open', greeting: 'Hi!', connecting: 'Connecting…', listening: 'Listening…', ended: 'Call ended.', error: 'Error', mic: 'Mic blocked' } };
	w.eval( source );
	const root = w.document.querySelector( 'doorman-ai-widget' ).shadowRoot;
	const type = async ( text ) => {
		root.querySelector( 'textarea' ).value = text;
		root.querySelector( 'form' ).dispatchEvent( new w.Event( 'submit', { cancelable: true } ) );
		await sleep( 20 );
	};
	const lines = () => [ ...root.querySelector( '.log' ).children ].map( ( n ) => `${ n.className.replace( 'msg ', '' ) }: ${ n.textContent }` );
	const live = () => root.querySelector( '.talk' ).classList.contains( 'live' );
	return { w, root, sockets, peers, mics, posts, type, lines, live, track };
}

// ------------------------------------------------------------------ Gemini Live

{
	const env = setup( {
		provider: 'gemini',
		url: 'wss://generativelanguage.googleapis.com/ws/google.ai.generativelanguage.v1beta.GenerativeService.BidiGenerateContentConstrained?access_token=auth_tokens%2Fabc',
		max_seconds: 300,
		input_rate: 16000,
		sample_rate: 24000,
		setup: { model: 'models/gemini-3.8-live', generationConfig: { responseModalities: [ 'AUDIO' ], speechConfig: { voiceConfig: { prebuiltVoiceConfig: { voiceName: 'Kore' } } } }, inputAudioTranscription: {}, outputAudioTranscription: {} },
		session: { instructions: 'Answer for the shop.', tools: [ TOOL ] },
	} );
	env.root.querySelector( '.launch' ).click();
	await env.type( 'Do you ship to Canada?' );
	check( env.lines().includes( 'bot: Yes, we ship to Canada in 5 days.' ), 'Gemini: the visitor types first and gets a chat reply' );

	env.root.querySelector( '.talk' ).click();
	await sleep( 60 );
	const ws = env.sockets[ 0 ];
	check( !! ws && /BidiGenerateContentConstrained\?access_token=auth_tokens%2Fabc$/.test( ws.url ), 'Gemini: the browser opens the Live socket with the single-use token' );
	const setupMsg = ws.sent[ 0 ] && ws.sent[ 0 ].setup;
	check( !! setupMsg && setupMsg.model === 'models/gemini-3.8-live', 'Gemini: the setup message goes first' );
	check( setupMsg && /Answer for the shop\./.test( setupMsg.systemInstruction.parts[ 0 ].text ), 'Gemini: the server\'s instructions become the system instruction' );
	check( setupMsg && /Visitor: Do you ship to Canada\?\nYou: Yes, we ship to Canada in 5 days\./.test( setupMsg.systemInstruction.parts[ 0 ].text ), 'Gemini: the call starts knowing what was typed' );
	const names = setupMsg ? setupMsg.tools[ 0 ].functionDeclarations.map( ( f ) => f.name ) : [];
	check( names.join() === 'search_site,end_call', 'Gemini: search_site and end_call are declared' );
	check( setupMsg && setupMsg.tools[ 0 ].functionDeclarations[ 0 ].parameters.type === 'OBJECT', 'Gemini: tool schemas use Gemini\'s types' );

	env.mics[ 0 ].port.onmessage( { data: MIC } );
	check( ws.sent.length === 1, 'Gemini: microphone audio waits for setupComplete' );
	await env.type( 'Hold on, one more thing' );
	check( ws.sent.length === 1, 'Gemini: typed text waits for setupComplete too' );
	ws.emit( { setupComplete: {} } );
	const audio = ws.sent.find( ( m ) => m.realtimeInput && m.realtimeInput.audio );
	check( !! audio && audio.realtimeInput.audio.mimeType === 'audio/pcm;rate=16000', 'Gemini: held audio goes out once setup is complete, as 16 kHz PCM' );
	check( !! audio && Buffer.from( audio.realtimeInput.audio.data, 'base64' ).length === 3200, 'Gemini: 100 ms of audio is 1,600 samples at 16 kHz' );
	check( ws.sent.some( ( m ) => m.realtimeInput && m.realtimeInput.text === 'Hold on, one more thing' ), 'Gemini: the typed line goes to the voice model' );

	ws.emit( { serverContent: { inputTranscription: { text: 'Do you have ' } } } );
	ws.emit( { serverContent: { outputTranscription: { text: 'Let me look. ' } } } );
	ws.emit( { serverContent: { inputTranscription: { text: 'gift cards?' } } } );
	const early = env.lines();
	check( early.indexOf( 'me: Do you have gift cards?' ) !== -1 && early.indexOf( 'me: Do you have gift cards?' ) < early.indexOf( 'bot: Let me look. ' ), 'Gemini: a transcript that arrives after the answer started joins the same line, above the answer' );
	ws.emit( { toolCall: { functionCalls: [ { id: 'fc1', name: 'search_site', args: { query: 'gift cards' } } ] } } );
	await sleep( 30 );
	const answer = ws.sent.find( ( m ) => m.toolResponse );
	check( !! answer && answer.toolResponse.functionResponses[ 0 ].id === 'fc1' && answer.toolResponse.functionResponses[ 0 ].response.result.pages[ 0 ].title === 'Gift cards', 'Gemini: search_site is answered by id with the pages found' );
	check( env.posts.some( ( p ) => p.url === REST + 'search?q=gift%20cards' ), 'Gemini: the search goes to the site' );
	ws.emit( { serverContent: { modelTurn: { parts: [ { inlineData: { mimeType: 'audio/pcm;rate=24000', data: VOICE_B64 } } ] }, outputTranscription: { text: 'Yes, from $10.' } } } );
	ws.emit( { serverContent: { turnComplete: true } } );
	check( env.lines().includes( 'me: Do you have gift cards?' ) && env.lines().includes( 'bot: Let me look. ' ) && env.lines().includes( 'bot: Yes, from $10.' ), 'Gemini: both sides of the call are shown' );

	ws.emit( { serverContent: { outputTranscription: { text: 'Anything else' } } } );
	ws.emit( { serverContent: { interrupted: true } } );
	check( env.live(), 'Gemini: the visitor cut in, and the call goes on' );

	ws.emit( { serverContent: { inputTranscription: { text: 'No, that is all. Bye!' } } } );
	ws.emit( { toolCall: { functionCalls: [ { id: 'fc2', name: 'end_call', args: {} } ] } } );
	await sleep( 10 );
	const bye = ws.sent.filter( ( m ) => m.toolResponse ).pop();
	check( !! bye && bye.toolResponse.functionResponses[ 0 ].id === 'fc2' && bye.toolResponse.functionResponses[ 0 ].response.result.ok === true, 'Gemini: end_call starts the hang-up' );
	// The rest of the visitor's goodbye is transcribed late, after end_call: it isn't new speech.
	ws.emit( { serverContent: { inputTranscription: { text: ' Thanks.' } } } );
	ws.emit( { serverContent: { modelTurn: { parts: [ { inlineData: { data: VOICE_B64 } } ] }, outputTranscription: { text: 'Goodbye!' } } } );
	ws.emit( { serverContent: { turnComplete: true } } );
	check( env.lines().includes( 'me: No, that is all. Bye! Thanks.' ), 'Gemini: a late transcript joins the visitor\'s line' );
	await sleep( 2500 );
	check( env.live(), 'Gemini: the goodbye plays out before the line closes' );
	// Another late piece, after the goodbye's turn ended: the hang-up waits a little longer but still comes.
	ws.emit( { serverContent: { inputTranscription: { text: 'Take care.' } } } );
	await sleep( 1500 );
	check( env.live(), 'Gemini: a transcript after the goodbye holds the hang-up a moment' );
	await sleep( 2500 );
	check( ! env.live() && ws.closed, 'Gemini: the call ends a few seconds after the goodbye, even with a late transcript' );

	await env.type( 'And returns?' );
	const lastChat = env.posts.filter( ( p ) => p.url === REST + 'chat' ).pop();
	const sent = lastChat ? JSON.parse( lastChat.init.body ).messages.map( ( m ) => `${ m.role }: ${ m.content }` ) : [];
	check( sent.includes( 'user: Do you have gift cards?' ) && sent.includes( 'assistant: Yes, from $10.' ) && sent.includes( 'user: Hold on, one more thing' ), 'Gemini: what was said on the call is in the next typed question\'s history' );
	const raw = lastChat ? JSON.parse( lastChat.init.body ).messages : [];
	const spoken = raw.find( ( m ) => m.content === 'Do you have gift cards?' );
	const typedInCall = raw.find( ( m ) => m.content === 'Hold on, one more thing' );
	check( !! spoken && spoken.spoken === true && !! typedInCall && ! ( 'spoken' in typedInCall ), 'Gemini: spoken lines are marked as spoken, and lines typed during the call are not' );
	check( sent[ sent.length - 1 ] === 'user: And returns?', 'Gemini: the new question comes last' );
	console.log( '      chat: ' + env.lines().join( ' | ' ) );
}

// Gemini: the visitor says something new after the goodbye, and the doorman answers it: the call stays open.
{
	const env = setup( {
		provider: 'gemini',
		url: 'wss://generativelanguage.googleapis.com/ws/google.ai.generativelanguage.v1beta.GenerativeService.BidiGenerateContentConstrained?access_token=auth_tokens%2Fdef',
		max_seconds: 300,
		input_rate: 16000,
		sample_rate: 24000,
		setup: { model: 'models/gemini-3.8-live', generationConfig: { responseModalities: [ 'AUDIO' ] } },
		session: { instructions: 'Answer for the shop.', tools: [] },
	} );
	env.root.querySelector( '.launch' ).click();
	env.root.querySelector( '.talk' ).click();
	await sleep( 60 );
	const ws = env.sockets[ 0 ];
	ws.emit( { setupComplete: {} } );
	ws.emit( { serverContent: { inputTranscription: { text: 'Thanks, bye.' } } } );
	ws.emit( { toolCall: { functionCalls: [ { id: 'g1', name: 'end_call', args: {} } ] } } );
	await sleep( 10 );
	ws.emit( { serverContent: { outputTranscription: { text: 'Goodbye!' } } } );
	ws.emit( { serverContent: { turnComplete: true } } );
	await sleep( 1000 );
	ws.emit( { serverContent: { inputTranscription: { text: 'Wait, one more question.' } } } );
	ws.emit( { serverContent: { outputTranscription: { text: 'Sure, go ahead.' } } } );
	ws.emit( { serverContent: { turnComplete: true } } );
	await sleep( 4000 );
	check( env.live(), 'Gemini: new words after the goodbye, answered by the doorman, keep the call open' );
	env.root.querySelector( '.talk' ).click();
	await sleep( 20 );
}

// ------------------------------------------------------------------ OpenAI Realtime over WebRTC

{
	const env = setup( {
		provider: 'openai',
		url: 'https://api.openai.com/v1/realtime/calls',
		token: 'ek_test',
		max_seconds: 300,
		session: { type: 'realtime', instructions: 'Answer for the shop.', audio: { output: { voice: 'marin' } }, tools: [ TOOL ] },
	} );
	env.root.querySelector( '.launch' ).click();
	env.root.querySelector( '.talk' ).click();
	await sleep( 60 );
	const pc = env.peers[ 0 ];
	check( !! pc && pc.tracks[ 0 ] === env.track, 'OpenAI: the microphone track is added to the peer connection' );
	check( pc && pc.channel.label === 'oai-events', 'OpenAI: events use the oai-events data channel' );
	const offer = env.posts.find( ( p ) => p.url === 'https://api.openai.com/v1/realtime/calls' );
	check( !! offer && offer.init.headers.Authorization === 'Bearer ek_test' && offer.init.headers[ 'Content-Type' ] === 'application/sdp' && offer.init.body === 'v=0 offer', 'OpenAI: the SDP offer is posted with the client secret' );
	check( pc && pc.remote && pc.remote.sdp === 'v=0 answer', 'OpenAI: the answer is applied' );
	check( env.mics.length === 0, 'OpenAI: no PCM worklet, the audio is WebRTC' );
	const dc = pc.channel;
	const update = dc.sent[ 0 ];
	check( update && update.type === 'session.update' && update.session.type === 'realtime', 'OpenAI: the session goes out first' );
	check( update && update.session.tools.map( ( t ) => t.name ).join() === 'search_site,end_call' && ! ( 'model' in update.session ), 'OpenAI: end_call is added, and the model stays fixed by the secret' );

	await env.type( 'Is the blue one in stock?' );
	check( dc.sent.some( ( m ) => m.type === 'conversation.item.create' && m.item.content[ 0 ].text === 'Is the blue one in stock?' ), 'OpenAI: typed text goes to the voice model' );

	dc.emit( { type: 'input_audio_buffer.speech_started' } );
	dc.emit( { type: 'input_audio_buffer.committed', item_id: 'item_1' } );
	dc.emit( { type: 'response.created' } );
	dc.emit( { type: 'output_audio_buffer.started' } );
	dc.emit( { type: 'response.output_audio_transcript.delta', delta: 'Let me check that order.' } );
	dc.emit( { type: 'conversation.item.input_audio_transcription.completed', item_id: 'item_1', transcript: 'Where is order 1001?' } );
	dc.emit( { type: 'response.function_call_arguments.done', name: 'lookup_order', call_id: 'call_1', arguments: '{"order":"1001"}' } );
	await sleep( 30 );
	const toolCall = env.posts.find( ( p ) => p.url === REST + 'tool' );
	check( !! toolCall && JSON.parse( toolCall.init.body ).name === 'lookup_order' && JSON.parse( toolCall.init.body ).channel === 'voice', 'OpenAI: a site tool runs on the site' );
	const output = dc.sent.find( ( m ) => m.item && m.item.type === 'function_call_output' && m.item.call_id === 'call_1' );
	const result = output ? JSON.parse( output.item.output ) : {};
	check( result.status === 'shipped' && ! ( 'action' in result ) && /No button can be shown/.test( result.message || '' ), 'OpenAI: its result goes back without the page action, and says no button was shown' );
	dc.emit( { type: 'response.done' } );
	const shown = env.lines();
	const asked = shown.indexOf( 'me: Where is order 1001?' );
	check( asked !== -1 && asked < shown.indexOf( 'bot: Let me check that order.' ), 'OpenAI: the visitor\'s words show above the answer, though the transcript came later' );
	dc.emit( { type: 'input_audio_buffer.committed', item_id: 'item_2' } );
	env.w.dispatchEvent( new env.w.Event( 'pagehide' ) );
	const kept = JSON.parse( env.w.sessionStorage.getItem( 'doorman-ai:conversation:' + REST ) || '{}' );
	check( Array.isArray( kept.lines ) && ! kept.lines.some( ( l ) => l.text === '…' ), 'OpenAI: a transcript still on its way is not saved for the next page' );
	check( Array.isArray( kept.lines ) && kept.lines.some( ( l ) => l.text === 'Where is order 1001?' && l.spoken === true ), 'OpenAI: a spoken line keeps its mark across pages' );

	dc.emit( { type: 'response.created' } );
	dc.emit( { type: 'response.output_audio_transcript.delta', delta: 'Goodbye!' } );
	dc.emit( { type: 'response.function_call_arguments.done', name: 'end_call', call_id: 'call_2', arguments: '{}' } );
	dc.emit( { type: 'response.done' } );
	dc.emit( { type: 'response.created' } );
	dc.emit( { type: 'response.done' } );
	await sleep( 3600 );
	check( env.live(), 'OpenAI: the line stays open while WebRTC audio still plays' );
	dc.emit( { type: 'output_audio_buffer.stopped' } );
	await sleep( 3500 );
	check( ! env.live() && pc.closed && env.track.stopped, 'OpenAI: the call ends after the audio stops, and the peer connection and mic close' );
	check( /const CONNECT_WAIT = 20000;/.test( source ) && /signal: call\.abort/.test( source ), 'OpenAI and Gemini give up connecting after 20 seconds, and a stopped call cancels its offer' );
	console.log( '      chat: ' + env.lines().join( ' | ' ) );
}

console.log( `${ failed ? failed + ' failed' : 'checks passed' }` );
process.exit( failed ? 1 : 0 );
