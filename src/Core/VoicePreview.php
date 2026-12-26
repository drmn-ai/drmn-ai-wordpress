<?php
/**
 * A short sample of a voice, so the site owner can hear it in Settings → Doorman.ai before
 * picking it. The sample is read by each provider's text-to-speech endpoint with the site's
 * own key; a Deepgram voice that has a published sample plays that recording instead.
 *
 * Endpoints (checked December 20, 2026):
 * - xAI: POST https://api.x.ai/v1/tts, answers the audio itself, or JSON with base64 `audio` and
 *   `content_type` when timestamps are asked for.
 * - Gemini: POST …/v1beta/models/{tts model}:generateContent with responseModalities AUDIO,
 *   answers base64 audio in candidates[0].content.parts[].inlineData (WAV, or headerless
 *   24 kHz 16-bit PCM from older models, which gets a WAV header here).
 * - Deepgram: POST https://api.deepgram.com/v1/speak (Aura) or /v2/speak (Flux), answers mp3 bytes.
 *
 * Nothing here sends a request: the WordPress layer does.
 *
 * Copyright (C) 2026 Arnaud Budkiewicz
 *
 * @package DoormanAi
 */

declare(strict_types=1);

namespace DoormanAi\Core;

defined( 'ABSPATH' ) || exit;

final class VoicePreview {

	public const PROVIDERS = array( 'xai', 'gemini', 'deepgram' );

	public const GEMINI_TTS_FALLBACK = 'gemini-3.8-flash-tts';

	/** Largest sample passed to the browser. A few seconds of speech is far less. */
	public const MAX_BYTES = 2000000;

	public const OPENAI_SAMPLE_MODEL = 'gpt-realtime-2.1-mini';

	/** An isolated sample grant. The site key is used only for this server-side request. */
	public static function openaiSampleGrant( string $key, string $voice ): array {
		$request = Voice::openaiSecretRequest(
			$key,
			array(
				'type'              => 'realtime',
				'model'             => self::OPENAI_SAMPLE_MODEL,
				'output_modalities' => array( 'audio' ),
				'max_output_tokens' => 256,
				'tools'             => array(),
				'tool_choice'       => 'none',
				'audio'             => array(
					'input'  => array( 'turn_detection' => null ),
					'output' => array( 'voice' => $voice, 'format' => array( 'type' => 'audio/pcm', 'rate' => 24000 ) ),
				),
			)
		);
		$request['body']['expires_after']['seconds'] = 30;
		return $request;
	}

	/** A standard key or unexpected provider payload must never reach the browser. */
	public static function openaiSampleToken( string $body, string $key ): string {
		$data = json_decode( $body, true );
		$token = is_array( $data ) ? ( $data['value'] ?? '' ) : '';
		return is_string( $token ) && preg_match( '/\Aek_[A-Za-z0-9._~-]{8,509}\z/D', $token ) && ! hash_equals( $key, $token ) ? $token : '';
	}

	/** A voice id the providers use: letters, digits and . _ : - only. */
	public static function validVoice( string $voice ): bool {
		return strlen( $voice ) <= 100 && (bool) preg_match( '/^[A-Za-z0-9][A-Za-z0-9._:-]*$/', $voice );
	}

	/**
	 * The request that reads $text in $voice.
	 *
	 * Gemini's speech page shows two shapes for the voice: prebuiltVoiceConfig.voiceName, which
	 * every TTS model has taken, and the newer voiceConfig.voice. $alternate asks for the newer one,
	 * for a retry when a model refuses the first.
	 *
	 * @return array{url:string,headers:array<string,string>,body:string}
	 */
	public static function request( string $provider, string $voice, string $key, string $text, bool $alternate = false ): array {
		switch ( $provider ) {
			case 'xai':
				return array(
					'url'     => ProviderCatalog::XAI_BASE . '/tts',
					'headers' => array(
						'Authorization' => 'Bearer ' . $key,
						'Content-Type'  => 'application/json',
					),
					'body'    => self::json(
						array(
							'text'          => $text,
							'voice_id'      => $voice,
							'language'      => 'en',
							'output_format' => array( 'codec' => 'mp3' ),
						)
					),
				);
			case 'gemini':
				$model = ProviderCatalog::previewModel( 'gemini_tts_model', self::GEMINI_TTS_FALLBACK );
				return array(
					'url'     => 'https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode( $model ) . ':generateContent',
					'headers' => array(
						'x-goog-api-key' => $key,
						'Content-Type'   => 'application/json',
					),
					'body'    => self::json(
						array(
							'contents'         => array( array( 'parts' => array( array( 'text' => $text ) ) ) ),
							'generationConfig' => array(
								'responseModalities' => array( 'AUDIO' ),
								'speechConfig'       => array(
									'voiceConfig' => $alternate ? array( 'voice' => $voice ) : array( 'prebuiltVoiceConfig' => array( 'voiceName' => $voice ) ),
								),
							),
						)
					),
				);
			case 'deepgram':
				$version = str_starts_with( $voice, 'flux-' ) ? 'v2' : 'v1';
				return array(
					'url'     => 'https://api.deepgram.com/' . $version . '/speak?model=' . rawurlencode( $voice ),
					'headers' => array(
						'Authorization' => 'Token ' . $key,
						'Content-Type'  => 'application/json',
					),
					'body'    => self::json( array( 'text' => $text ) ),
				);
			default:
				throw new \InvalidArgumentException( 'Provider does not support HTTP voice samples.' );
		}
	}

	/**
	 * The audio in a provider's answer, or a short reason it has none.
	 *
	 * @return array{ok:true,type:string,data:string}|array{ok:false,error:string}
	 */
	public static function audio( string $provider, int $status, string $contentType, string $body ): array {
		if ( $status < 200 || $status >= 300 ) {
			return array(
				'ok'    => false,
				'error' => self::providerError( $status, $body ),
			);
		}
		$type = strtolower( trim( explode( ';', $contentType )[0] ) );
		if ( 'xai' === $provider && ! str_starts_with( $type, 'audio/' ) ) {
			// Raw audio unless timestamps were asked for, which wraps it in JSON. Both are read.
			$json  = json_decode( $body, true );
			$audio = is_array( $json ) && is_string( $json['audio'] ?? null ) ? base64_decode( $json['audio'], true ) : false;
			$type  = is_array( $json ) && is_string( $json['content_type'] ?? null ) ? $json['content_type'] : 'audio/mpeg';
			return self::found( false === $audio ? '' : $audio, $type );
		}
		if ( 'gemini' === $provider ) {
			$json = json_decode( $body, true );
			foreach ( ( is_array( $json ) ? ( $json['candidates'][0]['content']['parts'] ?? array() ) : array() ) as $part ) {
				$inline = is_array( $part ) ? ( $part['inlineData'] ?? $part['inline_data'] ?? null ) : null;
				if ( ! is_array( $inline ) || ! is_string( $inline['data'] ?? null ) ) {
					continue;
				}
				$audio = base64_decode( $inline['data'], true );
				if ( false === $audio || '' === $audio ) {
					continue;
				}
				$mime = strtolower( (string) ( $inline['mimeType'] ?? $inline['mime_type'] ?? '' ) );
				if ( str_starts_with( $audio, 'RIFF' ) ) {
					return self::found( $audio, 'audio/wav' );
				}
				if ( str_contains( $mime, 'mpeg' ) || str_contains( $mime, 'mp3' ) ) {
					return self::found( $audio, 'audio/mpeg' );
				}
				$rate = preg_match( '/rate=(\d+)/', $mime, $m ) ? (int) $m[1] : 24000;
				return self::found( self::wav( $audio, $rate ), 'audio/wav' );
			}
			return self::found( '', '' );
		}
		return self::found( $body, '' !== $type && str_starts_with( $type, 'audio/' ) ? $type : 'audio/mpeg' );
	}

	/** Headerless 16-bit mono PCM wrapped in a WAV header, so a browser can play it. */
	public static function wav( string $pcm, int $rate ): string {
		$rate = $rate > 0 ? $rate : 24000;
		return 'RIFF' . pack( 'V', 36 + strlen( $pcm ) ) . 'WAVE'
			. 'fmt ' . pack( 'VvvVVvv', 16, 1, 1, $rate, $rate * 2, 2, 16 )
			. 'data' . pack( 'V', strlen( $pcm ) ) . $pcm;
	}

	/** @return array{ok:true,type:string,data:string}|array{ok:false,error:string} */
	private static function found( string $audio, string $type ): array {
		if ( '' === $audio ) {
			return array(
				'ok'    => false,
				'error' => 'The provider sent no audio.',
			);
		}
		if ( strlen( $audio ) > self::MAX_BYTES ) {
			return array(
				'ok'    => false,
				'error' => 'The sample was too large to play.',
			);
		}
		return array(
			'ok'   => true,
			'type' => str_starts_with( $type, 'audio/' ) ? $type : 'audio/mpeg',
			'data' => $audio,
		);
	}

	/** The provider's own error message when it sent one, shortened, or the HTTP status. */
	private static function providerError( int $status, string $body ): string {
		$json    = json_decode( $body, true );
		$message = '';
		if ( is_array( $json ) ) {
			foreach ( array( $json['error']['message'] ?? null, $json['err_msg'] ?? null, $json['message'] ?? null, $json['error'] ?? null, $json['detail'] ?? null ) as $candidate ) {
				if ( is_string( $candidate ) && '' !== trim( $candidate ) ) {
					$message = trim( $candidate );
					break;
				}
			}
		}
		$message = trim( (string) preg_replace( '/\s+/u', ' ', wp_strip_all_tags( $message ) ) );
		if ( strlen( $message ) > 200 ) {
			$message = substr( $message, 0, 200 ) . '…';
		}
		$prefix = 0 === $status ? 'The provider could not be reached.' : 'The provider answered ' . $status . '.';
		return '' !== $message ? $prefix . ' ' . $message : $prefix;
	}

	/** @param array<string,mixed> $data */
	private static function json( array $data ): string {
		$json = json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		return is_string( $json ) ? $json : '{}';
	}
}
