// Hanging up a voice call after the doorman's goodbye: node tests/widget-hangup.test.mjs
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

function load( names, exportName ) {
	return new Function( `${ names.map( extract ).join( '\n' ) }\nreturn ${ exportName };` )();
}

const endCallTool = load( [ 'endCallTool' ], 'endCallTool' );
const withEndCall = load( [ 'endCallTool', 'withEndCall' ], 'withEndCall' );
const endCallOutput = load( [ 'endCallOutput' ], 'endCallOutput' );
const hangUpDue = load( [ 'hangUpDue' ], 'hangUpDue' );

let failed = 0;
function check( ok, name ) {
	failed += ok ? 0 : 1;
	console.log( `${ ok ? 'ok  ' : 'FAIL' } ${ name }` );
}
const names = ( list ) => list.map( ( f ) => f.name ).join();

const tool = endCallTool();
check( tool.type === 'function' && tool.name === 'end_call', 'the tool is a function named end_call' );
check( /goodbye first/.test( tool.description ), 'the tool asks for a goodbye before hanging up' );
check( tool.parameters.type === 'object', 'the tool takes no arguments' );

const search = { type: 'function', name: 'search_site', description: '', parameters: { type: 'object', properties: {} } };
const xai = withEndCall( 'xai', { session: { instructions: 'p', tools: [ search ] } } );
check( names( xai.session.tools ) === 'search_site,end_call', 'xAI: end_call is added after the server\'s tools' );
check( names( withEndCall( 'xai', xai ).session.tools ) === 'search_site,end_call', 'xAI: it is never added twice' );
check( names( withEndCall( 'xai', { session: {} } ).session.tools ) === 'end_call', 'xAI: a session with no tools gets end_call' );
check( withEndCall( 'xai', {} ).session === undefined, 'xAI: a reply with no session is left alone' );

const deepgram = withEndCall( 'deepgram', { settings: { agent: { think: { functions: [ { name: 'search_site' } ] } } } } );
const fns = deepgram.settings.agent.think.functions;
check( names( fns ) === 'search_site,end_call', 'Deepgram: end_call is added to the think functions' );
check( ! ( 'type' in fns[ 1 ] ) && fns[ 1 ].parameters.type === 'object', 'Deepgram: the function has no top-level type, like the server\'s' );
check( withEndCall( 'deepgram', { settings: {} } ).settings.agent === undefined, 'Deepgram: settings with no think are left alone' );

check( endCallOutput( true ).ok && /short goodbye now/.test( endCallOutput( true ).message ), 'the doorman is asked for a goodbye if it hasn\'t said one' );
check( /say nothing more/.test( endCallOutput( true ).message ), 'after a goodbye, the doorman is asked to say nothing more' );
check( ! endCallOutput( false ).ok && /stays open/.test( endCallOutput( false ).message ), 'when the visitor is talking again, the doorman is told the call stays open' );

const h = { armed: false, quietSince: 0 };
check( ! hangUpDue( h, 1000, false, 3000 ), 'not before the doorman\'s turn has ended' );
h.armed = true;
check( ! hangUpDue( h, 1000, true, 3000 ), 'not while the goodbye is still playing' );
check( ! hangUpDue( h, 2000, false, 3000 ) && h.quietSince === 2000, 'the quiet period starts when playback ends' );
check( ! hangUpDue( h, 4900, false, 3000 ), 'not before 3 seconds of quiet' );
check( ! hangUpDue( h, 4950, true, 3000 ) && h.quietSince === 0, 'new audio starts the quiet period over' );
check( ! hangUpDue( h, 5000, false, 3000 ), 'quiet again from 5 s' );
check( hangUpDue( h, 8000, false, 3000 ), 'hangs up after 3 seconds of quiet' );
check( ! hangUpDue( null, 9000, false, 3000 ), 'no pending hang-up, nothing to do' );

console.log( `${ failed ? failed + ' failed' : 'checks passed' }` );
process.exit( failed ? 1 : 0 );
