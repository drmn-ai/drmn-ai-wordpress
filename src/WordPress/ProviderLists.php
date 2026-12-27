<?php
/**
 * Keeps the model and voice lists in Settings → Doorman.ai current, and plays voice samples there.
 *
 * Once a day WP-Cron asks each provider whose key is saved for its models and voices (see
 * Core\CatalogFeed). New ones show up after the bundled entries the next time the settings page
 * opens. A provider that can't be reached keeps what it published last time, and the bundled
 * lists stay either way. The settings page can also refresh on demand, and queues a refresh for
 * WordPress's scheduler when a key was added or changed since the last one.
 *
 * The Play button next to each voice list asks the provider to read a short sentence in that
 * voice with the site's own key (a Deepgram voice with a published recording plays that instead).
 * Samples are kept for a week, so playing the same voice again costs nothing.
 *
 * Copyright (C) 2026 Arnaud Budkiewicz
 *
 * @package DoormanAi
 */

declare(strict_types=1);

namespace DoormanAi\WordPress;

use DoormanAi\Core\CatalogFeed;
use DoormanAi\Core\CatalogModelHealth;
use DoormanAi\Core\ProviderCatalog;
use DoormanAi\Core\Voice;
use DoormanAi\Core\VoicePreview;

defined( 'ABSPATH' ) || exit;

final class ProviderLists {

	public const OPTION  = 'doorman_ai_provider_lists';
	public const HOOK    = 'doorman_ai_refresh_lists';
	public const REFRESH = 'doorman_ai_refresh_lists';
	public const PREVIEW = 'doorman_ai_voice_preview';

	/** Seconds each list request may take. */
	private const TIMEOUT = 12;

	/** Largest list answer read. OpenAI's model list is well under this. */
	private const MAX_BYTES = 2000000;

	/** How long a played sample is kept, so playing it again doesn't call the provider. */
	private const SAMPLE_TTL = 7 * 86400;

	public function __construct( private Plugin $plugin ) {}

	/** Admin-only hooks. The cron hook is added by Plugin::start() everywhere, since cron isn't admin. */
	public function register(): void {
		self::apply();
		add_action( 'admin_init', array( $this, 'ensureScheduled' ) );
		add_action( 'admin_post_' . self::REFRESH, array( $this, 'refreshNow' ) );
		add_action( 'wp_ajax_' . self::PREVIEW, array( $this, 'preview' ) );
	}

	/** Hands the stored lists to the catalog, so the settings screen and its script include them. */
	public static function apply(): void {
		ProviderCatalog::useFetched( self::flat( self::stored() ) );
	}

	/**
	 * @return array{updated:int,keys:string,chat_catalog:array,providers:array<string,array{at:int,ok:bool,error:string,lists:array<string,array<string,string>>}>}
	 */
	public static function stored(): array {
		$raw = get_option( self::OPTION, array() );
		$raw = is_array( $raw ) ? $raw : array();
		return array(
			'updated'   => (int) ( $raw['updated'] ?? 0 ),
			'keys'      => (string) ( $raw['keys'] ?? '' ),
			'chat_catalog' => is_array( $raw['chat_catalog'] ?? null ) ? $raw['chat_catalog'] : array(),
			'providers' => is_array( $raw['providers'] ?? null ) ? $raw['providers'] : array(),
		);
	}

	/**
	 * Every provider's lists in one map, as ProviderCatalog::useFetched() takes them.
	 *
	 * @param array{providers:array<string,mixed>} $stored
	 * @return array<string,array<string,string>>
	 */
	public static function flat( array $stored ): array {
		$out = array();
		foreach ( $stored['providers'] as $provider ) {
			if ( ! is_array( $provider ) || ! is_array( $provider['lists'] ?? null ) ) {
				continue;
			}
			foreach ( $provider['lists'] as $name => $list ) {
				if ( is_string( $name ) && is_array( $list ) ) {
					$out[ $name ] = $list;
				}
			}
		}
		return $out;
	}

	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time() + 5 * MINUTE_IN_SECONDS, 'daily', self::HOOK );
		}
	}

	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::HOOK );
		wp_clear_scheduled_hook( self::HOOK, array( 'soon' ) );
	}

	/** Sites that updated from a version without the daily refresh have no event yet. */
	public function ensureScheduled(): void {
		self::schedule();
	}

	/**
	 * The key each provider's lists are read with. xAI uses the chat key when chat is on xAI.
	 * OpenAI and Gemini use their own voice key, or the chat key when chat is on that provider.
	 *
	 * @return array<string,string> provider => key, only providers that have one
	 */
	public function keys(): array {
		$p        = $this->plugin;
		$chat_key = (string) $p->setting( 'api_key' );
		$host     = (string) wp_parse_url( (string) $p->setting( 'base_url' ), PHP_URL_HOST );
		$keys     = array(
			'deepgram' => trim( (string) $p->setting( 'deepgram_api_key' ) ),
			'xai'      => Voice::realtimeKey( Voice::PROVIDER_XAI, $host, $chat_key, '' ),
			'openai'   => Voice::realtimeKey( Voice::PROVIDER_OPENAI, $host, $chat_key, (string) $p->setting( 'openai_api_key' ) ),
			'gemini'   => Voice::realtimeKey( Voice::PROVIDER_GEMINI, $host, $chat_key, (string) $p->setting( 'gemini_api_key' ) ),
		);
		return array_filter( $keys, static fn( $key ) => '' !== $key );
	}

	/** Which keys the lists were last read with, without keeping the keys themselves. */
	private function keysMark(): string {
		$keys = $this->keys();
		ksort( $keys );
		return hash( 'sha256', (string) wp_json_encode( array_map( static fn( $key ) => hash( 'sha256', $key ), $keys ) ) );
	}

	/**
	 * Only compare catalogs fetched with the credential that serves this exact
	 * hosted chat model. An independent voice key may see a different catalog.
	 *
	 * @param array<string,string> $keys Provider list credentials.
	 * @return array{provider:string,model:string,identity:string}|null
	 */
	private function chatCatalogIdentity( array $keys ): ?array {
		$base     = (string) $this->plugin->setting( 'base_url' );
		$provider = CatalogModelHealth::provider( $base );
		$model    = trim( (string) $this->plugin->setting( 'model' ) );
		$key      = trim( (string) $this->plugin->setting( 'api_key' ) );
		if ( '' === $provider || '' === $key || '' === $model || ! hash_equals( $key, $keys[ $provider ] ?? '' ) ) {
			return null;
		}
		return array(
			'provider' => $provider,
			'model'    => $model,
			'identity' => hash_hmac( 'sha256', $provider . '|' . $model, $key ),
		);
	}

	/** The daily refresh, from WP-Cron. */
	public function run(): void {
		$this->refresh();
	}

	/**
	 * Reads every provider that has a key, and stores what each published.
	 * A provider whose requests all fail keeps its previous lists.
	 */
	public function refresh(): void {
		$stored = self::stored();
		$keys   = $this->keys();
		$chat   = $this->chatCatalogIdentity( $keys );
		$now    = time();
		$prior  = $stored['chat_catalog'];
		$stored['chat_catalog'] = array();
		foreach ( CatalogFeed::PROVIDERS as $provider ) {
			if ( ! isset( $keys[ $provider ] ) ) {
				unset( $stored['providers'][ $provider ] ); // No key now, so lists read with an old key go.
				continue;
			}
			$answers = array();
			$errors  = array();
			foreach ( CatalogFeed::requests( $provider, $keys[ $provider ] ) as $name => $request ) {
				$got = $this->get( $request['url'], $request['headers'] );
				if ( is_string( $got ) ) {
					$errors[] = $got;
					continue;
				}
				$answers[ $name ] = $got;
			}
			if ( $chat && $chat['provider'] === $provider ) {
				$previous_state = ( $prior['identity'] ?? '' ) === $chat['identity'] ? (string) ( $prior['state'] ?? '' ) : 'unseen';
				$observed       = CatalogModelHealth::sees( $provider, $chat['model'], $answers['models'] ?? array() );
				$stored['chat_catalog'] = array(
					'identity' => $chat['identity'],
					'state'    => CatalogModelHealth::next( $previous_state, $observed ),
				);
			}
			$previous = is_array( $stored['providers'][ $provider ] ?? null ) ? $stored['providers'][ $provider ] : array();
			$lists    = CatalogFeed::parse( $provider, $answers );
			$stored['providers'][ $provider ] = array(
				'at'    => $now,
				'ok'    => array() === $errors,
				'error' => implode( ' ', array_unique( $errors ) ),
				// A list the provider didn't send this time keeps what it sent before.
				'lists' => $lists + ( is_array( $previous['lists'] ?? null ) ? $previous['lists'] : array() ),
			);
		}
		$stored['updated'] = $now;
		$stored['keys']    = $this->keysMark();
		update_option( self::OPTION, $stored, false );
		self::apply();
	}

	/**
	 * A decoded JSON answer, or a short reason there is none.
	 *
	 * @param array<string,string> $headers
	 * @return array<string,mixed>|string
	 */
	private function get( string $url, array $headers ) {
		$response = wp_remote_get(
			$url,
			array(
				'timeout'             => self::TIMEOUT,
				'redirection'         => 0,
				'limit_response_size' => self::MAX_BYTES,
				'headers'             => $headers + array( 'Accept' => 'application/json' ),
				'user-agent'          => 'DoormanAi/' . DOORMAN_AI_VERSION,
			)
		);
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		if ( is_wp_error( $response ) ) {
			return $host . ' could not be reached.';
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		if ( $status < 200 || $status >= 300 ) {
			return $host . ' answered ' . $status . '.';
		}
		$json = json_decode( (string) wp_remote_retrieve_body( $response ), true );
		return is_array( $json ) ? $json : $host . ' sent a list this version can\'t read.';
	}

	/**
	 * When the settings page opens: queue a refresh if the lists are more than a day
	 * old (WP-Cron runs only on visits, so a quiet site can miss its daily run), or if a key was
	 * added, changed or removed since the last refresh. The new lists show on the next visit.
	 */
	public function maybeRefreshSoon(): void {
		$stored = self::stored();
		$stale  = $stored['updated'] < time() - DAY_IN_SECONDS - HOUR_IN_SECONDS;
		if ( ( $stale && array() !== $this->keys() ) || $stored['keys'] !== $this->keysMark() ) {
			// WordPress's own cron runner, or the site's external scheduler when DISABLE_WP_CRON
			// is set, picks this up. It isn't started from here.
			if ( ! wp_next_scheduled( self::HOOK, array( 'soon' ) ) ) {
				wp_schedule_single_event( time(), self::HOOK, array( 'soon' ) );
			}
		}
	}

	/** The Refresh now link on the settings page. */
	public function refreshNow(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sorry, you are not allowed to do that.', 'doorman-ai' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( self::REFRESH );
		$this->refresh();
		wp_safe_redirect( admin_url( 'options-general.php?page=' . Admin::PAGE . '&lists=refreshed#chat' ) );
		exit;
	}

	/** One line for the settings page: when the lists were refreshed, and which provider failed. */
	public function summary(): string {
		$stored = self::stored();
		if ( 0 === $stored['updated'] ) {
			return array() === $this->keys()
				? __( 'Model and voice lists refresh from the providers once a day after you save a key.', 'doorman-ai' )
				: __( 'Model and voice lists will refresh from the providers shortly, then once a day.', 'doorman-ai' );
		}
		/* translators: %s: how long ago, such as "3 hours" */
		$line   = sprintf( __( 'Model and voice lists were refreshed from the providers %s ago. They refresh once a day.', 'doorman-ai' ), human_time_diff( $stored['updated'] ) );
		$failed = array();
		foreach ( $stored['providers'] as $provider => $state ) {
			if ( is_array( $state ) && empty( $state['ok'] ) ) {
				$failed[] = $this->providerName( (string) $provider ) . ( '' !== (string) ( $state['error'] ?? '' ) ? ' (' . $state['error'] . ')' : '' );
			}
		}
		if ( $failed ) {
			/* translators: %s: provider names and what went wrong */
			$line .= ' ' . sprintf( __( 'These couldn\'t be read last time, so their lists are the ones from before: %s', 'doorman-ai' ), implode( '; ', $failed ) );
		}
		$chat = $this->chatCatalogIdentity( $this->keys() );
		if ( $chat && ( $stored['chat_catalog']['identity'] ?? '' ) === $chat['identity'] && ( $stored['chat_catalog']['state'] ?? '' ) === 'missing' ) {
			/* translators: %1$s: selected model ID; %2$s: provider name. */
			$line .= ' ' . sprintf( __( 'Model warning: %1$s appeared in an earlier catalog from %2$s but is missing from the latest complete list for this key. This is not proof of retirement. Test the selected model before changing it.', 'doorman-ai' ), $chat['model'], $this->providerName( $chat['provider'] ) );
		}
		return $line;
	}

	private function providerName( string $provider ): string {
		return match ( $provider ) {
			'xai'      => 'xAI',
			'openai'   => 'OpenAI',
			'gemini'   => 'Gemini',
			'deepgram' => 'Deepgram',
			default    => $provider,
		};
	}

	/** The sentence a sample reads. */
	public function sampleText(): string {
		return __( 'Hi there! Thanks for stopping by. How can I help you today?', 'doorman-ai' );
	}

	/** admin-ajax: plays a voice. Answers {url} or {audio, type}, or an error message. */
	public function preview(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Sorry, you are not allowed to do that.', 'doorman-ai' ) ), 403 );
		}
		check_ajax_referer( self::PREVIEW );
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked above.
		$provider = isset( $_POST['provider'] ) ? sanitize_key( wp_unslash( (string) $_POST['provider'] ) ) : '';
		$voice    = isset( $_POST['voice'] ) ? trim( sanitize_text_field( wp_unslash( (string) $_POST['voice'] ) ) ) : '';
		// phpcs:enable
		if ( ( 'openai' !== $provider && ! in_array( $provider, VoicePreview::PROVIDERS, true ) ) || ! VoicePreview::validVoice( $voice ) ) {
			wp_send_json_error( array( 'message' => __( 'Pick a voice first.', 'doorman-ai' ) ), 400 );
		}
		self::apply();
		if ( 'deepgram' === $provider ) {
			$sample = ProviderCatalog::deepgramSample( $voice );
			if ( '' !== $sample ) {
				wp_send_json_success( array( 'url' => $sample ) );
			}
		}
		$key = $this->keys()[ $provider ] ?? '';
		if ( '' === $key ) {
			wp_send_json_error( array( 'message' => $this->noKey( $provider ) ), 400 );
		}
		if ( 'openai' === $provider ) {
			$this->openaiSample( $voice, $key );
			return;
		}
		$text  = $this->sampleText();
		$cache = 'doorman_ai_sample_' . substr( hash( 'sha256', $provider . '|' . $voice . '|' . $text . '|' . hash( 'sha256', $key ) ), 0, 32 );
		$kept  = get_transient( $cache );
		if ( is_array( $kept ) && is_string( $kept['audio'] ?? null ) && is_string( $kept['type'] ?? null ) ) {
			wp_send_json_success( $kept );
		}
		$result = $this->speak( $provider, $voice, $key, $text, false );
		if ( ! $result['ok'] && 'gemini' === $provider ) {
			$result = $this->speak( $provider, $voice, $key, $text, true );
		}
		if ( ! $result['ok'] ) {
			wp_send_json_error( array( 'message' => $result['error'] ), 502 );
		}
		$answer = array(
			'audio' => base64_encode( $result['data'] ),
			'type'  => $result['type'],
		);
		set_transient( $cache, $answer, self::SAMPLE_TTL );
		wp_send_json_success( $answer );
	}

	/** A short-lived credential for the fixed admin sample, never a visitor session. */
	private function openaiSample( string $voice, string $key ): void {
		// Per-site/key limit across admins. The bucket is never written to logs or returned.
		$window = (int) floor( time() / 300 );
		$bucket = 'doorman_ai_openai_sample_' . substr( hash( 'sha256', $key . '|' . $window ), 0, 32 );
		$count  = (int) get_transient( $bucket );
		if ( $count >= 12 ) {
			wp_send_json_error( array( 'message' => __( 'Too many OpenAI voice samples. Try again in a few minutes.', 'doorman-ai' ) ), 429 );
		}
		set_transient( $bucket, $count + 1, 300 );

		$request  = VoicePreview::openaiSampleGrant( $key, $voice );
		$response = wp_remote_post(
			$request['url'],
			array(
				'timeout'             => 10,
				'redirection'         => 0,
				'limit_response_size' => 16384,
				'headers'             => $request['headers'] + array( 'Content-Type' => 'application/json' ),
				'body'                => wp_json_encode( $request['body'] ),
			)
		);
		$token = ! is_wp_error( $response ) && 200 === (int) wp_remote_retrieve_response_code( $response )
			? VoicePreview::openaiSampleToken( (string) wp_remote_retrieve_body( $response ), $key )
			: '';
		if ( '' === $token ) {
			wp_send_json_error( array( 'message' => __( 'OpenAI could not start the voice sample. Check your voice key and usage limits, then try again.', 'doorman-ai' ) ), 502 );
		}
		nocache_headers();
		wp_send_json_success(
			array(
				'realtime' => array(
					'token' => $token,
					'model' => VoicePreview::OPENAI_SAMPLE_MODEL,
					'text'  => $this->sampleText(),
				),
			)
		);
	}

	/** @return array{ok:true,type:string,data:string}|array{ok:false,error:string} */
	private function speak( string $provider, string $voice, string $key, string $text, bool $alternate ): array {
		$request  = VoicePreview::request( $provider, $voice, $key, $text, $alternate );
		$response = wp_remote_post(
			$request['url'],
			array(
				'timeout'             => 30,
				'redirection'         => 0,
				'limit_response_size' => VoicePreview::MAX_BYTES + 1,
				'headers'             => $request['headers'],
				'body'                => $request['body'],
				'user-agent'          => 'DoormanAi/' . DOORMAN_AI_VERSION,
			)
		);
		if ( is_wp_error( $response ) ) {
			return VoicePreview::audio( $provider, 0, '', '' );
		}
		return VoicePreview::audio(
			$provider,
			(int) wp_remote_retrieve_response_code( $response ),
			(string) wp_remote_retrieve_header( $response, 'content-type' ),
			(string) wp_remote_retrieve_body( $response )
		);
	}

	private function noKey( string $provider ): string {
		return match ( $provider ) {
			'xai'      => __( 'Save an xAI key in Text Chat first, with Chat provider set to xAI.', 'doorman-ai' ),
			'openai'   => __( 'Save an OpenAI key first.', 'doorman-ai' ),
			'gemini'   => __( 'Save a Gemini key first.', 'doorman-ai' ),
			default    => __( 'Save a Deepgram key first.', 'doorman-ai' ),
		};
	}
}
