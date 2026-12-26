<?php
/**
 * Documented chat and voice choices for Settings → Doorman.ai.
 *
 * The settings screen and its script both read this list, so a preset, its default,
 * and the Custom escape hatch stay in one place. A saved value that is not in the
 * list is kept: the screen selects Custom and shows the saved text.
 *
 * Chat presets follow the xAI, OpenAI, Anthropic, Meta and Gemini model pages. Gemini
 * chat uses Google's OpenAI-compatible address. OpenAI and Gemini voice models and voices follow
 * the Realtime client secret reference and the Live API and speech generation pages. Deepgram think models are the managed
 * ids published at https://agent.deepgram.com/v1/agent/settings/think/models . Speech
 * and speak choices are the documented Voice Agent listen models and a curated set of
 * Aura-2 and Flux voices. xAI voices are the five documented realtime voices.
 *
 * These are the bundled lists. Once a day the plugin also asks each provider whose key is saved
 * for its current models and voices (see CatalogFeed), and useFetched() adds the new ones after
 * the bundled entries. A provider that can't be reached keeps the bundled list.
 *
 * Copyright (C) 2026 Arnaud Budkiewicz
 *
 * @package DoormanAi
 */

declare(strict_types=1);

namespace DoormanAi\Core;

defined( 'ABSPATH' ) || exit;

final class ProviderCatalog {

	/** Sentinel posted by the Custom… option. It is never stored as a model id. */
	public const CUSTOM = '__custom__';

	/**
	 * Lists a provider refresh can add to, keyed by name, as CatalogFeed returns them.
	 *
	 * @var array<string,array<string,string>>
	 */
	private static array $fetched = array();

	/**
	 * Adds the lists the providers published on the last refresh. Entries the bundled list
	 * already has keep their bundled label; new ones follow, in the provider's order.
	 *
	 * @param array<string,mixed> $lists
	 */
	public static function useFetched( array $lists ): void {
		$clean = array();
		foreach ( $lists as $name => $list ) {
			if ( ! is_string( $name ) || ! is_array( $list ) ) {
				continue;
			}
			foreach ( $list as $id => $label ) {
				if ( is_string( $id ) || is_int( $id ) ) {
					$clean[ $name ][ (string) $id ] = is_string( $label ) && '' !== $label ? $label : (string) $id;
				}
			}
		}
		self::$fetched = $clean;
	}

	/** @return array<string,string> one fetched list, empty when nothing was fetched */
	public static function fetched( string $name ): array {
		return self::$fetched[ $name ] ?? array();
	}

	/**
	 * @param array<string,string> $bundled
	 * @return array<string,string>
	 */
	private static function withFetched( array $bundled, string $name ): array {
		return $bundled + self::fetched( $name );
	}

	/** The id of a published TTS model to read a voice sample with, or $fallback. */
	public static function previewModel( string $name, string $fallback ): string {
		$id = array_key_first( self::fetched( $name ) );
		return is_string( $id ) && '' !== $id ? $id : $fallback;
	}

	/** Deepgram's own recorded sample for a voice, when it published one. */
	public static function deepgramSample( string $voice ): string {
		return self::fetched( 'deepgram_samples' )[ $voice ] ?? '';
	}

	public const CHAT_XAI    = 'xai';
	public const CHAT_OPENAI = 'openai';
	public const CHAT_ANTHROPIC = 'anthropic';
	public const CHAT_META = 'meta';
	public const CHAT_GEMINI = 'gemini';
	public const CHAT_CUSTOM = 'custom';

	public const XAI_BASE    = 'https://api.x.ai/v1';
	public const OPENAI_BASE = 'https://api.openai.com/v1';
	public const ANTHROPIC_BASE = 'https://api.anthropic.com/v1';
	public const META_BASE = 'https://api.meta.ai/v1';
	public const GEMINI_BASE = 'https://generativelanguage.googleapis.com/v1beta/openai';

	public const XAI_CONSOLE    = 'https://console.x.ai/';
	public const OPENAI_CONSOLE = 'https://platform.openai.com/api-keys';
	public const META_CONSOLE = 'https://dev.meta.ai/';
	public const GEMINI_CONSOLE = 'https://aistudio.google.com/apikey';

	/**
	 * @return array<string,array{label:string,base_url:string,console:string,console_label:string,default_model:string,models:array<string,string>}>
	 */
	public static function chatProviders(): array {
		return array(
			self::CHAT_XAI    => array(
				'label'          => 'xAI (Grok)',
				'base_url'       => self::XAI_BASE,
				'console'        => self::XAI_CONSOLE,
				'console_label'  => 'console.x.ai',
				'default_model'  => 'grok-4.7',
				'models'         => self::withFetched(
					array(
						'grok-4.7' => 'grok-4.7 — flagship chat model',
					),
					'chat_xai'
				),
			),
			self::CHAT_OPENAI => array(
				'label'          => 'OpenAI',
				'base_url'       => self::OPENAI_BASE,
				'console'        => self::OPENAI_CONSOLE,
				'console_label'  => 'platform.openai.com',
				'default_model'  => 'gpt-6.2-sol',
				'models'         => self::withFetched(
					array(
						'gpt-6.2-sol'   => 'gpt-6.2-sol — go-to model for everyday work',
						'gpt-6.3-astra' => 'gpt-6.3-astra — flagship, for the hardest questions',
						'gpt-6-luna'    => 'gpt-6-luna — for cost-sensitive, high-volume use',
						'gpt-5.5'       => 'gpt-5.5 — previous default',
						'gpt-5.4-mini'  => 'gpt-5.4-mini — mini',
					),
					'chat_openai'
				),
			),
			self::CHAT_GEMINI => array(
				'label'          => 'Google Gemini',
				'base_url'       => self::GEMINI_BASE,
				'console'        => self::GEMINI_CONSOLE,
				'console_label'  => 'aistudio.google.com',
				'default_model'  => 'gemini-3.8-flash',
				'models'         => self::withFetched(
					array(
						'gemini-3.8-flash'      => 'gemini-3.8-flash — most capable Flash',
						'gemini-3.5-flash-lite' => 'gemini-3.5-flash-lite — fastest, lowest cost',
						'gemini-4-argon'        => 'gemini-4-argon — flagship reasoning',
					),
					'chat_gemini'
				),
			),
			self::CHAT_META => array(
				'label'          => 'Meta Muse',
				'base_url'       => self::META_BASE,
				'console'        => self::META_CONSOLE,
				'console_label'  => 'dev.meta.ai',
				'default_model'  => 'muse-spark-1.3',
				'models'         => array(
					'muse-spark-1.3'  => 'muse-spark-1.3 — default',
					'muse-spark-1.2'  => 'muse-spark-1.2',
					'muse-spark-1.1'  => 'muse-spark-1.1',
					'muse-ember-1.1'  => 'muse-ember-1.1 — lightweight',
					'muse-ember-1.0'  => 'muse-ember-1.0',
					'muse-wonder-1.0' => 'muse-wonder-1.0 — complex reasoning',
				),
			),
			self::CHAT_ANTHROPIC => array(
				'label'          => 'Anthropic Claude',
				'base_url'       => self::ANTHROPIC_BASE,
				'console'        => 'https://platform.claude.com/settings/keys',
				'console_label'  => 'platform.claude.com',
				'default_model'  => 'claude-haiku-5-5',
				'models'         => array(
					'claude-haiku-5-5'  => 'Claude Haiku 5.5 — default',
					'claude-sonnet-5-5' => 'Claude Sonnet 5.5',
					'claude-opus-5-5'   => 'Claude Opus 5.5',
				),
			),
			self::CHAT_CUSTOM => array(
				'label'          => 'Custom OpenAI-compatible',
				'base_url'       => '',
				'console'        => '',
				'console_label'  => '',
				'default_model'  => '',
				'models'         => array(),
			),
		);
	}

	/** xAI, OpenAI, Gemini, or custom. Comparison ignores case and a trailing slash. */
	public static function chatProviderId( string $baseUrl ): string {
		$normal = self::normalizeBaseUrl( $baseUrl );
		foreach ( self::chatProviders() as $id => $provider ) {
			if ( '' !== $provider['base_url'] && $normal === self::normalizeBaseUrl( $provider['base_url'] ) ) {
				return $id;
			}
		}
		return self::CHAT_CUSTOM;
	}

	public static function normalizeBaseUrl( string $url ): string {
		return strtolower( rtrim( trim( $url ), '/' ) );
	}

	/** @return array<string,string> */
	public static function chatModels( string $providerId ): array {
		$providers = self::chatProviders();
		return $providers[ $providerId ]['models'] ?? array();
	}

	public static function chatDefaultModel( string $providerId ): string {
		$providers = self::chatProviders();
		return $providers[ $providerId ]['default_model'] ?? '';
	}

	/** @return array<string,string> Documented xAI realtime voices, then the ones xAI lists. `eve` is the default. */
	public static function xaiVoices(): array {
		return self::withFetched(
			array(
				'eve' => 'eve — energetic, upbeat',
				'ara' => 'ara — warm, friendly',
				'rex' => 'rex — confident, clear',
				'sal' => 'sal — smooth, balanced',
				'leo' => 'leo — authoritative, strong',
			),
			'xai_voices'
		);
	}

	/** @return array<string,string> `grok-voice-latest` is the default. */
	public static function xaiVoiceModels(): array {
		return self::withFetched(
			array(
				'grok-voice-latest' => 'grok-voice-latest — default, tracks the current voice model',
				'grok-voice-3.0'    => 'grok-voice-3.0 — Grok Voice 3.0',
			),
			'xai_voice_models'
		);
	}

	/** @return array<string,string> OpenAI Realtime models. `gpt-realtime-2.1` is the default. */
	public static function openaiVoiceModels(): array {
		return self::withFetched(
			array(
				'gpt-realtime-2.1'      => 'gpt-realtime-2.1 — default, reasoning with tool use',
				'gpt-realtime-2.1-mini' => 'gpt-realtime-2.1-mini — lower cost',
				'gpt-realtime-1.5'      => 'gpt-realtime-1.5 — audio in, audio out',
			),
			'openai_voice_models'
		);
	}

	/** @return array<string,string> OpenAI Realtime voices. `marin` is the default. */
	public static function openaiVoices(): array {
		$out = array();
		foreach ( array( 'marin', 'cedar', 'alloy', 'ash', 'ballad', 'coral', 'echo', 'sage', 'shimmer', 'verse' ) as $voice ) {
			$out[ $voice ] = 'marin' === $voice ? 'marin — default' : $voice;
		}
		return $out;
	}

	/** @return array<string,string> Gemini Live models. `gemini-3.8-live` is the default. */
	public static function geminiVoiceModels(): array {
		return self::withFetched(
			array(
				'gemini-3.8-live'                   => 'gemini-3.8-live — default, low-latency voice agent',
				'gemini-3.8-live-extended-thinking' => 'gemini-3.8-live-extended-thinking — more reasoning',
			),
			'gemini_voice_models'
		);
	}

	/**
	 * Gemini's 30 prebuilt voices, from the speech generation page, then any Gemini lists. `Kore` is the default.
	 *
	 * @return array<string,string>
	 */
	public static function geminiVoices(): array {
		$styles = array(
			'Kore'          => 'firm (default)',
			'Puck'          => 'upbeat',
			'Zephyr'        => 'bright',
			'Charon'        => 'informative',
			'Fenrir'        => 'excitable',
			'Leda'          => 'youthful',
			'Orus'          => 'firm',
			'Aoede'         => 'breezy',
			'Callirrhoe'    => 'easy-going',
			'Autonoe'       => 'bright',
			'Enceladus'     => 'breathy',
			'Iapetus'       => 'clear',
			'Umbriel'       => 'easy-going',
			'Algieba'       => 'smooth',
			'Despina'       => 'smooth',
			'Erinome'       => 'clear',
			'Algenib'       => 'gravelly',
			'Rasalgethi'    => 'informative',
			'Laomedeia'     => 'upbeat',
			'Achernar'      => 'soft',
			'Alnilam'       => 'firm',
			'Schedar'       => 'even',
			'Gacrux'        => 'mature',
			'Pulcherrima'   => 'forward',
			'Achird'        => 'friendly',
			'Zubenelgenubi' => 'casual',
			'Sadachbia'     => 'lively',
			'Sadaltager'    => 'knowledgeable',
			'Vindemiatrix'  => 'gentle',
			'Sulafat'       => 'warm',
		);
		$out = array();
		foreach ( $styles as $voice => $style ) {
			$out[ $voice ] = $voice . ' — ' . $style;
		}
		return self::withFetched( $out, 'gemini_voices' );
	}

	/** @return array<string,string> Deepgram listen models. `nova-3` is the default. */
	public static function listenModels(): array {
		return self::withFetched(
			array(
				'nova-3'          => 'nova-3 — default speech model',
				'nova-2'          => 'nova-2',
				'flux-general-en' => 'flux-general-en — Flux, uses the v2 API',
			),
			'deepgram_listen'
		);
	}

	/**
	 * Deepgram-managed think models, keyed by provider id.
	 * The default for `open_ai` is `gpt-6-luna`, which is also Voice::DEFAULT_THINK_MODEL. The models in
	 * Voice::THINK_RETIREMENTS stay listed so a saved choice still shows, marked with their shutdown date.
	 *
	 * @return array<string,array{default:string,models:array<string,string>}>
	 */
	public static function think(): array {
		return self::thinkWithFetched( array(
			'open_ai'   => array(
				'default' => 'gpt-6-luna',
				'models'  => array(
					'gpt-6-luna'    => 'GPT-6 Luna (gpt-6-luna)',
					'gpt-6.1-terra' => 'GPT-6.1 Terra (gpt-6.1-terra)',
					'gpt-5.6-terra' => 'GPT-5.6 Terra (gpt-5.6-terra)',
					'gpt-5.6-luna'  => 'GPT-5.6 Luna (gpt-5.6-luna)',
					'gpt-5.5'       => 'GPT-5.5 (gpt-5.5)',
					'gpt-5.4'       => 'GPT-5.4 (gpt-5.4)',
					'gpt-5.4-mini'  => 'GPT-5.4 mini (gpt-5.4-mini)',
					'gpt-5.4-nano'  => 'GPT-5.4 nano (gpt-5.4-nano)',
					'gpt-5.2'       => 'GPT-5.2 (gpt-5.2)',
					'gpt-5.1'       => 'GPT-5.1 (gpt-5.1)',
					'gpt-4.1'       => 'GPT-4.1 (gpt-4.1), shuts down Jan 14, 2027',
					'gpt-4.1-mini'  => 'GPT-4.1 mini (gpt-4.1-mini), shuts down Jan 14, 2027',
					'gpt-4o'        => 'GPT-4o (gpt-4o), shuts down Jan 14, 2027',
					'gpt-4o-mini'   => 'GPT-4o mini (gpt-4o-mini), shuts down Jan 14, 2027',
				),
			),
			'anthropic' => array(
				'default' => 'claude-haiku-4-5',
				'models'  => array(
					'claude-haiku-4-5'  => 'Claude Haiku 4.5 (claude-haiku-4-5)',
					'claude-haiku-5-5'  => 'Claude Haiku 5.5 (claude-haiku-5-5)',
					'claude-sonnet-4-6' => 'Claude Sonnet 4.6 (claude-sonnet-4-6)',
					'claude-sonnet-5'   => 'Claude Sonnet 5 (claude-sonnet-5)',
					'claude-sonnet-5-5' => 'Claude Sonnet 5.5 (claude-sonnet-5-5)',
				),
			),
			'google'    => array(
				'default' => 'gemini-3.5-flash',
				'models'  => array(
					'gemini-3.5-flash'      => 'Gemini 3.5 Flash (gemini-3.5-flash)',
					'gemini-3.8-flash'      => 'Gemini 3.8 Flash (gemini-3.8-flash)',
					'gemini-3.6-flash'      => 'Gemini 3.6 Flash (gemini-3.6-flash)',
					'gemini-3.5-flash-lite' => 'Gemini 3.5 Flash Lite (gemini-3.5-flash-lite)',
					'gemini-3.1-pro-preview' => 'Gemini 3.1 Pro Preview (gemini-3.1-pro-preview)',
					'gemini-3.1-flash-lite' => 'Gemini 3.1 Flash Lite (gemini-3.1-flash-lite)',
					'gemini-3-flash-preview' => 'Gemini 3.0 Flash Preview (gemini-3-flash-preview)',
					'gemini-2.5-flash-lite' => 'Gemini 2.5 Flash Lite (gemini-2.5-flash-lite)',
				),
			),
			'groq'      => array(
				'default' => 'openai/gpt-oss-20b',
				'models'  => array(
					'openai/gpt-oss-20b' => 'GPT OSS 20B (openai/gpt-oss-20b)',
				),
			),
			'nvidia'    => array(
				'default' => 'nvidia/nemotron-3.5-lightning-30b-a3b',
				'models'  => array(
					'nvidia/nemotron-3.5-lightning-30b-a3b' => 'Nemotron 3.5 Lightning 30B (nvidia/nemotron-3.5-lightning-30b-a3b)',
				),
			),
			'deepgram'  => array(
				'default' => 'think-fast',
				'models'  => array(
					'think-fast'                => 'Think Fast (think-fast)',
					'phonellm-mini-alpha-2-fp8' => 'PhoneLLM Mini (phonellm-mini-alpha-2-fp8)',
				),
			),
		) );
	}

	/** @return array<string,string> */
	public static function thinkModels( string $provider ): array {
		$think = self::think();
		$id    = Voice::thinkProvider( $provider );
		return $think[ $id ]['models'];
	}

	/**
	 * think() with the models Deepgram lists for each provider added.
	 *
	 * @param array<string,array{default:string,models:array<string,string>}> $bundled
	 * @return array<string,array{default:string,models:array<string,string>}>
	 */
	private static function thinkWithFetched( array $bundled ): array {
		foreach ( $bundled as $id => $provider ) {
			$bundled[ $id ]['models'] = self::withFetched( $provider['models'], 'think_' . $id );
		}
		return $bundled;
	}

	public static function thinkDefault( string $provider ): string {
		$think = self::think();
		$id    = Voice::thinkProvider( $provider );
		return $think[ $id ]['default'];
	}

	/**
	 * Aura-2 voices, then Deepgram's English Flux voices, then any voice Deepgram lists.
	 * `aura-2-thalia-en` is the default. Any other Deepgram voice id is still accepted through Custom.
	 *
	 * The Flux voices follow Deepgram's Flux TTS voices page (checked December 20, 2026): its featured
	 * voices first, American male voices at the top, then the other American voices, then the rest.
	 * A Flux voice uses the v2 API, in the Voice Agent too.
	 *
	 * @return array<string,string>
	 */
	public static function speakVoices(): array {
		$out = array(
			'aura-2-thalia-en'    => 'aura-2-thalia-en — clear, confident, energetic',
			'aura-2-andromeda-en' => 'aura-2-andromeda-en — casual, expressive',
			'aura-2-apollo-en'    => 'aura-2-apollo-en — confident, comfortable',
			'aura-2-orion-en'     => 'aura-2-orion-en — approachable, calm',
			'aura-2-arcas-en'     => 'aura-2-arcas-en — natural, smooth, clear',
			'aura-2-luna-en'      => 'aura-2-luna-en — friendly, natural',
			'aura-2-asteria-en'   => 'aura-2-asteria-en — clear, confident, knowledgeable',
			'aura-2-helena-en'    => 'aura-2-helena-en — caring, natural, friendly',
			'aura-2-aries-en'     => 'aura-2-aries-en — warm, energetic',
			'aura-2-athena-en'    => 'aura-2-athena-en — calm, smooth, professional',
			'aura-2-orpheus-en'   => 'aura-2-orpheus-en — professional, clear, confident',
		);
		$described = array(
			'kit'    => 'friendly, energetic, British',
			'alexis' => 'clear, professional, American',
		);
		foreach ( self::fluxVoices() as $name => $voice ) {
			$id          = 'flux-' . $name . '-en';
			$words       = $described[ $name ] ?? ( 'M' === $voice[0] ? 'male' : 'female' ) . ', ' . $voice[1] . ( $voice[2] ? ', featured' : '' );
			$out[ $id ]  = $id . ' — ' . $words . ' (Flux v2)';
		}
		return self::withFetched( $out, 'deepgram_speak' );
	}

	/**
	 * Deepgram's English Flux voices: name => [gender, accent, featured].
	 *
	 * @return array<string,array{0:string,1:string,2:bool}>
	 */
	public static function fluxVoices(): array {
		return array(
			'jordan' => array( 'M', 'American', true ),
			'cole' => array( 'M', 'American', true ),
			'cliff' => array( 'M', 'American', true ),
			'sienna' => array( 'F', 'American', true ),
			'jess' => array( 'F', 'American', true ),
			'heather' => array( 'F', 'American', true ),
			'hannah' => array( 'F', 'American', true ),
			'warren' => array( 'M', 'British', true ),
			'sean' => array( 'M', 'British', true ),
			'florence' => array( 'F', 'British', true ),
			'sasha' => array( 'F', 'American (AAVE)', true ),
			'ross' => array( 'M', 'Australian', true ),
			'tegan' => array( 'F', 'Australian', true ),
			'kai' => array( 'M', 'Singaporean', true ),
			'maeve' => array( 'F', 'Irish', true ),
			'rohan' => array( 'M', 'Indian', true ),
			'alexis' => array( 'F', 'American', false ),
			'alicia' => array( 'F', 'American (Southern)', false ),
			'bree' => array( 'F', 'American', false ),
			'brittany' => array( 'F', 'American', false ),
			'brooke' => array( 'F', 'American', false ),
			'bruce' => array( 'M', 'American', false ),
			'clark' => array( 'M', 'American', false ),
			'denise' => array( 'F', 'American', false ),
			'dennis' => array( 'M', 'American', false ),
			'devon' => array( 'M', 'American (AAVE)', false ),
			'diane' => array( 'F', 'American', false ),
			'donovan' => array( 'M', 'American', false ),
			'drew' => array( 'M', 'American', false ),
			'elijah' => array( 'M', 'American', false ),
			'elise' => array( 'F', 'American', false ),
			'gina' => array( 'F', 'American (Northeast)', false ),
			'haley' => array( 'F', 'American', false ),
			'holly' => array( 'F', 'American', false ),
			'kelsey' => array( 'F', 'American', false ),
			'marcus' => array( 'M', 'American', false ),
			'meghan' => array( 'F', 'American', false ),
			'miles' => array( 'M', 'American', false ),
			'paige' => array( 'F', 'American', false ),
			'russ' => array( 'M', 'American', false ),
			'steve' => array( 'M', 'American', false ),
			'tara' => array( 'F', 'American', false ),
			'vanessa' => array( 'F', 'American (AAVE)', false ),
			'wade' => array( 'M', 'American', false ),
			'wes' => array( 'M', 'American', false ),
			'aisha' => array( 'F', 'Hausa accent', false ),
			'alma' => array( 'F', 'Bosnian accent', false ),
			'ama' => array( 'F', 'Twi accent', false ),
			'aruzhan' => array( 'F', 'Kazakh accent', false ),
			'ayana' => array( 'F', 'Kazakh accent', false ),
			'bukola' => array( 'F', 'Yoruba accent', false ),
			'claire' => array( 'F', 'British', false ),
			'colin' => array( 'M', 'British', false ),
			'conor' => array( 'M', 'Irish', false ),
			'dawit' => array( 'M', 'Amharic accent', false ),
			'deepak' => array( 'M', 'Hindi accent', false ),
			'drita' => array( 'F', 'Albanian accent', false ),
			'elmarie' => array( 'F', 'Afrikaans accent', false ),
			'farah' => array( 'F', 'Haitian Creole accent', false ),
			'gemma' => array( 'F', 'British', false ),
			'giorgio' => array( 'M', 'Italian accent', false ),
			'gunel' => array( 'F', 'Azerbaijani accent', false ),
			'hal' => array( 'M', 'Canadian', false ),
			'hao' => array( 'M', 'Mandarin accent', false ),
			'harpreet' => array( 'F', 'Punjabi accent', false ),
			'harriet' => array( 'F', 'British', false ),
			'hendrik' => array( 'M', 'South African', false ),
			'hoa' => array( 'F', 'Vietnamese accent', false ),
			'ingrid' => array( 'F', 'German accent', false ),
			'jack' => array( 'M', 'British', false ),
			'jamila' => array( 'F', 'Hausa accent', false ),
			'jiayi' => array( 'F', 'Singaporean', false ),
			'kamran' => array( 'M', 'Farsi accent', false ),
			'karim' => array( 'M', 'Arabic accent', false ),
			'katya' => array( 'F', 'Russian accent', false ),
			'kit' => array( 'M', 'British', false ),
			'klara' => array( 'F', 'Czech accent', false ),
			'kofi' => array( 'M', 'Twi accent', false ),
			'leon' => array( 'M', 'Mandarin accent', false ),
			'levan' => array( 'M', 'Georgian accent', false ),
			'lorena' => array( 'F', 'Spanish accent', false ),
			'lucie' => array( 'F', 'French accent', false ),
			'madhura' => array( 'F', 'Marathi accent', false ),
			'manzi' => array( 'M', 'Kinyarwanda accent', false ),
			'marcelo' => array( 'M', 'Filipino', false ),
			'meena' => array( 'F', 'Indian', false ),
			'mikel' => array( 'M', 'Basque accent', false ),
			'modou' => array( 'M', 'Wolof accent', false ),
			'nandini' => array( 'F', 'Kannada accent', false ),
			'nasreen' => array( 'F', 'British', false ),
			'naveen' => array( 'M', 'Indian', false ),
			'omar' => array( 'M', 'Hausa accent', false ),
			'pascal' => array( 'M', 'French accent', false ),
			'priya' => array( 'F', 'Indian', false ),
			'raffaele' => array( 'M', 'Italian accent', false ),
			'rajesh' => array( 'M', 'Kannada accent', false ),
			'ramon' => array( 'M', 'Spanish accent', false ),
			'ray' => array( 'M', 'Cantonese accent', false ),
			'reza' => array( 'M', 'Indonesian accent', false ),
			'ricardo' => array( 'M', 'Portuguese accent', false ),
			'rina' => array( 'F', 'Indonesian accent', false ),
			'riya' => array( 'F', 'Bengali accent', false ),
			'roya' => array( 'F', 'Farsi accent', false ),
			'rufus' => array( 'M', 'British', false ),
			'rukundo' => array( 'M', 'Kinyarwanda accent', false ),
			'saima' => array( 'F', 'Urdu accent', false ),
			'sandip' => array( 'M', 'Nepali accent', false ),
			'sandy' => array( 'F', 'Singaporean', false ),
			'selma' => array( 'F', 'Bosnian accent', false ),
			'sergei' => array( 'M', 'Russian accent', false ),
			'sharon' => array( 'F', 'Australian', false ),
			'siya' => array( 'M', 'Zulu accent', false ),
			'smriti' => array( 'F', 'Nepali accent', false ),
			'sora' => array( 'F', 'Japanese accent', false ),
			'steph' => array( 'F', 'British', false ),
			'tamara' => array( 'F', 'Macedonian accent', false ),
			'tanner' => array( 'M', 'British', false ),
			'tekla' => array( 'F', 'Georgian accent', false ),
			'thandi' => array( 'F', 'Xhosa accent', false ),
			'tiago' => array( 'M', 'Portuguese accent', false ),
			'tobi' => array( 'M', 'Yoruba accent', false ),
			'werner' => array( 'M', 'German accent', false ),
			'yared' => array( 'M', 'Amharic accent', false ),
			'yue' => array( 'F', 'Mandarin accent', false ),
			'zoe' => array( 'F', 'Cantonese accent', false ),
			'zoran' => array( 'M', 'Macedonian accent', false ),
		);
	}

	/**
	 * How a saved value maps onto a dropdown. A known id selects that option.
	 * Anything else selects Custom and keeps the saved text.
	 *
	 * @param array<string,string> $options
	 * @return array{choice:string,custom:string}
	 */
	public static function match( string $value, array $options ): array {
		if ( array_key_exists( $value, $options ) ) {
			return array(
				'choice' => $value,
				'custom' => '',
			);
		}
		return array(
			'choice' => self::CUSTOM,
			'custom' => $value,
		);
	}

	/**
	 * The value to store for a preset-or-custom field.
	 *
	 * Null means that input was not posted. When none of them were posted, the result is null
	 * so the caller can keep the saved value. Custom stores the custom text, or $fallback when
	 * that text is empty and empty is not allowed. A posted choice is stored as-is, including
	 * one that is not in the current catalog, so an older or hand-edited id is not rewritten.
	 * The direct field is the previous plain text input.
	 */
	public static function resolvePosted( ?string $choice, ?string $custom, ?string $direct, string $fallback, bool $allowEmpty ): ?string {
		if ( null !== $choice ) {
			if ( self::CUSTOM === $choice ) {
				$value = null !== $custom ? $custom : '';
				if ( '' === $value && ! $allowEmpty ) {
					return $fallback;
				}
				return $value;
			}
			if ( '' === $choice && ! $allowEmpty ) {
				return $fallback;
			}
			return $choice;
		}
		if ( null !== $direct ) {
			if ( '' === $direct && ! $allowEmpty ) {
				return $fallback;
			}
			return $direct;
		}
		return null;
	}

	/**
	 * Catalog passed to the settings script. Labels here are the same strings the dropdowns render.
	 *
	 * @return array<string,mixed>
	 */
	public static function clientCatalog(): array {
		$chat = array();
		foreach ( self::chatProviders() as $id => $provider ) {
			$chat[ $id ] = array(
				'baseUrl'       => $provider['base_url'],
				'console'       => $provider['console'],
				'consoleLabel'  => $provider['console_label'],
				'defaultModel'  => $provider['default_model'],
				'models'        => self::pairs( $provider['models'] ),
			);
		}
		$think = array();
		foreach ( self::think() as $id => $provider ) {
			$think[ $id ] = array(
				'defaultModel' => $provider['default'],
				'models'       => self::pairs( $provider['models'] ),
			);
		}
		return array(
			'custom'          => self::CUSTOM,
			'xaiBase'         => self::XAI_BASE,
			'chat'            => $chat,
			'xaiVoices'       => self::pairs( self::xaiVoices() ),
			'voiceHosts'      => Voice::HOSTS,
			'xaiVoiceModels'  => self::pairs( self::xaiVoiceModels() ),
			'listen'          => self::pairs( self::listenModels() ),
			'think'           => $think,
			'speak'           => self::pairs( self::speakVoices() ),
		);
	}

	/**
	 * @param array<string,string> $options
	 * @return array<int,array{id:string,label:string}>
	 */
	private static function pairs( array $options ): array {
		$out = array();
		foreach ( $options as $id => $label ) {
			$out[] = array(
				'id'    => (string) $id,
				'label' => $label,
			);
		}
		return $out;
	}
}
