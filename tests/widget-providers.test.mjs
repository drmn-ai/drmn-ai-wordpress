// OpenAI and Gemini voice helpers in the widget: node tests/widget-providers.test.mjs
// The widget has no build step and no exports, so this reads the helpers out of its source.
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
	const found = source.match( new RegExp( `\\tconst ${ name } = [^\\n]*\\n` ) );
	if ( ! found ) {
		console.error( `${ name } not found in assets/widget.js` );
		process.exit( 2 );
	}
	return found[ 0 ];
}

function load( consts, names, exportName ) {
	return new Function( `${ consts.map( constant ).join( '' ) }${ names.map( extract ).join( '\n' ) }\nreturn ${ exportName };` )();
}

const geminiSchema = load( [ 'SCHEMA_KEYS' ], [ 'geminiSchema' ], 'geminiSchema' );
const geminiTools = load( [ 'SCHEMA_KEYS' ], [ 'geminiSchema', 'geminiTools' ], 'geminiTools' );
const geminiSetup = load( [ 'SCHEMA_KEYS' ], [ 'geminiSchema', 'geminiTools', 'geminiSetup' ], 'geminiSetup' );
const toGeminiRate = load( [ 'RATE' ], [ 'toGeminiRate' ], 'toGeminiRate' );
const rtcSocket = load( [], [ 'rtcSocket' ], 'rtcSocket' );
const speaking = load( [], [ 'speaking' ], 'speaking' );
const waitsForReady = load( [], [ 'waitsForReady' ], 'waitsForReady' );
const withChat = load( [], [ 'promptFits', 'recapOf', 'withChat' ], 'withChat' );
const withEndCall = load( [], [ 'endCallTool', 'withEndCall' ], 'withEndCall' );

const same = ( x, y ) => JSON.stringify( x ) === JSON.stringify( y );
let failed = 0;
function check( ok, name ) {
	failed += ok ? 0 : 1;
	console.log( `${ ok ? 'ok  ' : 'FAIL' } ${ name }` );
}

// The provider list and readiness.
check( source.includes( "const PROVIDERS = [ 'xai', 'openai', 'gemini', 'deepgram' ];" ), 'the widget knows all four voice providers' );
check( waitsForReady( 'gemini' ) && waitsForReady( 'deepgram' ), 'Gemini and Deepgram take audio only after their setup is confirmed' );
check( ! waitsForReady( 'openai' ) && ! waitsForReady( 'xai' ), 'OpenAI and xAI take text as soon as the line is open' );

// Gemini function declarations match the server's.
const search = { type: 'function', name: 'search_site', description: 'Search.', parameters: { type: 'object', properties: { query: { type: 'string', description: 'Words' } }, required: [ 'query' ] } };
const end = { type: 'function', name: 'end_call', description: 'Hang up.', parameters: { type: 'object', properties: {}, required: [] } };
const show = { type: 'function', name: 'show_on_page', description: 'Show.', parameters: { type: 'object', properties: { target: { type: 'string', enum: [ 'a', 'b' ], description: 'One target' } }, required: [ 'target' ] } };
const declared = geminiTools( [ search, end, show ] );
check( declared.length === 1 && declared[ 0 ].functionDeclarations.length === 3, 'all tools go in one functionDeclarations list' );
check( same( declared[ 0 ].functionDeclarations[ 0 ], {
	name: 'search_site',
	description: 'Search.',
	behavior: 'BLOCKING',
	parameters: { type: 'OBJECT', properties: { query: { type: 'STRING', description: 'Words' } }, required: [ 'query' ] },
} ), 'search_site becomes a blocking Gemini declaration with capital types' );
check( declared[ 0 ].functionDeclarations[ 1 ].parameters === undefined, 'end_call, with no arguments, has no parameters' );
check( same( declared[ 0 ].functionDeclarations[ 2 ].parameters.properties.target.enum, [ 'a', 'b' ] ), 'show_on_page keeps its list of targets' );
check( same( geminiSchema( { type: 'string', additionalProperties: false, minLength: 1 } ), { type: 'STRING' } ), 'schema keys Gemini does not take are left out' );
check( same( geminiTools( [] ), [] ), 'no tools, no tools field' );

// The setup message.
const setup = geminiSetup( {
	setup: { model: 'models/gemini-3.8-live', generationConfig: { responseModalities: [ 'AUDIO' ] } },
	session: { instructions: 'Answer for Acme.', tools: [ search ] },
} );
check( setup.model === 'models/gemini-3.8-live', 'the model comes from the server' );
check( same( setup.systemInstruction, { parts: [ { text: 'Answer for Acme.' } ] } ), 'the instructions become the system instruction' );
check( setup.tools[ 0 ].functionDeclarations[ 0 ].name === 'search_site', 'the tools are declared in the setup' );
const bare = geminiSetup( { setup: { model: 'models/x' }, session: {} } );
check( ! ( 'tools' in bare ) && ! ( 'systemInstruction' in bare ), 'no instructions or tools, no empty fields' );

// 24 kHz microphone audio becomes 16 kHz.
const chunk = new Int16Array( 2400 );
for ( let i = 0; i < chunk.length; i++ ) {
	chunk[ i ] = i;
}
const down = new Int16Array( toGeminiRate( chunk.buffer, 16000 ) );
check( down.length === 1600, '100 ms at 24 kHz is 1,600 samples at 16 kHz' );
check( down[ 0 ] === 0 && down[ 1 ] === 2 && down[ 2 ] === 3 && down[ 1599 ] === 2399, 'samples are interpolated at 1.5 steps' );
check( new Int16Array( toGeminiRate( chunk.buffer, 24000 ) ).length === 2400, 'the same rate passes through' );

// The WebRTC data channel reads like a WebSocket.
const sent = [];
const dc = { readyState: 'connecting', send: ( text ) => sent.push( text ), close() { this.readyState = 'closed'; } };
const pc = { closed: false, close() { this.closed = true; } };
const socket = rtcSocket( pc, dc );
check( socket.readyState === 0, 'a connecting channel is CONNECTING' );
socket.send( 'early' );
check( sent.length === 0, 'nothing is sent before the channel opens' );
dc.readyState = 'open';
check( socket.readyState === 1, 'an open channel is OPEN' );
socket.send( 'hello' );
check( same( sent, [ 'hello' ] ), 'events go out on the data channel' );
socket.close();
check( socket.readyState === 3 && pc.closed, 'closing it closes the channel and the peer connection' );

// The doorman is still talking while WebRTC audio plays, or PCM is queued.
check( speaking( { remotePlaying: true } ), 'OpenAI audio playing counts as talking' );
check( ! speaking( { remotePlaying: false, ctx: { currentTime: 5 }, playing: [], playAt: 4 } ), 'a quiet line is not talking' );
check( speaking( { ctx: { currentTime: 5 }, playing: [], playAt: 6 } ), 'queued PCM still counts as talking' );

// A call started after typing hears the chat so far.
const chat = withChat( 'openai', { session: { instructions: 'Base.' } }, [ { role: 'user', content: 'Do you ship to Canada?' }, { role: 'assistant', content: 'Yes, in 5 days.' } ] );
check( /typed with you before starting this call/.test( chat.session.instructions ), 'the voice agent is told the visitor typed first' );
check( /Visitor: Do you ship to Canada\?\nYou: Yes, in 5 days\./.test( chat.session.instructions ), 'the typed lines are quoted in order' );
const deep = withChat( 'deepgram', { settings: { agent: { think: { prompt: 'Base.' } } } }, [ { role: 'user', content: 'Hi' } ] );
check( /Visitor: Hi/.test( deep.settings.agent.think.prompt ), 'Deepgram gets the same note in its prompt' );
check( withChat( 'gemini', { session: { instructions: 'Base.' } }, [] ).session.instructions === 'Base.', 'no chat, no note' );

// end_call reaches every speech-to-speech provider through session.tools.
[ 'openai', 'gemini' ].forEach( ( provider ) => {
	const data = withEndCall( provider, { session: { tools: [ search ] } } );
	check( data.session.tools.some( ( tool ) => tool.name === 'end_call' ), `${ provider } gets end_call` );
} );

// The call handlers are wired up.
[ 'openOpenai', 'openGemini', 'onGeminiEvent', 'onGeminiFunction', 'geminiTurnDone', 'addVisitorLine', 'callLines' ].forEach( ( name ) => {
	check( source.includes( `\t\t${ name }(` ) || source.includes( `\t\tasync ${ name }(` ), `${ name } is defined` );
} );
check( source.includes( "pc.createDataChannel( 'oai-events' )" ), 'OpenAI events use the oai-events data channel' );
check( source.includes( "'Content-Type': 'application/sdp'" ), 'the SDP offer is posted as application/sdp' );
check( source.includes( "mimeType: 'audio/pcm;rate=' + rate" ), 'Gemini audio names its rate' );

console.log( `${ failed ? failed + ' failed' : 'checks passed' }` );
process.exit( failed ? 1 : 0 );

// Deepgram's prompt limit counts characters the way the plugin's mb_strlen does: an emoji is one, not two.
{
	const promptFits = load( [], [ 'promptFits' ], 'promptFits' );
	const emoji = String.fromCodePoint( 0x1F600 );
	const results = [
		[ promptFits( 'a'.repeat( 25000 ) ), 'a prompt of 25,000 characters fits' ],
		[ ! promptFits( 'a'.repeat( 25001 ) ), 'one more character does not' ],
		[ promptFits( 'a'.repeat( 20000 ) + emoji.repeat( 5000 ) ), '5,000 emoji count as 5,000 characters, as in PHP' ],
		[ ! promptFits( 'a'.repeat( 20000 ) + emoji.repeat( 5001 ) ), 'and one more emoji is over' ],
	];
	let failed = 0;
	for ( const [ ok, label ] of results ) {
		if ( ! ok ) { failed++; console.log( 'FAIL ' + label ); }
	}
	if ( failed ) { process.exit( 1 ); }
}
