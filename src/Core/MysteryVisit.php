<?php
/**
 * One step of a synthetic visit. No customer session, tools, actions or agent keys.
 *
 * @package DoormanAi
 */
declare(strict_types=1);

namespace DoormanAi\Core;

defined( 'ABSPATH' ) || exit;

final class MysteryVisit {
	public const PROFILES = array( 'skeptic', 'budget', 'returning', 'comparing' );

	public function __construct( private Http $http, private Knowledge $knowledge, private array $settings ) {}

	/** The server supplies plain-language profile prompts. No code or URLs are executed. */
	public static function begin( string $profile, string $goal, array $library, string $model ): array {
		$guide = $library[ $profile ] ?? null;
		if ( ! in_array( $profile, self::PROFILES, true ) || ! is_array( $guide ) || ! array_is_list( $guide ) || 3 !== count( $guide )
			|| '' === trim( $goal ) || mb_strlen( $goal ) > 600 ) {
			throw new \InvalidArgumentException();
		}
		foreach ( $guide as $instruction ) {
			if ( ! is_string( $instruction ) || '' === trim( $instruction ) || strlen( $instruction ) > 5000 ) {
				throw new \InvalidArgumentException();
			}
		}
		return array(
			'id'      => bin2hex( random_bytes( 16 ) ),
			'profile' => $profile,
			'goal'    => $goal,
			'guide'   => $guide,
			'model'   => $model,
			'turns'   => array(),
			'expires' => time() + 900,
		);
	}

	public function advance( array $run ): array {
		$index = count( $run['turns'] );
		if ( $index > 4 || isset( $run['report'] ) || time() >= $run['expires'] || $this->settings['model'] !== $run['model'] || empty( $this->settings['api_key'] ) ) {
			throw new \LogicException();
		}
		$started = microtime( true );
		if ( 1 === $index % 2 ) {
			$agent = 'comparing' === $run['profile'];
			$messages = array();
			foreach ( $run['turns'] as $turn ) {
				$asking = 'visitor' === $turn['speaker'];
				$messages[] = array(
					'role'    => $asking ? 'user' : 'assistant',
					'content' => ( $agent && $asking ? "[The user's personal agent] " : '' ) . $turn['text'],
				);
			}
			// Do not use the visitor brain. Only these settings reach a fresh, tool-free instance.
			$safe = array_intersect_key( $this->settings, array_flip( array( 'base_url', 'api_key', 'model', 'site_name', 'instructions', 'assistant_name', 'max_reply_tokens' ) ) );
			$brain = new ChatBrain( $this->http, $this->knowledge, $safe );
			$text = trim( $brain->reply( $messages, $agent ? array( 'channel' => 'agent', 'agent' => 'Personal assistant' ) : array( 'channel' => 'web' ) ) );
			if ( '' === $text || mb_strlen( $text ) > 10000 ) {
				throw new \RuntimeException();
			}
		} else {
			$text = $this->visitor( $run, $index );
			if ( 4 === $index ) {
				$run['report'] = self::report( $text );
				return $run;
			}
		}
		$run['turns'][] = array(
			'speaker' => $index % 2 ? 'doorman' : 'visitor',
			'text'    => $text,
			'ms'      => (int) round( 1000 * ( microtime( true ) - $started ) ),
		);
		return $run;
	}

	private function visitor( array $run, int $index ): string {
		$config = $this->settings;
		$url = rtrim( $config['base_url'], '/' ) . '/chat/completions';
		$host = (string) wp_parse_url( $url, PHP_URL_HOST );
		$review = 4 === $index;
		$data = array( 'goal' => $run['goal'], 'transcript' => $run['turns'] );
		$body = array(
			'model'    => $config['model'],
			'messages' => array(
				array( 'role' => 'system', 'content' => $run['guide'][ intdiv( $index, 2 ) ] ),
				array( 'role' => 'user', 'content' => json_encode( $data, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR ) ),
			),
		);
		$body[ 'api.openai.com' === $host ? 'max_completion_tokens' : 'max_tokens' ] = $review ? 2000 : 800;
		if ( ChatBrain::lowEffort( $host, $config['model'] ) ) {
			$body['reasoning_effort'] = 'low';
		}
		if ( $review && in_array( $host, array( 'api.x.ai', 'api.openai.com' ), true ) ) {
			$body['response_format'] = array( 'type' => 'json_object' );
		}
		$response = $this->http->postJson( $url, array( 'Authorization' => 'Bearer ' . $config['api_key'] ), $body, $review ? 60 : 40 );
		if ( 200 !== ( $response['status'] ?? null ) ) {
			throw new \RuntimeException();
		}
		$reply = json_decode( $response['body'], true )['choices'][0] ?? array();
		$text = $reply['message']['content'] ?? null;
		if ( ! is_string( $text ) || '' === trim( $text ) || 'length' === ( $reply['finish_reason'] ?? '' ) || mb_strlen( $text ) > ( $review ? 6000 : 600 ) ) {
			throw new \RuntimeException();
		}
		return trim( $text );
	}

	public static function report( string $text ): array {
		$raw = json_decode( (string) preg_replace( '/^\x60{3}(?:json)?\s*|\s*\x60{3}$/i', '', $text ), true );
		$line = static function ( $value ): string {
			if ( ! is_string( $value ) || '' === trim( $value ) || mb_strlen( $value ) > 600 ) {
				throw new \UnexpectedValueException();
			}
			return trim( $value );
		};
		$report = array( 'summary' => $line( $raw['summary'] ?? null ), 'findings' => array() );
		foreach ( array( 'answer', 'confidence', 'nextStep' ) as $topic ) {
			$finding = $raw[ $topic ] ?? array();
			if ( ! in_array( $finding['status'] ?? '', array( 'clear', 'partial', 'missing' ), true ) || ! in_array( $finding['reply'] ?? null, array( 1, 2 ), true ) ) {
				throw new \UnexpectedValueException();
			}
			$report['findings'][] = array(
				'topic'      => $topic,
				'status'     => $finding['status'],
				'reply'      => $finding['reply'],
				'finding'    => $line( $finding['finding'] ?? null ),
				'suggestion' => $line( $finding['suggestion'] ?? null ),
			);
		}
		return $report;
	}
}
