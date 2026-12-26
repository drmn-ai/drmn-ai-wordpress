<?php
/**
 * Reads the model and voice lists the providers publish, so new ones reach Settings → Doorman.ai
 * without a plugin release.
 *
 * Each method here takes a decoded JSON response and returns lists keyed by catalog list name
 * (see ProviderCatalog::LISTS), each an id → label map. Nothing here sends a request: the WordPress
 * layer fetches, and ProviderCatalog::useFetched() adds what came back to the bundled lists.
 *
 * Endpoints (checked December 20, 2026):
 * - Deepgram: GET https://api.deepgram.com/v1/models (speak voices with a sample URL, speech models)
 *   and GET https://agent.deepgram.com/v1/agent/settings/think/models (managed think models).
 * - xAI: GET https://api.x.ai/v1/models and GET https://api.x.ai/v1/tts/voices.
 * - OpenAI: GET https://api.openai.com/v1/models. OpenAI publishes no voice list. The list doesn't
 *   say which API a model answers on, so chat leaves out the families that answer only on the
 *   Responses API (pro, codex, deep research, computer use): chat posts to /chat/completions.
 * - Gemini: GET https://generativelanguage.googleapis.com/v1beta/models and GET …/v1beta/voices.
 *
 * Copyright (C) 2026 Arnaud Budkiewicz
 *
 * @package DoormanAi
 */

declare(strict_types=1);

namespace DoormanAi\Core;

defined( 'ABSPATH' ) || exit;

final class CatalogFeed {

	public const PROVIDERS = array( 'deepgram', 'xai', 'openai', 'gemini' );

	/** Longest id or label kept from a provider's answer. */
	private const MAX_ID    = 100;
	private const MAX_LABEL = 160;

	/** How many entries one list keeps, so a runaway answer can't bloat the settings screen. */
	private const MAX_ENTRIES = 300;

	/**
	 * The GET requests that refresh one provider's lists.
	 *
	 * @return array<string,array{url:string,headers:array<string,string>,auth:bool}> keyed by request name
	 */
	public static function requests( string $provider, string $key ): array {
		return match ( $provider ) {
			'deepgram' => array(
				'models' => array(
					'url'     => 'https://api.deepgram.com/v1/models',
					'headers' => array( 'Authorization' => 'Token ' . $key ),
					'auth'    => true,
				),
				'think'  => array(
					'url'     => 'https://agent.deepgram.com/v1/agent/settings/think/models',
					'headers' => array(),
					'auth'    => false,
				),
			),
			'xai'      => array(
				'models' => array(
					'url'     => ProviderCatalog::XAI_BASE . '/models',
					'headers' => array( 'Authorization' => 'Bearer ' . $key ),
					'auth'    => true,
				),
				'voices' => array(
					'url'     => ProviderCatalog::XAI_BASE . '/tts/voices',
					'headers' => array( 'Authorization' => 'Bearer ' . $key ),
					'auth'    => true,
				),
			),
			'openai'   => array(
				'models' => array(
					'url'     => ProviderCatalog::OPENAI_BASE . '/models',
					'headers' => array( 'Authorization' => 'Bearer ' . $key ),
					'auth'    => true,
				),
			),
			'gemini'   => array(
				'models' => array(
					'url'     => 'https://generativelanguage.googleapis.com/v1beta/models?pageSize=1000',
					'headers' => array( 'x-goog-api-key' => $key ),
					'auth'    => true,
				),
				'voices' => array(
					'url'     => 'https://generativelanguage.googleapis.com/v1beta/voices',
					'headers' => array( 'x-goog-api-key' => $key ),
					'auth'    => true,
				),
			),
			default    => array(),
		};
	}

	/**
	 * Lists from one provider's answers, keyed by request name as in requests().
	 *
	 * @param array<string,mixed> $answers decoded JSON per request; a request that failed is absent
	 * @return array<string,array<string,string>>
	 */
	public static function parse( string $provider, array $answers ): array {
		$lists = match ( $provider ) {
			'deepgram' => array_merge(
				isset( $answers['models'] ) ? self::deepgramModels( $answers['models'] ) : array(),
				isset( $answers['think'] ) ? self::deepgramThink( $answers['think'] ) : array()
			),
			'xai'      => array_merge(
				isset( $answers['models'] ) ? self::xaiModels( $answers['models'] ) : array(),
				isset( $answers['voices'] ) ? self::xaiVoices( $answers['voices'] ) : array()
			),
			'openai'   => isset( $answers['models'] ) ? self::openaiModels( $answers['models'] ) : array(),
			'gemini'   => array_merge(
				isset( $answers['models'] ) ? self::geminiModels( $answers['models'] ) : array(),
				isset( $answers['voices'] ) ? self::geminiVoices( $answers['voices'] ) : array()
			),
			default    => array(),
		};
		return array_filter( $lists, static fn( $list ) => array() !== $list );
	}

	/**
	 * Deepgram's GET /v1/models: `tts` holds speak voices with tags, accent and a sample URL,
	 * `stt` holds speech models.
	 *
	 * @param mixed $json
	 * @return array<string,array<string,string>>
	 */
	public static function deepgramModels( $json ): array {
		$speak   = array();
		$samples = array();
		$listen  = array();
		foreach ( self::rows( $json, 'tts' ) as $row ) {
			$id = self::id( $row['canonical_name'] ?? '' );
			if ( '' === $id ) {
				continue;
			}
			$meta   = is_array( $row['metadata'] ?? null ) ? $row['metadata'] : array();
			$tags   = array_slice( array_filter( array_map( 'strval', is_array( $meta['tags'] ?? null ) ? $meta['tags'] : array() ) ), 0, 3 );
			$accent = is_string( $meta['accent'] ?? null ) ? trim( $meta['accent'] ) : '';
			$words  = array_filter( array_merge( $tags, array( $accent ) ) );
			$suffix = str_starts_with( $id, 'flux-' ) ? ' (Flux v2)' : '';
			$speak[ $id ] = self::label( $id . ( $words ? ' — ' . implode( ', ', $words ) : '' ) . $suffix );
			$sample = is_string( $meta['sample'] ?? null ) ? trim( $meta['sample'] ) : '';
			if ( self::httpsUrl( $sample ) && self::deepgramHost( $sample ) ) {
				$samples[ $id ] = $sample;
			}
		}
		foreach ( self::rows( $json, 'stt' ) as $row ) {
			$id = self::id( $row['canonical_name'] ?? '' );
			if ( '' === $id || false === ( $row['streaming'] ?? true ) ) {
				continue;
			}
			$languages = is_array( $row['languages'] ?? null ) ? array_map( 'strval', $row['languages'] ) : array();
			if ( $languages && ! array_filter( $languages, static fn( $lang ) => 'multi' === $lang || str_starts_with( $lang, 'en' ) ) ) {
				continue; // The assistant speaks English for now.
			}
			$listen[ $id ] = self::label( $id . ( str_starts_with( $id, 'flux-' ) ? ' — Flux, uses the v2 API' : '' ) );
		}
		return array(
			'deepgram_speak'   => self::cap( $speak ),
			'deepgram_samples' => self::cap( $samples ),
			'deepgram_listen'  => self::cap( $listen ),
		);
	}

	/**
	 * Deepgram's managed think models: `{"models":[{"id","name","provider"}]}`.
	 *
	 * @param mixed $json
	 * @return array<string,array<string,string>>
	 */
	public static function deepgramThink( $json ): array {
		$out = array();
		foreach ( self::rows( $json, 'models' ) as $row ) {
			$id       = self::id( $row['id'] ?? '' );
			$provider = is_string( $row['provider'] ?? null ) ? strtolower( trim( $row['provider'] ) ) : '';
			if ( '' === $id || ! in_array( $provider, Voice::THINK_PROVIDERS, true ) ) {
				continue;
			}
			$name = is_string( $row['name'] ?? null ) ? trim( $row['name'] ) : '';
			$out[ 'think_' . $provider ][ $id ] = self::label( '' !== $name ? $name . ' (' . $id . ')' : $id );
		}
		return array_map( array( self::class, 'cap' ), $out );
	}

	/**
	 * xAI's GET /v1/models, OpenAI-style `{"data":[{"id"}]}`.
	 *
	 * @param mixed $json
	 * @return array<string,array<string,string>>
	 */
	public static function xaiModels( $json ): array {
		$chat  = array();
		$voice = array();
		foreach ( self::ids( $json ) as $id ) {
			if ( ! str_starts_with( $id, 'grok-' ) ) {
				continue;
			}
			if ( str_starts_with( $id, 'grok-voice' ) ) {
				if ( ! self::has( $id, array( 'transcribe', 'stt' ) ) ) {
					$voice[ $id ] = $id;
				}
				continue;
			}
			if ( self::has( $id, array( 'image', 'imagine', 'video', 'tts', 'stt', 'transcribe', 'embed' ) ) ) {
				continue;
			}
			$chat[ $id ] = $id;
		}
		return array(
			'chat_xai'         => self::newestFirst( $chat ),
			'xai_voice_models' => self::newestFirst( $voice ),
		);
	}

	/**
	 * xAI's GET /v1/tts/voices: `{"voices":[{"voice_id","name","language"}]}`.
	 *
	 * @param mixed $json
	 * @return array<string,array<string,string>>
	 */
	public static function xaiVoices( $json ): array {
		$out = array();
		foreach ( self::rows( $json, 'voices' ) as $row ) {
			$id = self::id( $row['voice_id'] ?? '' );
			if ( '' === $id ) {
				continue;
			}
			$name       = is_string( $row['name'] ?? null ) ? trim( $row['name'] ) : '';
			$out[ $id ] = self::label( '' !== $name && strtolower( $name ) !== strtolower( $id ) ? $id . ' — ' . $name : $id );
		}
		return array( 'xai_voices' => self::cap( $out ) );
	}

	/**
	 * OpenAI's GET /v1/models. Dated snapshots are left out: the undated id tracks them.
	 *
	 * @param mixed $json
	 * @return array<string,array<string,string>>
	 */
	public static function openaiModels( $json ): array {
		$chat     = array();
		$realtime = array();
		$tts      = array();
		foreach ( self::ids( $json ) as $id ) {
			if ( self::dated( $id ) ) {
				continue;
			}
			if ( str_contains( $id, 'realtime' ) ) {
				if ( str_starts_with( $id, 'gpt-' ) && ! self::has( $id, array( 'transcribe', 'translate', 'whisper' ) ) ) {
					$realtime[ $id ] = $id;
				}
				continue;
			}
			if ( str_starts_with( $id, 'gpt-' ) && str_contains( $id, '-tts' ) ) {
				$tts[ $id ] = $id;
				continue;
			}
			if ( ! preg_match( '/^(gpt-\d|o\d|chatgpt-)/', $id ) ) {
				continue;
			}
			if ( self::has( $id, array( 'audio', 'tts', 'transcribe', 'image', 'search', 'embedding', 'moderation', 'instruct', 'diarize', 'codex', 'computer-use', 'deep-research' ) ) ) {
				continue;
			}
			// Pro models (gpt-5.2-pro, o3-pro) answer only on the Responses API, and chat posts to /chat/completions.
			if ( preg_match( '/-pro(-|$)/', $id ) ) {
				continue;
			}
			$chat[ $id ] = $id;
		}
		$lists = array(
			'chat_openai'         => self::newestFirst( $chat ),
			'openai_voice_models' => self::newestFirst( $realtime ),
		);
		$best = self::best( $tts, array( 'mini' ) );
		if ( '' !== $best ) {
			$lists['openai_tts_model'] = array( $best => $best );
		}
		return $lists;
	}

	/**
	 * Gemini's GET /v1beta/models: `{"models":[{"name":"models/…","displayName","supportedGenerationMethods"}]}`.
	 * Live models are the ones that take `bidiGenerateContent`.
	 *
	 * @param mixed $json
	 * @return array<string,array<string,string>>
	 */
	public static function geminiModels( $json ): array {
		$chat = array();
		$live = array();
		$tts  = array();
		foreach ( self::rows( $json, 'models' ) as $row ) {
			$name = is_string( $row['name'] ?? null ) ? $row['name'] : '';
			$id   = self::id( str_starts_with( $name, 'models/' ) ? substr( $name, 7 ) : $name );
			if ( '' === $id || ! str_starts_with( $id, 'gemini-' ) ) {
				continue;
			}
			$methods = is_array( $row['supportedGenerationMethods'] ?? null ) ? array_map( 'strval', $row['supportedGenerationMethods'] ) : array();
			$display = is_string( $row['displayName'] ?? null ) ? trim( $row['displayName'] ) : '';
			$label   = self::label( '' !== $display && $display !== $id ? $id . ' — ' . $display : $id );
			if ( in_array( 'bidiGenerateContent', $methods, true ) ) {
				$live[ $id ] = $label;
				continue;
			}
			if ( ! in_array( 'generateContent', $methods, true ) ) {
				continue;
			}
			if ( str_contains( $id, '-tts' ) ) {
				$tts[ $id ] = $id;
				continue;
			}
			if ( preg_match( '/-\d{3}$/', $id ) || self::has( $id, array( 'image', 'embedding', 'live', 'native-audio', 'aqa', 'robotics', 'computer-use' ) ) ) {
				continue;
			}
			$chat[ $id ] = $label;
		}
		$lists = array(
			'chat_gemini'         => self::newestFirst( $chat ),
			'gemini_voice_models' => self::newestFirst( $live ),
		);
		$best = self::best( $tts, array( 'lite', 'preview', 'pro' ) );
		if ( '' !== $best ) {
			$lists['gemini_tts_model'] = array( $best => $best );
		}
		return $lists;
	}

	/**
	 * Gemini's GET /v1beta/voices lists the caller's stored voices and then the prebuilt ones.
	 * Only prebuilt voices (a capitalized speaker name such as Kore) work in a Live call, so only those are kept.
	 *
	 * @param mixed $json
	 * @return array<string,array<string,string>>
	 */
	public static function geminiVoices( $json ): array {
		$out = array();
		foreach ( self::rows( $json, 'voices' ) as $row ) {
			$id = '';
			foreach ( array( 'id', 'voiceId', 'voice_id', 'name' ) as $field ) {
				if ( is_string( $row[ $field ] ?? null ) && '' !== trim( $row[ $field ] ) ) {
					$id = trim( $row[ $field ] );
					break;
				}
			}
			$id = self::id( str_starts_with( $id, 'voices/' ) ? substr( $id, 7 ) : $id );
			if ( ! preg_match( '/^[A-Z][a-z]{1,30}$/', $id ) ) {
				continue;
			}
			$about      = '';
			foreach ( array( 'description', 'persona' ) as $field ) {
				if ( is_string( $row[ $field ] ?? null ) && '' !== trim( $row[ $field ] ) ) {
					$about = trim( $row[ $field ] );
					break;
				}
			}
			$out[ $id ] = self::label( '' !== $about ? $id . ' — ' . $about : $id );
		}
		return array( 'gemini_voices' => self::cap( $out ) );
	}

	// ---------------------------------------------------------------- helpers

	/**
	 * @param mixed $json
	 * @return array<int,array<string,mixed>>
	 */
	private static function rows( $json, string $field ): array {
		if ( ! is_array( $json ) || ! is_array( $json[ $field ] ?? null ) ) {
			return array();
		}
		return array_values( array_filter( $json[ $field ], 'is_array' ) );
	}

	/**
	 * @param mixed $json
	 * @return array<int,string>
	 */
	private static function ids( $json ): array {
		$out = array();
		foreach ( self::rows( $json, 'data' ) as $row ) {
			$id = self::id( $row['id'] ?? '' );
			if ( '' !== $id ) {
				$out[] = $id;
			}
		}
		return $out;
	}

	/** A model or voice id, or '' when it isn't one: letters, digits and . _ : / - only. @param mixed $value */
	private static function id( $value ): string {
		$value = is_string( $value ) ? trim( $value ) : '';
		return '' !== $value && strlen( $value ) <= self::MAX_ID && preg_match( '/^[A-Za-z0-9][A-Za-z0-9._:\/-]*$/', $value ) ? $value : '';
	}

	private static function label( string $text ): string {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $text ) ) );
		return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, self::MAX_LABEL ) : substr( $text, 0, self::MAX_LABEL );
	}

	private static function httpsUrl( string $url ): bool {
		return strlen( $url ) <= 500 && (bool) preg_match( '#^https://[A-Za-z0-9.-]+(/[^\s"\'<>]*)?$#', $url );
	}

	/** A sample is played by the admin's browser, so only Deepgram's own hosts are kept. */
	private static function deepgramHost( string $url ): bool {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		return 'deepgram.com' === $host || str_ends_with( $host, '.deepgram.com' );
	}

	/** @param array<int,string> $words */
	private static function has( string $id, array $words ): bool {
		foreach ( $words as $word ) {
			if ( str_contains( $id, $word ) ) {
				return true;
			}
		}
		return false;
	}

	/** A pinned snapshot such as gpt-4o-2024-08-06 or gpt-4-0613. */
	private static function dated( string $id ): bool {
		return (bool) preg_match( '/-(\d{4}-\d{2}-\d{2}|\d{4})$/', $id );
	}

	/**
	 * @param array<string,string> $list
	 * @return array<string,string>
	 */
	private static function newestFirst( array $list ): array {
		uksort( $list, static fn( $a, $b ) => strnatcmp( (string) $b, (string) $a ) );
		return self::cap( $list );
	}

	/**
	 * @param array<string,string> $list
	 * @return array<string,string>
	 */
	private static function cap( array $list ): array {
		return array_slice( $list, 0, self::MAX_ENTRIES, true );
	}

	/**
	 * The newest id that has none of the $avoid words, or the newest id when all have one.
	 *
	 * @param array<string,string> $ids
	 * @param array<int,string>    $avoid
	 */
	private static function best( array $ids, array $avoid ): string {
		$ids = array_keys( self::newestFirst( $ids ) );
		foreach ( $ids as $id ) {
			if ( ! self::has( (string) $id, $avoid ) ) {
				return (string) $id;
			}
		}
		return (string) ( $ids[0] ?? '' );
	}
}
