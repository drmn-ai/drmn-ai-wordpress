<?php
/**
 * The daily model and voice refresh: reading each provider's lists, adding them to the bundled
 * ones, and the requests that read a voice sample.
 *
 * Copyright (C) 2026 Arnaud Budkiewicz
 */

declare(strict_types=1);

use DoormanAi\Core\CatalogFeed;
use DoormanAi\Core\ProviderCatalog;
use DoormanAi\Core\VoicePreview;

// ---- Deepgram /v1/models and the think list

$deepgram = CatalogFeed::parse(
	'deepgram',
	array(
		'models' => array(
			'tts' => array(
				array(
					'name'           => 'zeus',
					'canonical_name' => 'aura-2-zeus-en',
					'architecture'   => 'aura-2',
					'metadata'       => array(
						'accent' => 'American',
						'tags'   => array( 'masculine', 'deep', 'trustworthy', 'smooth' ),
						'sample' => 'https://static.deepgram.com/examples/Aura-2-zeus.wav',
					),
				),
				array(
					'canonical_name' => 'flux-newvoice-en',
					'metadata'       => array( 'accent' => 'American', 'sample' => 'https://evil.example/x.wav' ),
				),
				array( 'canonical_name' => '<script>' ),
				'not a row',
			),
			'stt' => array(
				array( 'canonical_name' => 'nova-3', 'languages' => array( 'en', 'en-US' ), 'streaming' => true ),
				array( 'canonical_name' => 'nova-9-general', 'languages' => array( 'multi' ), 'streaming' => true ),
				array( 'canonical_name' => 'nova-3-fr', 'languages' => array( 'fr' ), 'streaming' => true ),
				array( 'canonical_name' => 'whisper-large', 'languages' => array( 'en' ), 'streaming' => false ),
			),
		),
		'think'  => array(
			'models' => array(
				array( 'id' => 'gpt-7-nova', 'name' => 'GPT 7 Nova', 'provider' => 'open_ai' ),
				array( 'id' => 'claude-sonnet-6', 'name' => 'Claude Sonnet 6', 'provider' => 'anthropic' ),
				array( 'id' => 'x', 'name' => 'X', 'provider' => 'someone_else' ),
			),
		),
	)
);
check( 'aura-2-zeus-en — masculine, deep, trustworthy, American' === ( $deepgram['deepgram_speak']['aura-2-zeus-en'] ?? '' ), 'a Deepgram voice is labelled with its tags and accent' );
check( str_ends_with( $deepgram['deepgram_speak']['flux-newvoice-en'] ?? '', '(Flux v2)' ), 'a new Flux voice from Deepgram is marked as Flux' );
check( ! isset( $deepgram['deepgram_speak']['<script>'] ), 'an id that is not a model id is dropped' );
check( 'https://static.deepgram.com/examples/Aura-2-zeus.wav' === ( $deepgram['deepgram_samples']['aura-2-zeus-en'] ?? '' ), 'Deepgram\'s recorded sample is kept' );
check( ! isset( $deepgram['deepgram_samples']['flux-newvoice-en'] ), 'a sample on another host is not kept' );
check( isset( $deepgram['deepgram_listen']['nova-3'] ) && isset( $deepgram['deepgram_listen']['nova-9-general'] ), 'English and multilingual streaming speech models are listed' );
check( ! isset( $deepgram['deepgram_listen']['nova-3-fr'] ) && ! isset( $deepgram['deepgram_listen']['whisper-large'] ), 'other languages and models that cannot stream are not listed' );
check( 'GPT 7 Nova (gpt-7-nova)' === ( $deepgram['think_open_ai']['gpt-7-nova'] ?? '' ), 'a new managed think model gets the bundled label style' );
check( isset( $deepgram['think_anthropic']['claude-sonnet-6'] ) && ! isset( $deepgram['think_someone_else'] ), 'think models are filed under known providers only' );

// ---- xAI

$xai = CatalogFeed::parse(
	'xai',
	array(
		'models' => array(
			'data' => array(
				array( 'id' => 'grok-4.7' ),
				array( 'id' => 'grok-5' ),
				array( 'id' => 'grok-imagine-image' ),
				array( 'id' => 'grok-voice-4.0' ),
				array( 'id' => 'grok-voice-transcribe-2.0' ),
				array( 'id' => 'other-model' ),
			),
		),
		'voices' => array(
			'voices' => array(
				array( 'voice_id' => 'eve', 'name' => 'Eve' ),
				array( 'voice_id' => 'nova', 'name' => 'Nova', 'language' => 'en' ),
				array( 'voice_id' => 'v_123', 'name' => 'Studio voice' ),
			),
		),
	)
);
check( array( 'grok-5', 'grok-4.7' ) === array_keys( $xai['chat_xai'] ?? array() ), 'xAI chat models are listed newest first, without image models' );
check( array( 'grok-voice-4.0' ) === array_keys( $xai['xai_voice_models'] ?? array() ), 'xAI voice models skip transcription' );
check( 'nova' === ( $xai['xai_voices']['nova'] ?? '' ) && 'v_123 — Studio voice' === ( $xai['xai_voices']['v_123'] ?? '' ), 'xAI voices come from its voice list, with a name only when it says more than the id' );

// ---- OpenAI

$openai = CatalogFeed::parse(
	'openai',
	array(
		'models' => array(
			'data' => array(
				array( 'id' => 'gpt-6.2-sol' ),
				array( 'id' => 'gpt-6.4' ),
				array( 'id' => 'gpt-4o-2024-08-06' ),
				array( 'id' => 'gpt-4o-mini-tts' ),
				array( 'id' => 'gpt-4o-transcribe' ),
				array( 'id' => 'gpt-image-2' ),
				array( 'id' => 'gpt-realtime-2.2' ),
				array( 'id' => 'gpt-realtime-2.1-2026-10-01' ),
				array( 'id' => 'o9' ),
				array( 'id' => 'gpt-5.2-pro' ),
				array( 'id' => 'o3-pro' ),
				array( 'id' => 'gpt-6-pro-preview' ),
				array( 'id' => 'text-embedding-3-large' ),
				array( 'id' => 'tts-1' ),
				array( 'id' => 'whisper-1' ),
			),
		),
	)
);
check( array( 'o9', 'gpt-6.4', 'gpt-6.2-sol' ) === array_keys( $openai['chat_openai'] ?? array() ), 'OpenAI chat models skip snapshots, audio, images, embeddings and Responses-only pro models' );
check( array( 'gpt-realtime-2.2' ) === array_keys( $openai['openai_voice_models'] ?? array() ), 'OpenAI Realtime models skip dated snapshots' );
check( array( 'gpt-4o-mini-tts' ) === array_keys( $openai['openai_tts_model'] ?? array() ), 'the OpenAI model that reads samples is found' );

// ---- Gemini

$gemini = CatalogFeed::parse(
	'gemini',
	array(
		'models' => array(
			'models' => array(
				array( 'name' => 'models/gemini-3.8-flash', 'displayName' => 'Gemini 3.8 Flash', 'supportedGenerationMethods' => array( 'generateContent', 'countTokens' ) ),
				array( 'name' => 'models/gemini-3.8-flash-001', 'supportedGenerationMethods' => array( 'generateContent' ) ),
				array( 'name' => 'models/gemini-3.9-live', 'supportedGenerationMethods' => array( 'bidiGenerateContent' ) ),
				array( 'name' => 'models/gemini-3.8-flash-tts', 'supportedGenerationMethods' => array( 'generateContent' ) ),
				array( 'name' => 'models/gemini-3.8-flash-lite-tts', 'supportedGenerationMethods' => array( 'generateContent' ) ),
				array( 'name' => 'models/gemini-embedding-2', 'supportedGenerationMethods' => array( 'embedContent' ) ),
				array( 'name' => 'models/gemini-3-pro-image', 'supportedGenerationMethods' => array( 'generateContent' ) ),
				array( 'name' => 'models/imagen-5', 'supportedGenerationMethods' => array( 'predict' ) ),
			),
		),
		'voices' => array(
			'voices' => array(
				array( 'name' => 'voices/my-clone-1', 'displayName' => 'My clone' ),
				array( 'id' => 'Kore', 'description' => 'Firm' ),
				array( 'id' => 'Nimbus', 'description' => 'Airy' ),
			),
		),
	)
);
check( array( 'gemini-3.8-flash' ) === array_keys( $gemini['chat_gemini'] ?? array() ), 'Gemini chat models skip pinned versions, speech, images and embeddings' );
check( 'gemini-3.8-flash — Gemini 3.8 Flash' === ( $gemini['chat_gemini']['gemini-3.8-flash'] ?? '' ), 'a Gemini model keeps its display name' );
check( array( 'gemini-3.9-live' ) === array_keys( $gemini['gemini_voice_models'] ?? array() ), 'Gemini Live models are the ones that stream both ways' );
check( array( 'gemini-3.8-flash-tts' ) === array_keys( $gemini['gemini_tts_model'] ?? array() ), 'the Gemini model that reads samples prefers the full Flash TTS model' );
check( array( 'Kore', 'Nimbus' ) === array_keys( $gemini['gemini_voices'] ?? array() ), 'only Gemini\'s prebuilt voices are listed, not stored ones' );

check( array() === CatalogFeed::parse( 'openai', array() ), 'a provider that answered nothing adds nothing' );
check( array() === CatalogFeed::parse( 'xai', array( 'models' => 'not json' ) ), 'an unreadable answer adds nothing' );
check( array() === CatalogFeed::requests( 'nope', 'k' ), 'an unknown provider has no requests' );
check( 'Token k' === CatalogFeed::requests( 'deepgram', 'k' )['models']['headers']['Authorization'], 'Deepgram lists are read with the Deepgram key' );
check( array() === CatalogFeed::requests( 'deepgram', 'k' )['think']['headers'], 'Deepgram\'s public think list is read without the key' );
check( 'k' === CatalogFeed::requests( 'gemini', 'k' )['models']['headers']['x-goog-api-key'] && ! str_contains( CatalogFeed::requests( 'gemini', 'k' )['models']['url'], 'k=' ), 'the Gemini key goes in a header, not the address' );

// ---- adding fetched lists to the bundled ones

$bundled_xai = ProviderCatalog::xaiVoices();
ProviderCatalog::useFetched( array_merge( $deepgram, $xai, $openai, $gemini, array( 'xai_voices' => array( 'eve' => 'eve' ) + $xai['xai_voices'] ) ) );
$voices = ProviderCatalog::xaiVoices();
check( 'eve — energetic, upbeat' === $voices['eve'], 'a bundled voice keeps its bundled label' );
check( array_keys( $bundled_xai ) === array_slice( array_keys( $voices ), 0, count( $bundled_xai ) ) && 'v_123' === array_key_last( $voices ), 'new voices follow the bundled ones' );
check( isset( ProviderCatalog::chatModels( 'openai' )['gpt-6.4'] ) && 'gpt-6.2-sol' === array_key_first( ProviderCatalog::chatModels( 'openai' ) ), 'new chat models follow the bundled ones and the default stays first' );
check( 'gpt-6.2-sol' === ProviderCatalog::chatDefaultModel( 'openai' ), 'the default chat model is unchanged' );
check( isset( ProviderCatalog::thinkModels( 'open_ai' )['gpt-7-nova'] ) && 'gpt-4o-mini' === ProviderCatalog::thinkDefault( 'open_ai' ), 'new think models are added and the default stays' );
check( isset( ProviderCatalog::speakVoices()['aura-2-zeus-en'] ) && isset( ProviderCatalog::listenModels()['nova-9-general'] ), 'new Deepgram voices and speech models are added' );
check( isset( ProviderCatalog::geminiVoices()['Nimbus'] ) && isset( ProviderCatalog::geminiVoiceModels()['gemini-3.9-live'] ), 'new Gemini voices and Live models are added' );
check( isset( ProviderCatalog::openaiVoiceModels()['gpt-realtime-2.2'] ) && isset( ProviderCatalog::xaiVoiceModels()['grok-voice-4.0'] ), 'new voice models are added' );
$client = ProviderCatalog::clientCatalog();
check( in_array( 'gpt-7-nova', array_column( $client['think']['open_ai']['models'], 'id' ), true ), 'the settings script gets the refreshed lists too' );
check( 'https://static.deepgram.com/examples/Aura-2-zeus.wav' === ProviderCatalog::deepgramSample( 'aura-2-zeus-en' ) && '' === ProviderCatalog::deepgramSample( 'aura-2-thalia-en' ), 'a recorded sample is offered only where Deepgram published one' );
check( 'gemini-3.8-flash-tts' === ProviderCatalog::previewModel( 'gemini_tts_model', 'fallback' ), 'samples use the TTS model the provider lists' );
ProviderCatalog::useFetched( array( 'bad' => 'not a list', 'xai_voices' => array( 'ok' => '' ) ) );
check( 'ok' === ProviderCatalog::xaiVoices()['ok'], 'an empty label falls back to the id' );
ProviderCatalog::useFetched( array() );
check( $bundled_xai === ProviderCatalog::xaiVoices() && 'fallback' === ProviderCatalog::previewModel( 'gemini_tts_model', 'fallback' ), 'with nothing fetched the bundled lists stand alone' );

// ---- the bundled Flux voices

$speak = ProviderCatalog::speakVoices();
foreach ( array( 'jordan', 'cole', 'cliff', 'sienna', 'jess', 'heather', 'hannah' ) as $name ) {
	check( isset( $speak[ 'flux-' . $name . '-en' ] ), "flux-{$name}-en is offered" );
}
check( 'flux-jordan-en — male, American, featured (Flux v2)' === $speak['flux-jordan-en'], 'Jordan is labelled as a featured American male voice' );
$ids = array_keys( $speak );
check( 'flux-jordan-en' === $ids[11] && 'flux-cole-en' === $ids[12] && 'flux-cliff-en' === $ids[13], 'the American male Flux voices come right after Aura-2' );
check( str_contains( $speak['flux-alexis-en'], 'clear, professional, American' ) && str_contains( $speak['flux-kit-en'], 'British' ), 'the two Flux voices already offered keep their labels' );
check( 126 === count( ProviderCatalog::fluxVoices() ), 'every English Flux voice on Deepgram\'s page is offered' );
check( 30 === count( ProviderCatalog::geminiVoices() ), 'all 30 Gemini prebuilt voices are offered' );

// ---- reading a sample

$x = VoicePreview::request( 'xai', 'eve', 'xk', 'Hello' );
$xb = json_decode( $x['body'], true );
check( 'https://api.x.ai/v1/tts' === $x['url'] && 'eve' === $xb['voice_id'] && 'mp3' === $xb['output_format']['codec'] && 'Bearer xk' === $x['headers']['Authorization'], 'an xAI sample uses its TTS endpoint' );
check( ! in_array( 'openai', VoicePreview::PROVIDERS, true ), 'OpenAI is not offered by the HTTP voice sample path' );
try {
	VoicePreview::request( 'openai', 'marin', 'ok', 'Hello' );
	check( false, 'The retired OpenAI TTS request must not be constructed' );
} catch ( InvalidArgumentException $e ) {
	check( true, 'The retired OpenAI TTS request cannot be constructed' );
}
$grant = VoicePreview::openaiSampleGrant( 'sk-standard-private', 'marin' );
check( 'https://api.openai.com/v1/realtime/client_secrets' === $grant['url'] && 'Bearer sk-standard-private' === $grant['headers']['Authorization'], 'OpenAI sample requests a short-lived credential by authenticated HTTP' );
$sample_session = (array) $grant['body']['session'];
check( 30 === $grant['body']['expires_after']['seconds'] && 'gpt-realtime-2.1-mini' === $sample_session['model'] && 'marin' === $sample_session['audio']['output']['voice'], 'OpenAI sample grants use the fixed model, chosen voice and 30-second expiry' );
check( null === $sample_session['audio']['input']['turn_detection'] && empty( $sample_session['tools'] ) && 'none' === $sample_session['tool_choice'] && ! str_contains( (string) json_encode( $grant['body'] ), 'sk-standard-private' ), 'OpenAI sample grants contain no reusable key, automatic microphone turns or tools' );
check( 'ek_d34db33f0123' === VoicePreview::openaiSampleToken( '{"value":"ek_d34db33f0123"}', 'sk-standard-private' ), 'only a Realtime client key reaches the browser' );
check( '' === VoicePreview::openaiSampleToken( '{"value":"sk-standard-private"}', 'sk-standard-private' ) && '' === VoicePreview::openaiSampleToken( '{"value":"ek_d34db33f0123"}', 'ek_d34db33f0123' ) && '' === VoicePreview::openaiSampleToken( '{"error":"fake"}', 'sk-standard-private' ), 'OpenAI sample cannot leak the configured key or provider error' );
$g  = VoicePreview::request( 'gemini', 'Kore', 'gk', 'Hello' );
$gb = json_decode( $g['body'], true );
check( str_ends_with( $g['url'], '/models/' . VoicePreview::GEMINI_TTS_FALLBACK . ':generateContent' ) && 'Kore' === $gb['generationConfig']['speechConfig']['voiceConfig']['prebuiltVoiceConfig']['voiceName'] && 'gk' === $g['headers']['x-goog-api-key'], 'a Gemini sample asks for audio in that voice' );
$g2 = json_decode( VoicePreview::request( 'gemini', 'Kore', 'gk', 'Hello', true )['body'], true );
check( 'Kore' === $g2['generationConfig']['speechConfig']['voiceConfig']['voice'], 'the retry uses Gemini\'s newer voice field' );
check( 'https://api.deepgram.com/v2/speak?model=flux-jordan-en' === VoicePreview::request( 'deepgram', 'flux-jordan-en', 'dk', 'Hello' )['url'], 'a Flux sample uses /v2/speak' );
check( 'https://api.deepgram.com/v1/speak?model=aura-2-thalia-en' === VoicePreview::request( 'deepgram', 'aura-2-thalia-en', 'dk', 'Hello' )['url'], 'an Aura sample uses /v1/speak' );
check( VoicePreview::validVoice( 'flux-jordan-en' ) && VoicePreview::validVoice( 'Kore' ) && ! VoicePreview::validVoice( 'a b' ) && ! VoicePreview::validVoice( '../x' ) && ! VoicePreview::validVoice( '' ), 'only voice ids are sent' );

$mp3 = VoicePreview::audio( 'deepgram', 200, 'audio/mpeg', 'ID3data' );
check( $mp3['ok'] && 'audio/mpeg' === $mp3['type'] && 'ID3data' === $mp3['data'], 'Deepgram audio is passed through' );
$xraw = VoicePreview::audio( 'xai', 200, 'audio/mpeg', 'ID3raw' );
check( $xraw['ok'] && 'audio/mpeg' === $xraw['type'] && 'ID3raw' === $xraw['data'], 'xAI\'s plain audio answer plays as it is' );
$xa = VoicePreview::audio( 'xai', 200, 'application/json', (string) json_encode( array( 'audio' => base64_encode( 'MP3' ), 'content_type' => 'audio/mpeg' ) ) );
check( $xa['ok'] && 'MP3' === $xa['data'], 'xAI\'s JSON envelope with base64 audio is decoded too' );
$pcm = str_repeat( "\x01\x00", 10 );
$ga  = VoicePreview::audio( 'gemini', 200, 'application/json', (string) json_encode( array( 'candidates' => array( array( 'content' => array( 'parts' => array( array( 'inlineData' => array( 'mimeType' => 'audio/L16;codec=pcm;rate=24000', 'data' => base64_encode( $pcm ) ) ) ) ) ) ) ) ) );
check( $ga['ok'] && 'audio/wav' === $ga['type'] && str_starts_with( $ga['data'], 'RIFF' ) && str_ends_with( $ga['data'], $pcm ) && 44 + strlen( $pcm ) === strlen( $ga['data'] ), 'Gemini\'s raw PCM gets a WAV header' );
check( 24000 === unpack( 'V', substr( $ga['data'], 24, 4 ) )[1], 'the WAV header carries Gemini\'s sample rate' );
$gw = VoicePreview::audio( 'gemini', 200, 'application/json', (string) json_encode( array( 'candidates' => array( array( 'content' => array( 'parts' => array( array( 'inlineData' => array( 'mimeType' => 'audio/wav', 'data' => base64_encode( 'RIFFxxxxWAVE' ) ) ) ) ) ) ) ) ) );
check( $gw['ok'] && 'RIFFxxxxWAVE' === $gw['data'], 'a Gemini answer that is already WAV is kept as is' );
$bad = VoicePreview::audio( 'deepgram', 401, 'application/json', '{"error":{"message":"Incorrect API key provided."}}' );
check( ! $bad['ok'] && 'The provider answered 401. Incorrect API key provided.' === $bad['error'], 'the provider\'s own error is shown' );
check( ! VoicePreview::audio( 'gemini', 200, 'application/json', '{}' )['ok'], 'an answer without audio is an error' );
check( ! VoicePreview::audio( 'deepgram', 0, '', '' )['ok'], 'a provider that could not be reached is an error' );
