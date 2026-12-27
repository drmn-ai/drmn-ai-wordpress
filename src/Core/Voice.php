<?php
/**
 * Voice sessions for the website widget.
 *
 * xAI uses a short-lived client secret and its realtime WebSocket. OpenAI uses a short-lived
 * client secret that carries the session, and WebRTC (the SDP offer goes to /v1/realtime/calls).
 * Gemini uses a single-use token and the Live API WebSocket. Deepgram uses a short-lived JWT
 * from /v1/auth/grant and one Voice Agent WebSocket. No API key leaves the server. Chat stays on
 * whatever OpenAI-compatible provider is configured. Shapes follow the providers' docs as of
 * December 2026, and match the server's src/voice/realtime.ts.
 *
 * Copyright (C) 2026 Arnaud Budkiewicz
 *
 * @package DoormanAi
 */

declare(strict_types=1);

namespace DoormanAi\Core;

defined( 'ABSPATH' ) || exit;

final class Voice {

	public const PROVIDER_XAI      = 'xai';
	public const PROVIDER_OPENAI   = 'openai';
	public const PROVIDER_GEMINI   = 'gemini';
	public const PROVIDER_DEEPGRAM = 'deepgram';
	public const PROVIDER_VAPI     = 'vapi';

	/** @var array<int,string> */
	public const PROVIDERS = array( self::PROVIDER_XAI, self::PROVIDER_OPENAI, self::PROVIDER_GEMINI, self::PROVIDER_DEEPGRAM, self::PROVIDER_VAPI );

	/** The API host each speech-to-speech provider answers on. Voice reuses the chat key on the same host. */
	public const HOSTS = array(
		self::PROVIDER_XAI    => 'api.x.ai',
		self::PROVIDER_OPENAI => 'api.openai.com',
		self::PROVIDER_GEMINI => 'generativelanguage.googleapis.com',
		self::PROVIDER_VAPI   => 'api.vapi.ai',
	);

	/** wp-config.php constants for a voice key of its own, when chat is on another provider. */
	public const OPENAI_KEY_CONSTANT = 'DOORMAN_AI_OPENAI_API_KEY';
	public const GEMINI_KEY_CONSTANT = 'DOORMAN_AI_GEMINI_API_KEY';
	public const VAPI_KEY_CONSTANT   = 'DOORMAN_AI_VAPI_API_KEY';

	public const VAPI_API_URL     = 'https://api.vapi.ai/call';
	public const VAPI_SAMPLE_RATE = 24000;
	public const VAPI_MAX_SECONDS = 43200;

	/** Vapi language models and the provider that serves each. A call composes its own transcriber, model and voice. */
	public const VAPI_MODELS = array(
		'gpt-4.1-mini'      => 'openai',
		'gpt-4o-mini'       => 'openai',
		'gpt-5.4-mini'      => 'openai',
		'claude-haiku-5-5'  => 'anthropic',
		'claude-sonnet-5-5' => 'anthropic',
		'gemini-3.5-flash'  => 'google',
		'grok-4.3'          => 'xai',
	);
	public const VAPI_VOICES = array( 'Clara', 'Elliot', 'Emma', 'Godfrey', 'Kai', 'Layla', 'Naina', 'Neil', 'Nico', 'Sagar', 'Savannah', 'Sid' );

	public const DEFAULT_VAPI_MODEL = 'gpt-5.4-mini';

	/**
	 * Vapi models that stop working on a date, with the model a call uses from then on. Vapi retires
	 * gpt-4.1-mini and gpt-4o-mini on January 14, 2027: https://docs.vapi.ai/migrating-from-gpt-4-1
	 */
	public const VAPI_RETIREMENTS = array(
		'gpt-4.1-mini' => array( '2027-01-14', 'gpt-5.4-mini' ),
		'gpt-4o-mini'  => array( '2027-01-14', 'gpt-5.4-mini' ),
	);

	/** Read-only key check: lists at most one assistant and never creates a call. */
	public const VAPI_CHECK_URL = 'https://api.vapi.ai/assistant?limit=1';
	public const DEFAULT_VAPI_VOICE = 'Clara';

	/** Vapi calls have no live search or actions, so the agent sends those tasks to the chat. */
	public const VAPI_NOTE = "\nOnly use supplied business information. No live search or actions are available. Never collect contact details or claim to submit requests. Refer visitors to website chat for these tasks.";

	public const OPENAI_SECRETS_URL = 'https://api.openai.com/v1/realtime/client_secrets';
	public const OPENAI_CALLS_URL   = 'https://api.openai.com/v1/realtime/calls';
	public const OPENAI_TRANSCRIBE  = 'gpt-transcribe';
	public const GEMINI_TOKEN_URL   = 'https://generativelanguage.googleapis.com/v1beta/auth_tokens';
	public const GEMINI_LIVE_URL    = 'wss://generativelanguage.googleapis.com/ws/google.ai.generativelanguage.v1beta.GenerativeService.BidiGenerateContentConstrained';
	public const GEMINI_INPUT_RATE  = 16000;

	public const DEFAULT_OPENAI_MODEL = 'gpt-realtime-2.1';
	public const DEFAULT_OPENAI_VOICE = 'marin';
	public const DEFAULT_GEMINI_MODEL = 'gemini-3.8-live';
	public const DEFAULT_GEMINI_VOICE = 'Kore';

	/** wp-config.php constant for the Deepgram API key. When defined, the settings field is hidden. */
	public const KEY_CONSTANT = 'DOORMAN_AI_DEEPGRAM_API_KEY';

	public const GRANT_URL = 'https://api.deepgram.com/v1/auth/grant';
	public const GRANT_TTL = 30;

	/** Matches the widget's microphone and playback rate. */
	public const SAMPLE_RATE = 24000;

	/** Managed LLMs reject a longer system prompt. A custom endpoint does not. */
	public const PROMPT_LIMIT   = 25000;
	// The widget's notes for a Deepgram call: show_on_page (about 300) and the recap of the conversation so far
	// (at most 1,500 of quoted text, plus labels and framing).
	public const NOTE_ROOM      = 2500;
	public const GREETING_LIMIT = 500;

	/** Kept at the end of a capped prompt so the voice agent still knows it can search the site. */
	public const SEARCH_NOTE = "\n\nUse the search_site tool to look up anything the site information above doesn't answer.";

	public const DEFAULT_LISTEN         = 'nova-3';
	public const DEFAULT_THINK_PROVIDER = 'open_ai';
	public const DEFAULT_THINK_MODEL    = 'gpt-6-luna';

	/**
	 * Deepgram-managed OpenAI think models that OpenAI shuts down on January 14, 2027. OpenAI names
	 * gpt-6-luna as the replacement (developers.openai.com/api/docs/deprecations), and Deepgram lists
	 * it as a managed open_ai model. Value: shutdown date (UTC) and replacement.
	 *
	 * @var array<string,array{0:string,1:string}>
	 */
	public const THINK_RETIREMENTS = array(
		'gpt-4o-mini'  => array( '2027-01-14', 'gpt-6-luna' ),
		'gpt-4.1-mini' => array( '2027-01-14', 'gpt-6-luna' ),
		'gpt-4o'       => array( '2027-01-14', 'gpt-6-luna' ),
		'gpt-4.1'      => array( '2027-01-14', 'gpt-6-luna' ),
	);
	public const DEFAULT_SPEAK          = 'aura-2-thalia-en';

	/** @var array<string,string> Region code => Voice Agent WebSocket URL. Empty is the global endpoint. */
	public const REGIONS = array(
		''   => 'wss://agent.deepgram.com/v1/agent/converse',
		'us' => 'wss://api.us.deepgram.com/v1/agent/converse',
		'eu' => 'wss://api.eu.deepgram.com/v1/agent/converse',
		'au' => 'wss://api.au.deepgram.com/v1/agent/converse',
		'in' => 'wss://api.in.deepgram.com/v1/agent/converse',
	);

	/** @var array<int,string> */
	public const THINK_PROVIDERS = array( 'open_ai', 'anthropic', 'google', 'groq', 'nvidia', 'deepgram' );

	/** xai, openai, gemini or deepgram. Anything else is xAI, including a missing value from an older install. */
	public static function provider( string $value ): string {
		$value = strtolower( trim( $value ) );
		return in_array( $value, self::PROVIDERS, true ) ? $value : self::PROVIDER_XAI;
	}

	/**
	 * The key a speech-to-speech provider uses: the chat key when chat is on that provider's host,
	 * otherwise its own key. xAI voice has no key of its own: it needs chat on xAI.
	 */
	public static function realtimeKey( string $provider, string $chatHost, string $chatKey, string $ownKey ): string {
		$provider = self::provider( $provider );
		if ( self::PROVIDER_DEEPGRAM === $provider ) {
			return '';
		}
		if ( strtolower( $chatHost ) === self::HOSTS[ $provider ] ) {
			return trim( $chatKey );
		}
		return self::PROVIDER_XAI === $provider ? '' : trim( $ownKey );
	}

	/**
	 * Whether voice can be offered, before the site's own HTTPS check.
	 * xAI needs its chat key and https://api.x.ai. OpenAI and Gemini use the chat key when chat is on
	 * the same provider, and their own key otherwise. Deepgram needs only its own key.
	 */
	public static function ready( string $provider, bool $enabled, string $chatKey, string $chatHost, string $deepgramKey, string $ownKey = '' ): bool {
		if ( ! $enabled ) {
			return false;
		}
		if ( self::PROVIDER_DEEPGRAM === self::provider( $provider ) ) {
			return '' !== trim( $deepgramKey );
		}
		return '' !== self::realtimeKey( $provider, $chatHost, $chatKey, $ownKey );
	}

	/** The constant's name when wp-config.php defines it. */
	public static function constantName(): ?string {
		return defined( self::KEY_CONSTANT ) ? self::KEY_CONSTANT : null;
	}

	/**
	 * The Deepgram key to use. A defined constant wins, even when it is empty, so a
	 * wp-config.php value is never mixed with one saved in the database.
	 */
	public static function apiKey( ?string $fromConstant, string $stored ): string {
		return null !== $fromConstant ? $fromConstant : $stored;
	}

	public static function thinkProvider( string $value ): string {
		$value = strtolower( trim( $value ) );
		return in_array( $value, self::THINK_PROVIDERS, true ) ? $value : self::DEFAULT_THINK_PROVIDER;
	}

	/** Unknown regions use the global endpoint. */
	public static function region( string $value ): string {
		$value = strtolower( trim( $value ) );
		return array_key_exists( $value, self::REGIONS ) ? $value : '';
	}

	public static function websocket( string $region ): string {
		return self::REGIONS[ self::region( $region ) ];
	}

	/**
	 * The custom think address when this provider will actually use it.
	 * Deepgram's own think provider rejects an endpoint.
	 */
	public static function effectiveEndpoint( string $thinkProvider, string $url ): string {
		if ( self::PROVIDER_DEEPGRAM === self::thinkProvider( $thinkProvider ) ) {
			return '';
		}
		return self::httpsUrl( $url );
	}

	/**
	 * Caps a managed prompt and keeps the site-search note when it is already on the end. It leaves NOTE_ROOM
	 * free under Deepgram's limit, for what the widget adds: the show-on-page note and the conversation so far.
	 */
	public static function capPrompt( string $prompt, bool $managed ): string {
		$limit = self::PROMPT_LIMIT - self::NOTE_ROOM;
		if ( ! $managed || mb_strlen( $prompt ) <= $limit ) {
			return $prompt;
		}
		$note = self::SEARCH_NOTE;
		if ( str_ends_with( $prompt, $note ) && mb_strlen( $note ) < $limit ) {
			return rtrim( mb_substr( $prompt, 0, $limit - mb_strlen( $note ) ) ) . $note;
		}
		return mb_substr( $prompt, 0, $limit );
	}

	/** An https URL with a host and no userinfo, or empty when it is not one. A fragment is dropped. */
	public static function httpsUrl( string $url ): string {
		$url = trim( preg_replace( '/#.*$/', '', trim( $url ) ) ?? '' );
		if ( '' === $url ) {
			return '';
		}
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || ! isset( $parts['scheme'], $parts['host'] ) || '' === $parts['host'] ) {
			return '';
		}
		if ( 'https' !== strtolower( (string) $parts['scheme'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return '';
		}
		return $url;
	}

	/**
	 * POST /v1/auth/grant. The key is the Token header, never the body.
	 *
	 * @return array{url:string,headers:array<string,string>,body:array{ttl_seconds:int}}
	 */
	public static function grantRequest( string $apiKey ): array {
		return array(
			'url'     => self::GRANT_URL,
			'headers' => array( 'Authorization' => 'Token ' . $apiKey ),
			'body'    => array( 'ttl_seconds' => self::GRANT_TTL ),
		);
	}

	/**
	 * The JWT from a grant response, or null when the provider refused or omitted it.
	 *
	 * @param array{status?:int,body?:string}|null $response
	 */
	public static function grantToken( ?array $response ): ?string {
		if ( ! is_array( $response ) || 200 !== (int) ( $response['status'] ?? 0 ) ) {
			return null;
		}
		$body  = json_decode( (string) ( $response['body'] ?? '' ), true );
		$token = is_array( $body ) ? ( $body['access_token'] ?? null ) : null;
		return is_string( $token ) && '' !== $token ? $token : null;
	}

	/**
	 * The OpenAI realtime session. It goes into the client secret, so the model and voice are fixed
	 * before the browser connects. The widget sends it again, without the model, with its own tools added.
	 *
	 * @param array<string,mixed> $args
	 * @return array<string,mixed>
	 */
	public static function openaiSession( array $args ): array {
		$model = trim( (string) ( $args['voice_model'] ?? '' ) );
		$voice = trim( (string) ( $args['voice_name'] ?? '' ) );
		return array(
			'type'         => 'realtime',
			'model'        => '' !== $model ? $model : self::DEFAULT_OPENAI_MODEL,
			'instructions' => (string) ( $args['instructions'] ?? '' ),
			'audio'        => array(
				'input'  => array(
					'transcription'  => array( 'model' => self::OPENAI_TRANSCRIBE ),
					'turn_detection' => array( 'type' => 'server_vad' ),
				),
				'output' => array( 'voice' => '' !== $voice ? $voice : self::DEFAULT_OPENAI_VOICE ),
			),
			'tools'        => is_array( $args['tools'] ?? null ) ? array_values( $args['tools'] ) : array(),
		);
	}

	/**
	 * The client secret request for OpenAI. The key is the Authorization header, never the body.
	 *
	 * @param array<string,mixed> $session
	 * @return array{url:string,headers:array<string,string>,body:array<string,mixed>}
	 */
	public static function openaiSecretRequest( string $apiKey, array $session ): array {
		return array(
			'url'     => self::OPENAI_SECRETS_URL,
			'headers' => array( 'Authorization' => 'Bearer ' . $apiKey ),
			'body'    => array(
				'expires_after' => array(
					'anchor'  => 'created_at',
					'seconds' => 120,
				),
				'session'       => (object) $session,
			),
		);
	}

	/**
	 * A Gemini token for one session: it must start within a minute and lasts the call and a minute.
	 * It isn't locked to a setup: a locked token fixes every setup field, and the widget adds its own
	 * tools and notes, so the widget sends the whole setup itself.
	 *
	 * @return array{url:string,headers:array<string,string>,body:array<string,mixed>}
	 */
	public static function geminiTokenRequest( string $apiKey, int $maxSeconds, int $now ): array {
		return array(
			'url'     => self::GEMINI_TOKEN_URL,
			'headers' => array( 'x-goog-api-key' => $apiKey ),
			'body'    => array(
				'uses'                 => 1,
				'expireTime'           => gmdate( 'Y-m-d\TH:i:s\Z', $now + $maxSeconds + 60 ),
				'newSessionExpireTime' => gmdate( 'Y-m-d\TH:i:s\Z', $now + 60 ),
			),
		);
	}

	/**
	 * The Gemini token (`name`), or null.
	 *
	 * @param array{status?:int,body?:string}|null $response
	 */
	public static function geminiToken( ?array $response ): ?string {
		if ( ! is_array( $response ) || 200 !== (int) ( $response['status'] ?? 0 ) ) {
			return null;
		}
		$body  = json_decode( (string) ( $response['body'] ?? '' ), true );
		$token = is_array( $body ) ? ( $body['name'] ?? null ) : null;
		return is_string( $token ) && '' !== $token ? $token : null;
	}

	/**
	 * The xAI realtime client secret (`value`), or null. OpenAI's client secret has the same shape.
	 *
	 * @param array{status?:int,body?:string}|null $response
	 */
	public static function xaiToken( ?array $response ): ?string {
		if ( ! is_array( $response ) || 200 !== (int) ( $response['status'] ?? 0 ) ) {
			return null;
		}
		$body  = json_decode( (string) ( $response['body'] ?? '' ), true );
		$token = is_array( $body ) ? ( $body['value'] ?? null ) : null;
		return is_string( $token ) && '' !== $token ? $token : null;
	}

	/**
	 * The request that creates one Vapi web call, or null for a model or voice that is not offered.
	 * No saved assistant, telephone number or visitor-chosen destination: the call carries only the site's
	 * instructions. Recording, logging and transcripts are off, and no tools are sent.
	 *
	 * @param array<string,mixed> $args `api_key`, `voice_model`, `voice_name`, `instructions`, `greeting`, `max_seconds`.
	 * @return array{url:string,headers:array<string,string>,body:array<string,mixed>}|null
	 */
	public static function vapiRequest( array $args ): ?array {
		$key     = trim( (string) ( $args['api_key'] ?? '' ) );
		$model   = self::vapiModel( (string) ( $args['voice_model'] ?? '' ), (int) ( $args['now'] ?? time() ) );
		$voice   = (string) ( $args['voice_name'] ?? '' );
		$seconds = (int) ( $args['max_seconds'] ?? 0 );
		if ( '' === $key || ! isset( self::VAPI_MODELS[ $model ] ) || ! in_array( $voice, self::VAPI_VOICES, true ) || $seconds < 10 ) {
			return null;
		}
		$greeting = mb_substr( trim( (string) ( $args['greeting'] ?? '' ) ), 0, 500 );
		return array(
			'url'     => self::VAPI_API_URL,
			'headers' => array( 'Authorization' => 'Bearer ' . $key ),
			'body'    => array(
				'assistant' => array(
					'firstMessage'       => '' !== $greeting ? $greeting : 'Hello! How can I help?',
					'maxDurationSeconds' => min( $seconds, self::VAPI_MAX_SECONDS ),
					'transcriber'        => array( 'provider' => 'deepgram', 'model' => 'nova-3', 'language' => 'multi' ),
					'model'              => array(
						'provider' => self::VAPI_MODELS[ $model ],
						'model'    => $model,
						'messages' => array( array( 'role' => 'system', 'content' => (string) ( $args['instructions'] ?? '' ) . self::VAPI_NOTE ) ),
					),
					'voice'              => array( 'provider' => 'vapi', 'version' => '2', 'voiceId' => $voice, 'cachingEnabled' => false ),
					'clientMessages'     => array( 'transcript', 'speech-update', 'user-interrupted', 'status-update', 'hang' ),
					'serverMessages'     => array(),
					'artifactPlan'       => array(
						'recordingEnabled'          => false,
						'videoRecordingEnabled'     => false,
						'loggingEnabled'            => false,
						'fullMessageHistoryEnabled' => false,
						'transcriptPlan'            => array( 'enabled' => false ),
					),
				),
				'transport' => array(
					'provider'    => 'vapi.websocket',
					'audioFormat' => array( 'format' => 'pcm_s16le', 'container' => 'raw', 'sampleRate' => self::VAPI_SAMPLE_RATE ),
				),
			),
		);
	}

	/**
	 * The call's WebSocket address from Vapi's answer. Null unless it is a web socket call on a
	 * vapi.ai host, and never an address that carries the private key.
	 *
	 * @param array<string,mixed>|null $response
	 */
	public static function vapiUrl( ?array $response, string $apiKey ): ?string {
		if ( ! is_array( $response ) || ! in_array( (int) ( $response['status'] ?? 0 ), array( 200, 201 ), true ) ) {
			return null;
		}
		$json      = json_decode( (string) ( $response['body'] ?? '' ), true );
		$transport = is_array( $json ) && is_array( $json['transport'] ?? null ) ? $json['transport'] : array();
		$url       = $transport['websocketCallUrl'] ?? null;
		$apiKey    = trim( $apiKey );
		if ( 'vapi.websocket' !== ( $transport['provider'] ?? null ) || ! is_string( $url )
			|| 1 !== preg_match( '#^wss://(?:[a-z0-9-]+\.)+vapi\.ai/[^\s\\\\\#]+$#i', $url )
			|| ( '' !== $apiKey && str_contains( $url, $apiKey ) ) ) {
			return null;
		}
		return $url;
	}

	/**
	 * What the widget needs to open the call. An xAI payload keeps the original keys
	 * (`url`, `token`, `max_seconds`, `session`). Deepgram adds `provider`, `protocols`, and `settings`.
	 * OpenAI and Gemini add `provider`; Gemini sends `setup` and its rates, and its token is in `url`.
	 *
	 * @param array<string,mixed> $args
	 * @return array<string,mixed>
	 */
	public static function clientConfig( array $args ): array {
		$minutes = 60 * max( 1, (int) ( $args['max_minutes'] ?? 5 ) );
		$token   = (string) ( $args['token'] ?? '' );
		if ( self::PROVIDER_DEEPGRAM === self::provider( (string) ( $args['provider'] ?? '' ) ) ) {
			return array(
				'provider'    => self::PROVIDER_DEEPGRAM,
				'url'         => self::websocket( (string) ( $args['region'] ?? '' ) ),
				'token'       => $token,
				'protocols'   => array( 'bearer', $token ),
				'max_seconds' => $minutes,
				'settings'    => self::settings( $args ),
			);
		}
		$provider = self::provider( (string) ( $args['provider'] ?? '' ) );
		if ( self::PROVIDER_VAPI === $provider ) {
			// The token is the call's own WebSocket address. The private key never leaves the server.
			return array(
				'provider'    => self::PROVIDER_VAPI,
				'url'         => $token,
				'max_seconds' => min( $minutes, self::VAPI_MAX_SECONDS ),
				'sample_rate' => self::VAPI_SAMPLE_RATE,
			);
		}
		if ( self::PROVIDER_OPENAI === $provider ) {
			$session = self::openaiSession( $args );
			unset( $session['model'] ); // Fixed by the client secret.
			return array(
				'provider'    => self::PROVIDER_OPENAI,
				'url'         => self::OPENAI_CALLS_URL,
				'token'       => $token,
				'max_seconds' => $minutes,
				'session'     => $session,
			);
		}
		if ( self::PROVIDER_GEMINI === $provider ) {
			$model = trim( (string) ( $args['voice_model'] ?? '' ) );
			$model = '' !== $model ? $model : self::DEFAULT_GEMINI_MODEL;
			$voice = trim( (string) ( $args['voice_name'] ?? '' ) );
			return array(
				'provider'    => self::PROVIDER_GEMINI,
				'url'         => self::GEMINI_LIVE_URL . '?access_token=' . rawurlencode( $token ),
				'max_seconds' => $minutes,
				'input_rate'  => self::GEMINI_INPUT_RATE,
				'sample_rate' => self::SAMPLE_RATE,
				'setup'       => array(
					'model'                    => str_starts_with( $model, 'models/' ) ? $model : 'models/' . $model,
					'generationConfig'         => array(
						'responseModalities' => array( 'AUDIO' ),
						'speechConfig'       => array(
							'voiceConfig' => array(
								'prebuiltVoiceConfig' => array( 'voiceName' => '' !== $voice ? $voice : self::DEFAULT_GEMINI_VOICE ),
							),
						),
					),
					'inputAudioTranscription'  => (object) array(),
					'outputAudioTranscription' => (object) array(),
				),
				'session'     => array(
					'instructions' => (string) ( $args['instructions'] ?? '' ),
					'tools'        => is_array( $args['tools'] ?? null ) ? array_values( $args['tools'] ) : array(),
				),
			);
		}
		// xAI voice always uses xAI's own host, whatever chat uses.
		$host = (string) ( $args['chat_host'] ?? '' );
		$host = self::HOSTS[ self::PROVIDER_XAI ] === strtolower( $host ) ? $host : self::HOSTS[ self::PROVIDER_XAI ];
		return array(
			'url'         => 'wss://' . $host . '/v1/realtime?model=' . rawurlencode( (string) ( $args['voice_model'] ?? '' ) ),
			'token'       => $token,
			'max_seconds' => $minutes,
			'session'     => array(
				'voice'          => (string) ( $args['voice_name'] ?? '' ),
				'instructions'   => (string) ( $args['instructions'] ?? '' ),
				'turn_detection' => array( 'type' => 'server_vad' ),
				'audio'          => array(
					'input'  => array(
						'format' => array(
							'type' => 'audio/pcm',
							'rate' => self::SAMPLE_RATE,
						),
					),
					'output' => array(
						'format' => array(
							'type' => 'audio/pcm',
							'rate' => self::SAMPLE_RATE,
						),
					),
				),
				'tools'          => is_array( $args['tools'] ?? null ) ? $args['tools'] : array(),
			),
		);
	}

	/**
	 * The think model a call uses: the saved one, or, from the start of its shutdown date (UTC), the
	 * replacement on the same Deepgram-managed provider. Only open_ai with no custom endpoint moves.
	 * The saved setting is not changed, and nothing here reacts to an error, a timeout or a rate limit.
	 */
	/** The Vapi model a call uses at `$now`: a retired model is sent as its replacement from its date. */
	public static function vapiModel( string $model, int $now ): string {
		$retired = self::VAPI_RETIREMENTS[ $model ] ?? null;
		if ( null === $retired ) {
			return $model;
		}
		$cutoff = strtotime( $retired[0] . 'T00:00:00Z' );
		return false !== $cutoff && $now >= $cutoff ? $retired[1] : $model;
	}

	public static function thinkModel( string $provider, string $model, string $endpoint, int $now ): string {
		$retired = self::THINK_RETIREMENTS[ $model ] ?? null;
		if ( null === $retired || 'open_ai' !== self::thinkProvider( $provider ) || '' !== $endpoint ) {
			return $model;
		}
		$cutoff = strtotime( $retired[0] . 'T00:00:00Z' );
		return false !== $cutoff && $now >= $cutoff ? $retired[1] : $model;
	}

	/**
	 * The Settings message sent after Deepgram's Welcome. Audio is 24 kHz linear16, the same
	 * PCM the widget already records and plays.
	 *
	 * @param array<string,mixed> $args
	 * @return array<string,mixed>
	 */
	public static function settings( array $args ): array {
		$listen = trim( (string) ( $args['listen_model'] ?? '' ) );
		$speak  = trim( (string) ( $args['speak_model'] ?? '' ) );
		$think  = self::thinkProvider( (string) ( $args['think_provider'] ?? '' ) );
		$model  = trim( (string) ( $args['think_model'] ?? '' ) );
		$listen = '' !== $listen ? $listen : self::DEFAULT_LISTEN;
		$speak  = '' !== $speak ? $speak : self::DEFAULT_SPEAK;
		$model  = '' !== $model ? $model : self::DEFAULT_THINK_MODEL;

		$endpoint = self::effectiveEndpoint( $think, (string) ( $args['think_endpoint'] ?? '' ) );
		$model    = self::thinkModel( $think, $model, $endpoint, isset( $args['now'] ) ? (int) $args['now'] : time() );
		$prompt   = self::capPrompt( (string) ( $args['instructions'] ?? '' ), '' === $endpoint );
		$thinkBody = array(
			'provider'  => array(
				'type'  => $think,
				'model' => $model,
			),
			'prompt'    => $prompt,
			'functions' => self::functions( is_array( $args['tools'] ?? null ) ? $args['tools'] : array() ),
		);
		if ( '' !== $endpoint ) {
			// URL only. The site's chat API key is never copied into the visitor session.
			$thinkBody['endpoint'] = array( 'url' => $endpoint );
		}
		$agent = array(
			'listen' => array( 'provider' => self::listenProvider( $listen ) ),
			'think'  => $thinkBody,
			'speak'  => array( 'provider' => self::speakProvider( $speak ) ),
		);
		$greeting = trim( (string) ( $args['greeting'] ?? '' ) );
		if ( '' !== $greeting ) {
			$agent['greeting'] = mb_substr( $greeting, 0, self::GREETING_LIMIT );
		}
		return array(
			'type'  => 'Settings',
			'audio' => array(
				'input'  => array(
					'encoding'    => 'linear16',
					'sample_rate' => self::SAMPLE_RATE,
				),
				'output' => array(
					'encoding'    => 'linear16',
					'sample_rate' => self::SAMPLE_RATE,
					'container'   => 'none',
				),
			),
			'agent' => $agent,
		);
	}

	/**
	 * Deepgram function definitions. The xAI voice schema's top-level `type` is left out.
	 *
	 * @param array<int,mixed> $tools
	 * @return array<int,array<string,mixed>>
	 */
	public static function functions( array $tools ): array {
		$out = array();
		foreach ( $tools as $tool ) {
			if ( ! is_array( $tool ) ) {
				continue;
			}
			$name = trim( (string) ( $tool['name'] ?? '' ) );
			if ( '' === $name ) {
				continue;
			}
			$out[] = array(
				'name'        => $name,
				'description' => (string) ( $tool['description'] ?? '' ),
				'parameters'  => is_array( $tool['parameters'] ?? null ) ? $tool['parameters'] : array( 'type' => 'object', 'properties' => array() ),
			);
		}
		return $out;
	}

	/** @return array<string,string> */
	private static function listenProvider( string $model ): array {
		$provider = array(
			'type'  => 'deepgram',
			'model' => $model,
		);
		if ( str_starts_with( $model, 'flux-' ) ) {
			$provider['version'] = 'v2';
		}
		return $provider;
	}

	/** @return array<string,string> */
	private static function speakProvider( string $model ): array {
		$provider = array(
			'type'  => 'deepgram',
			'model' => $model,
		);
		if ( str_starts_with( $model, 'flux-' ) ) {
			$provider['version'] = 'v2';
		}
		return $provider;
	}
}
