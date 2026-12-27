<?php
/**
 * Voice provider selection, Deepgram token grants, and the widget session payload.
 */

declare(strict_types=1);

use DoormanAi\Core\ProviderCatalog;
use DoormanAi\Core\ProviderError;
use DoormanAi\Core\Voice;

$tool = array(
	'type'        => 'function',
	'name'        => 'search_site',
	'description' => 'Search this website.',
	'parameters'  => array(
		'type'       => 'object',
		'properties' => array(
			'query' => array( 'type' => 'string' ),
		),
		'required'   => array( 'query' ),
	),
);

check( Voice::PROVIDER_XAI === Voice::provider( '' ), 'a missing voice provider is xAI' );
check( Voice::PROVIDER_XAI === Voice::provider( 'other' ), 'an unknown voice provider is xAI' );
check( Voice::PROVIDER_DEEPGRAM === Voice::provider( 'Deepgram' ), 'deepgram is recognized in any case' );

check( Voice::ready( 'xai', true, 'chat-key', 'api.x.ai', '' ), 'xAI voice is ready with its key and host' );
check( ! Voice::ready( 'xai', true, 'chat-key', 'api.openai.com', 'dg-key' ), 'xAI voice stays off on another chat host, even with a Deepgram key saved' );
check( ! Voice::ready( 'xai', true, '', 'api.x.ai', '' ), 'xAI voice needs the chat key' );
check( ! Voice::ready( 'xai', false, 'chat-key', 'api.x.ai', '' ), 'voice switched off is not ready' );
check( Voice::ready( '', true, 'chat-key', 'api.x.ai', '' ), 'an older install with no provider saved is still xAI voice' );
check( Voice::ready( 'deepgram', true, '', 'api.openai.com', 'dg-key' ), 'Deepgram voice needs only its own key, and chat can use another provider' );
check( ! Voice::ready( 'deepgram', true, 'chat-key', 'api.x.ai', '  ' ), 'Deepgram voice is not ready without its key' );

check( null === Voice::constantName(), 'the Deepgram constant is unset in this process' );
check( Voice::KEY_CONSTANT === 'DOORMAN_AI_DEEPGRAM_API_KEY', 'the wp-config.php constant has the documented name' );
check( 'stored' === Voice::apiKey( null, 'stored' ), 'without the constant, the saved Deepgram key is used' );
check( '' === Voice::apiKey( '', 'stored' ), 'an empty constant hides the saved key' );
check( 'from-config' === Voice::apiKey( 'from-config', 'stored' ), 'the constant overrides the saved key' );

$grant = Voice::grantRequest( 'dg-secret' );
check( Voice::GRANT_URL === $grant['url'], 'the grant is requested from Deepgram auth' );
check( 'Token dg-secret' === $grant['headers']['Authorization'], 'the Deepgram key is sent as a Token header' );
check( array( 'ttl_seconds' => 30 ) === $grant['body'], 'the grant asks for the default 30 second token' );
check( ! str_contains( (string) json_encode( $grant['body'] ), 'dg-secret' ), 'the Deepgram key is not in the grant body' );

check( 'jwt-1' === Voice::grantToken( array( 'status' => 200, 'body' => '{"access_token":"jwt-1","expires_in":30}' ) ), 'a grant returns its access token' );
check( null === Voice::grantToken( array( 'status' => 200, 'body' => '{"expires_in":30}' ) ), 'a grant without an access token is refused' );
check( null === Voice::grantToken( array( 'status' => 200, 'body' => '{"access_token":""}' ) ), 'an empty access token is refused' );
check( null === Voice::grantToken( array( 'status' => 200, 'body' => '{"access_token":42}' ) ), 'a non-string access token is refused' );
check( null === Voice::grantToken( array( 'status' => 200, 'body' => 'not-json' ) ), 'a grant that is not JSON is refused' );
check( null === Voice::grantToken( null ), 'no grant response is refused' );
$denied = array( 'status' => 401, 'body' => '{"err_msg":"Invalid credentials"}' );
check( null === Voice::grantToken( $denied ), 'a refused grant has no token' );
$deniedError = new ProviderError( $denied['status'], $denied['body'], 'api.deepgram.com' );
check( 'key' === $deniedError->kind() && 'api.deepgram.com' === $deniedError->host(), 'a refused Deepgram grant is a bad key at api.deepgram.com' );
check( 'unreachable' === ( new ProviderError( null, '', 'api.deepgram.com' ) )->kind(), 'a grant with no response is unreachable' );

check( 'secret-value' === Voice::xaiToken( array( 'status' => 200, 'body' => '{"value":"secret-value"}' ) ), 'an xAI client secret is the value field' );
check( null === Voice::xaiToken( array( 'status' => 401, 'body' => '{"value":"nope"}' ) ), 'a refused xAI secret is not a token' );
check( null === Voice::xaiToken( array( 'status' => 200, 'body' => '{}' ) ), 'an xAI response without value is not a token' );

$xai = Voice::clientConfig(
	array(
		'provider'     => 'xai',
		'token'        => 'xai-token',
		'max_minutes'  => 5,
		'chat_host'    => 'api.x.ai',
		'voice_model'  => 'grok-voice-latest',
		'voice_name'   => 'eve',
		'instructions' => 'Be brief.',
		'tools'        => array( $tool ),
		'greeting'     => 'Hello',
		'chat_api_key' => 'chat-secret',
	)
);
check( array( 'url', 'token', 'max_seconds', 'session' ) === array_keys( $xai ), 'an xAI session keeps its original keys' );
check( 'wss://api.x.ai/v1/realtime?model=grok-voice-latest' === $xai['url'], 'the xAI socket URL is unchanged' );
check( 'xai-token' === $xai['token'] && 300 === $xai['max_seconds'], 'the xAI token and five minute cap are unchanged' );
check( 'eve' === $xai['session']['voice'] && 'Be brief.' === $xai['session']['instructions'], 'the xAI voice name and instructions are unchanged' );
check( array( 'type' => 'server_vad' ) === $xai['session']['turn_detection'], 'xAI still uses server voice activity detection' );
check( 24000 === $xai['session']['audio']['input']['format']['rate'] && 24000 === $xai['session']['audio']['output']['format']['rate'], 'xAI audio stays 24 kHz PCM' );
check( $tool === $xai['session']['tools'][0], 'xAI tools are passed through, including type' );
check( ! str_contains( (string) json_encode( $xai ), 'chat-secret' ), 'the chat key is not in an xAI voice session' );

$deepgram = Voice::clientConfig(
	array(
		'provider'       => 'deepgram',
		'token'          => 'jwt-1',
		'max_minutes'    => 5,
		'region'         => 'eu',
		'instructions'   => 'Be brief.',
		'tools'          => array( $tool ),
		'greeting'       => 'Hello there',
		'listen_model'   => 'nova-3',
		'think_provider' => 'open_ai',
		'think_model'    => '',
		'speak_model'    => 'aura-2-thalia-en',
		'chat_api_key'   => 'chat-secret',
	)
);
check( 'deepgram' === $deepgram['provider'], 'a Deepgram session names its provider' );
check( 'wss://api.eu.deepgram.com/v1/agent/converse' === $deepgram['url'], 'the EU region uses the EU Voice Agent socket' );
check( array( 'bearer', 'jwt-1' ) === $deepgram['protocols'], 'the browser connects with the bearer subprotocol and the short-lived token' );
check( 300 === $deepgram['max_seconds'] && ! isset( $deepgram['session'] ), 'Deepgram keeps the call cap and does not use an xAI session' );
$settings = $deepgram['settings'];
check( 'Settings' === $settings['type'], 'the Deepgram payload is a Settings message' );
check( 'linear16' === $settings['audio']['input']['encoding'] && 24000 === $settings['audio']['input']['sample_rate'], 'input audio matches the widget microphone' );
check( 'linear16' === $settings['audio']['output']['encoding'] && 24000 === $settings['audio']['output']['sample_rate'] && 'none' === $settings['audio']['output']['container'], 'output audio matches what the widget plays' );
check( array( 'type' => 'deepgram', 'model' => 'nova-3' ) === $settings['agent']['listen']['provider'], 'nova-3 is the default speech model and stays on the v1 API' );
check( array( 'type' => 'deepgram', 'model' => 'aura-2-thalia-en' ) === $settings['agent']['speak']['provider'], 'the default Aura voice stays on the v1 API' );
check( 'open_ai' === $settings['agent']['think']['provider']['type'] && 'gpt-6-luna' === $settings['agent']['think']['provider']['model'], 'the default think model is Deepgram-managed OpenAI' );
check( ! isset( $settings['agent']['think']['endpoint'] ), 'a managed model has no custom endpoint' );
check( 'Be brief.' === $settings['agent']['think']['prompt'] && 'Hello there' === $settings['agent']['greeting'], 'the system prompt and greeting are sent' );
check( 'search_site' === $settings['agent']['think']['functions'][0]['name'] && ! isset( $settings['agent']['think']['functions'][0]['type'] ), 'tools become Deepgram functions, without the xAI type field' );
check( ! str_contains( (string) json_encode( $deepgram ), 'chat-secret' ), 'a managed Deepgram call does not include the chat API key' );

$flux = Voice::settings(
	array(
		'listen_model'   => 'flux-general-en',
		'speak_model'    => 'flux-kit-en',
		'think_provider' => 'deepgram',
		'think_model'    => 'think-fast',
		'think_endpoint' => 'https://api.example.com/v1/chat/completions',
		'chat_api_key'   => 'chat-secret',
		'instructions'   => 'Hi',
	)
);
check( 'v2' === $flux['agent']['listen']['provider']['version'] && 'v2' === $flux['agent']['speak']['provider']['version'], 'Flux speech and voice models use the v2 API' );
check( ! isset( $flux['agent']['think']['endpoint'] ), 'a Deepgram think provider does not send an endpoint' );
check( ! str_contains( (string) json_encode( $flux ), 'chat-secret' ), 'ignoring a custom endpoint also leaves the chat key out' );

$custom = Voice::settings(
	array(
		'think_provider' => 'open_ai',
		'think_model'    => 'grok-4.7',
		'think_endpoint' => 'https://api.x.ai/v1/chat/completions',
		'chat_api_key'   => 'chat-secret',
		'instructions'   => 'Use the site.',
		'greeting'       => str_repeat( 'Hi ', 200 ),
	)
);
check( 'https://api.x.ai/v1/chat/completions' === $custom['agent']['think']['endpoint']['url'], 'a custom OpenAI-compatible address is the think endpoint' );
check( ! isset( $custom['agent']['think']['endpoint']['headers'] ), 'a custom address is sent without an authorization header' );
check( ! str_contains( (string) json_encode( $custom ), 'chat-secret' ), 'the chat API key is not copied into a Deepgram session' );
check( 500 === mb_strlen( $custom['agent']['greeting'] ), 'a spoken greeting is capped' );

$long = str_repeat( 'a', Voice::PROMPT_LIMIT + 1 );
$capped = Voice::settings( array( 'instructions' => $long ) );
check( Voice::PROMPT_LIMIT - Voice::NOTE_ROOM === mb_strlen( $capped['agent']['think']['prompt'] ), 'a managed prompt is capped under Deepgram\'s limit, with room for the widget\'s notes' );
$fits = str_repeat( 'b', Voice::PROMPT_LIMIT - Voice::NOTE_ROOM );
check( $fits === Voice::settings( array( 'instructions' => $fits ) )['agent']['think']['prompt'], 'a managed prompt that leaves the room is unchanged' );
$with_note = Voice::settings( array( 'instructions' => $long . Voice::SEARCH_NOTE ) );
check( str_ends_with( $with_note['agent']['think']['prompt'], Voice::SEARCH_NOTE ) && mb_strlen( $with_note['agent']['think']['prompt'] ) <= Voice::PROMPT_LIMIT - Voice::NOTE_ROOM, 'a capped prompt keeps the site-search note' );
$uncapped = Voice::settings( array( 'instructions' => $long, 'think_endpoint' => 'https://llm.example/v1/chat/completions' ) );
check( Voice::PROMPT_LIMIT + 1 === mb_strlen( $uncapped['agent']['think']['prompt'] ), 'a custom endpoint keeps a longer prompt' );
check( ! isset( $uncapped['agent']['think']['endpoint']['headers'] ), 'a custom endpoint without a chat key sends no authorization header' );
check( ! isset( Voice::settings( array( 'greeting' => '   ' ) )['agent']['greeting'] ), 'a blank greeting is left out' );

check( Voice::REGIONS[''] === Voice::websocket( '' ), 'an empty region is the global Voice Agent socket' );
check( Voice::REGIONS['us'] === Voice::websocket( 'US' ), 'region codes are case-insensitive' );
check( Voice::REGIONS[''] === Voice::websocket( 'https://evil.example/socket' ), 'an unknown region cannot point the browser at another host' );
check( '' === Voice::region( 'mars' ), 'an unknown region is stored as global' );
check( 'https://api.openai.com/v1/chat/completions' === Voice::httpsUrl( 'https://api.openai.com/v1/chat/completions#frag' ), 'a custom model address keeps its path and drops a fragment' );
check( '' === Voice::httpsUrl( 'http://api.openai.com/v1/chat/completions' ), 'a custom model address must be HTTPS' );
check( '' === Voice::httpsUrl( 'https://user:pass@api.openai.com/v1/chat/completions' ), 'a custom model address cannot carry userinfo' );

check( 60 === Voice::clientConfig( array( 'provider' => 'deepgram', 'token' => 't', 'max_minutes' => 0 ) )['max_seconds'], 'a zero minute cap still ends the call after a minute' );

// OpenAI and Gemini voice.
check( Voice::PROVIDER_OPENAI === Voice::provider( ' OpenAI ' ) && Voice::PROVIDER_GEMINI === Voice::provider( 'gemini' ), 'openai and gemini are recognized' );
check( 'chat-key' === Voice::realtimeKey( 'openai', 'api.openai.com', 'chat-key', 'own-key' ), 'OpenAI voice reuses the chat key when chat is on OpenAI' );
check( 'own-key' === Voice::realtimeKey( 'openai', 'api.x.ai', 'chat-key', 'own-key' ), 'OpenAI voice uses its own key when chat is elsewhere' );
check( 'chat-key' === Voice::realtimeKey( 'gemini', 'generativelanguage.googleapis.com', 'chat-key', '' ), 'Gemini voice reuses the chat key on Gemini' );
check( '' === Voice::realtimeKey( 'xai', 'api.openai.com', 'chat-key', 'own-key' ), 'xAI voice has no key of its own' );
check( Voice::ready( 'openai', true, 'xai-key', 'api.x.ai', '', 'oa-key' ), 'OpenAI voice is ready with its own key next to xAI chat' );
check( ! Voice::ready( 'openai', true, 'xai-key', 'api.x.ai', 'dg-key', '' ), 'OpenAI voice is not ready without an OpenAI key' );
check( ! Voice::ready( 'gemini', true, 'xai-key', 'api.x.ai', '', '' ), 'Gemini voice never borrows another provider\'s key' );

$openai = Voice::openaiSession( array( 'instructions' => 'Be brief.', 'tools' => array( $tool ) ) );
check( 'realtime' === $openai['type'] && 'gpt-realtime-2.1' === $openai['model'] && 'marin' === $openai['audio']['output']['voice'], 'the OpenAI session defaults to gpt-realtime-2.1 with marin' );
check( 'gpt-transcribe' === $openai['audio']['input']['transcription']['model'] && 'server_vad' === $openai['audio']['input']['turn_detection']['type'], 'OpenAI transcribes the visitor and detects turns' );
$secret = Voice::openaiSecretRequest( 'oa-key', $openai );
check( 'https://api.openai.com/v1/realtime/client_secrets' === $secret['url'] && 'Bearer oa-key' === $secret['headers']['Authorization'], 'the OpenAI key goes in the header of the client secret request' );
check( ! str_contains( (string) json_encode( $secret['body'] ), 'oa-key' ), 'the key is not in the body' );
check( array( 'anchor' => 'created_at', 'seconds' => 120 ) === $secret['body']['expires_after'], 'the client secret lasts two minutes' );

$config = Voice::clientConfig( array( 'provider' => 'openai', 'token' => 'ek_1', 'max_minutes' => 3, 'voice_model' => 'gpt-realtime-2.1-mini', 'voice_name' => 'cedar', 'instructions' => 'Be brief.', 'tools' => array( $tool ) ) );
check( 'openai' === $config['provider'] && 'https://api.openai.com/v1/realtime/calls' === $config['url'] && 'ek_1' === $config['token'] && 180 === $config['max_seconds'], 'the widget gets the WebRTC address and the client secret' );
check( ! isset( $config['session']['model'] ) && 'cedar' === $config['session']['audio']['output']['voice'] && 'search_site' === $config['session']['tools'][0]['name'], 'the widget\'s session has the tools and voice, but not the model' );

$gemini_request = Voice::geminiTokenRequest( 'gm-key', 300, 1766102400 );
check( 'https://generativelanguage.googleapis.com/v1beta/auth_tokens' === $gemini_request['url'] && 'gm-key' === $gemini_request['headers']['x-goog-api-key'], 'the Gemini key goes in the header of the token request' );
check( 1 === $gemini_request['body']['uses'] && '2025-12-19T00:01:00Z' === $gemini_request['body']['newSessionExpireTime'] && '2025-12-19T00:06:00Z' === $gemini_request['body']['expireTime'], 'the Gemini token starts one session within a minute and lasts the call and a minute' );
check( 'auth_tokens/abc' === Voice::geminiToken( array( 'status' => 200, 'body' => '{"name":"auth_tokens/abc"}' ) ), 'the token is the name field' );
check( null === Voice::geminiToken( array( 'status' => 403, 'body' => '{"error":{}}' ) ), 'a refused key gives no token' );
$gemini = Voice::clientConfig( array( 'provider' => 'gemini', 'token' => 'auth_tokens/a+b', 'max_minutes' => 5, 'voice_model' => '', 'voice_name' => 'Puck', 'instructions' => 'Be brief.', 'tools' => array( $tool ) ) );
check( Voice::GEMINI_LIVE_URL . '?access_token=auth_tokens%2Fa%2Bb' === $gemini['url'], 'the Gemini token rides in the socket address' );
check( 'models/gemini-3.8-live' === $gemini['setup']['model'] && 'Puck' === $gemini['setup']['generationConfig']['speechConfig']['voiceConfig']['prebuiltVoiceConfig']['voiceName'], 'the Gemini setup has the default model and the chosen voice' );
check( array( 'AUDIO' ) === $gemini['setup']['generationConfig']['responseModalities'] && 16000 === $gemini['input_rate'] && 24000 === $gemini['sample_rate'], 'Gemini answers in audio, 16 kHz in and 24 kHz out' );
check( '{}' === json_encode( $gemini['setup']['inputAudioTranscription'] ) && '{}' === json_encode( $gemini['setup']['outputAudioTranscription'] ), 'both transcripts are on, sent as empty objects' );
check( 'Be brief.' === $gemini['session']['instructions'] && 'search_site' === $gemini['session']['tools'][0]['name'], 'the instructions and tools go to the widget, which declares them' );
$xai_elsewhere = Voice::clientConfig( array( 'provider' => 'xai', 'token' => 't', 'chat_host' => 'api.openai.com', 'voice_model' => 'grok-voice-latest' ) );
check( 'wss://api.x.ai/v1/realtime?model=grok-voice-latest' === $xai_elsewhere['url'], 'xAI voice always connects to xAI' );

// Vapi: a call composed per visit, on the site's own private key.
$vapi_key  = 'fixture-vapi-private';
$vapi_url  = 'wss://api.vapi.ai/abc/transport';
$vapi_ok   = array( 'status' => 201, 'body' => json_encode( array( 'transport' => array( 'provider' => 'vapi.websocket', 'websocketCallUrl' => $vapi_url ) ) ) );
$vapi_args = array( 'api_key' => $vapi_key, 'voice_model' => 'claude-haiku-5-5', 'voice_name' => 'Kai', 'instructions' => 'Open on Saturdays.', 'greeting' => '  Hello there  ', 'max_seconds' => 120 );
check( Voice::PROVIDER_VAPI === Voice::provider( 'Vapi' ), 'vapi is recognized in any case' );
check( 'api.vapi.ai' === Voice::HOSTS['vapi'], 'Vapi answers on its own host' );
check( '' === Voice::realtimeKey( 'vapi', 'api.x.ai', 'chat-key', '' ) && ! Voice::ready( 'vapi', true, 'chat-key', 'api.x.ai', 'dg-key', '' ), 'Vapi voice is not ready on the chat or Deepgram key' );
check( Voice::ready( 'vapi', true, '', 'api.openai.com', '', $vapi_key ), 'Vapi voice is ready with its own key while chat uses another provider' );
check( 'DOORMAN_AI_VAPI_API_KEY' === Voice::VAPI_KEY_CONSTANT, 'the Vapi wp-config.php constant has the documented name' );
check( 'gpt-5.4-mini' === Voice::DEFAULT_VAPI_MODEL && 'Clara' === Voice::DEFAULT_VAPI_VOICE && 7 === count( Voice::VAPI_MODELS ) && 12 === count( Voice::VAPI_VOICES ), 'Vapi offers seven models and twelve voices, with defaults' );

$vapi = Voice::vapiRequest( $vapi_args );
check( 'https://api.vapi.ai/call' === $vapi['url'] && 'Bearer ' . $vapi_key === $vapi['headers']['Authorization'], 'the Vapi key is a bearer header on the call request' );
check( ! str_contains( (string) json_encode( $vapi['body'] ), $vapi_key ), 'the Vapi key is not in the call body' );
check( 'anthropic' === $vapi['body']['assistant']['model']['provider'] && 'claude-haiku-5-5' === $vapi['body']['assistant']['model']['model'], 'the model is sent with the provider that serves it' );
check( 'Kai' === $vapi['body']['assistant']['voice']['voiceId'] && 'Hello there' === $vapi['body']['assistant']['firstMessage'] && 120 === $vapi['body']['assistant']['maxDurationSeconds'], 'the voice, trimmed greeting and duration are sent' );
check( array( 'format' => 'pcm_s16le', 'container' => 'raw', 'sampleRate' => 24000 ) === $vapi['body']['transport']['audioFormat'], 'the call asks for raw 24 kHz audio over a web socket' );
$vapi_plan = $vapi['body']['assistant']['artifactPlan'];
check( false === $vapi_plan['recordingEnabled'] && false === $vapi_plan['loggingEnabled'] && false === $vapi_plan['transcriptPlan']['enabled'], 'recording, logging and transcripts are off' );
$vapi_content = $vapi['body']['assistant']['model']['messages'][0]['content'];
check( str_contains( $vapi_content, 'Open on Saturdays.' ) && str_contains( $vapi_content, 'No live search or actions are available' ), 'the call carries the site instructions and the no-actions note' );
check( ! isset( $vapi['body']['assistant']['model']['tools'] ) && ! isset( $vapi['body']['assistantId'] ), 'the call has no tools and no saved assistant' );
$vapi_cutoff = (int) strtotime( '2027-01-14T00:00:00Z' );
foreach ( array( 'gpt-4.1-mini', 'gpt-4o-mini' ) as $vapi_retiring ) {
	check( $vapi_retiring === Voice::vapiRequest( array( 'voice_model' => $vapi_retiring, 'now' => $vapi_cutoff - 1 ) + $vapi_args )['body']['assistant']['model']['model'], "Vapi {$vapi_retiring} is sent until January 14, 2027" );
	check( 'gpt-5.4-mini' === Voice::vapiRequest( array( 'voice_model' => $vapi_retiring, 'now' => $vapi_cutoff ) + $vapi_args )['body']['assistant']['model']['model'], "Vapi {$vapi_retiring} is sent as gpt-5.4-mini from January 14, 2027" );
}
check( 'claude-haiku-5-5' === Voice::vapiModel( 'claude-haiku-5-5', $vapi_cutoff + 86400 ), 'a Vapi model that is not retiring is kept' );
check( str_starts_with( Voice::VAPI_CHECK_URL, 'https://api.vapi.ai/assistant' ), 'the Vapi key check reads assistants and creates no call' );
check( 43200 === Voice::vapiRequest( array( 'max_seconds' => 999999 ) + $vapi_args )['body']['assistant']['maxDurationSeconds'], 'a call is capped at twelve hours' );
check( 'Hello! How can I help?' === Voice::vapiRequest( array( 'greeting' => '' ) + $vapi_args )['body']['assistant']['firstMessage'], 'an empty greeting gets a default' );
check( 500 === mb_strlen( Voice::vapiRequest( array( 'greeting' => str_repeat( 'a', 900 ) ) + $vapi_args )['body']['assistant']['firstMessage'] ), 'the greeting is cut to 500 characters' );
check( null === Voice::vapiRequest( array( 'voice_model' => 'unknown' ) + $vapi_args ) && null === Voice::vapiRequest( array( 'voice_name' => 'rex' ) + $vapi_args ), 'an unknown model or voice sends nothing' );
check( null === Voice::vapiRequest( array( 'api_key' => ' ' ) + $vapi_args ) && null === Voice::vapiRequest( array( 'max_seconds' => 9 ) + $vapi_args ), 'a missing key or a call under ten seconds sends nothing' );

check( $vapi_url === Voice::vapiUrl( $vapi_ok, $vapi_key ), 'a created call gives its web socket address' );
check( $vapi_url === Voice::vapiUrl( array( 'status' => 200 ) + $vapi_ok, $vapi_key ), 'a 200 answer counts too' );
foreach ( array( 'https://api.vapi.ai/a', 'wss://api.vapi.ai.other.test/a', 'wss://api.vapi.ai@other.test/a', 'wss://api.vapi.ai/', 'wss://api.vapi.ai/' . $vapi_key ) as $vapi_bad ) {
	$vapi_answer = array( 'status' => 201, 'body' => json_encode( array( 'transport' => array( 'provider' => 'vapi.websocket', 'websocketCallUrl' => $vapi_bad ) ) ) );
	check( null === Voice::vapiUrl( $vapi_answer, $vapi_key ), 'the address ' . $vapi_bad . ' is refused' );
}
check( null === Voice::vapiUrl( array( 'status' => 403 ) + $vapi_ok, $vapi_key ), 'a refused call has no address' );
check( null === Voice::vapiUrl( array( 'status' => 201, 'body' => '{"transport":{"provider":"twilio"}}' ), $vapi_key ), 'a call that is not a web socket call is refused' );
check( null === Voice::vapiUrl( array( 'status' => 201, 'body' => 'not-json' ), $vapi_key ) && null === Voice::vapiUrl( null, $vapi_key ), 'an unreadable or missing answer is refused' );

$vapi_config = Voice::clientConfig( array( 'provider' => 'vapi', 'token' => $vapi_url, 'max_minutes' => 2 ) );
check( array( 'provider' => 'vapi', 'url' => $vapi_url, 'max_seconds' => 120, 'sample_rate' => 24000 ) === $vapi_config, 'the widget gets the call address, length and sample rate only' );

// The unset case ran above. Check the real constant in this process, including on PHP
// runtimes without a shell. Define it last so the earlier voice tests use a clean config.
define( 'DOORMAN_AI_DEEPGRAM_API_KEY', 'from-config' );
$keyName = Voice::constantName();
check(
	'DOORMAN_AI_DEEPGRAM_API_KEY' === $keyName && 'from-config' === Voice::apiKey( (string) constant( $keyName ), 'stored' ),
	'defining DOORMAN_AI_DEEPGRAM_API_KEY in wp-config.php overrides the saved key'
);

// OpenAI's January 14, 2027 shutdown: same Deepgram-managed provider, by date only.
$cutoff = (int) strtotime( '2027-01-14T00:00:00Z' );
foreach ( array_keys( Voice::THINK_RETIREMENTS ) as $retiring ) {
	$before = Voice::settings( array( 'think_provider' => 'open_ai', 'think_model' => $retiring, 'now' => $cutoff - 1 ) );
	$after  = Voice::settings( array( 'think_provider' => 'open_ai', 'think_model' => $retiring, 'now' => $cutoff ) );
	check( $retiring === $before['agent']['think']['provider']['model'], "{$retiring} is sent until its shutdown date" );
	check( array( 'type' => 'open_ai', 'model' => 'gpt-6-luna' ) === $after['agent']['think']['provider'], "{$retiring} is sent as gpt-6-luna from its shutdown date" );
	check( isset( ProviderCatalog::thinkModels( 'open_ai' )[ $retiring ] ), "{$retiring} stays listed so a saved choice still shows" );
}
check( 'gpt-4o-mini' === Voice::thinkModel( 'open_ai', 'gpt-4o-mini', 'https://llm.example/v1/chat/completions', $cutoff ), 'a custom model address keeps its own model id' );
check( 'gpt-4o-mini' === Voice::thinkModel( 'anthropic', 'gpt-4o-mini', '', $cutoff ), 'only the OpenAI think provider moves' );
check( 'gpt-5.4-mini' === Voice::thinkModel( 'open_ai', 'gpt-5.4-mini', '', $cutoff ), 'a model that is not shutting down is kept' );
check( isset( ProviderCatalog::thinkModels( 'open_ai' )['gpt-6-luna'] ), 'the replacement is a documented think model' );
