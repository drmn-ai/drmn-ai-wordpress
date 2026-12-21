<?php
declare(strict_types=1);

namespace DoormanAi\Core;

defined( 'ABSPATH' ) || exit;

/** Map Doorman's shared chat contract to the Anthropic Messages API. */
final class Claude {
	/**
	 * The Messages API body for one OpenAI-style chat request.
	 *
	 * System messages before the conversation become the top-level `system`. A system message that comes
	 * later (the pages found for the latest question) stays where it is on the preset models, which take
	 * mid-conversation system messages, so the start of the request repeats and is read from the cache.
	 * On any other model it joins the top-level `system`.
	 *
	 * @param array<string,mixed> $chat
	 * @return array<string,mixed>
	 */
	public static function request( array $chat ): array {
		$model    = (string) ( $chat['model'] ?? '' );
		$preset   = isset( ProviderCatalog::chatModels( ProviderCatalog::CHAT_ANTHROPIC )[ $model ] );
		$system   = array();
		$messages = array();
		foreach ( $chat['messages'] ?? array() as $message ) {
			$role = (string) ( $message['role'] ?? '' );
			if ( 'system' === $role ) {
				$text = (string) ( $message['content'] ?? '' );
				if ( $preset && $messages && 'user' === $messages[ count( $messages ) - 1 ]['role'] ) {
					$messages[] = array( 'role' => 'system', 'content' => $text );
				} elseif ( '' !== $text ) {
					$system[] = $text;
				}
				continue;
			}
			$role = 'assistant' === $role ? 'assistant' : 'user';
			if ( ! $messages && 'assistant' === $role ) {
				continue; // The Messages API refuses a conversation that starts with Claude's turn.
			}
			$own = 'assistant' === $role ? self::ownTurn( $message ) : null;
			if ( null !== $own ) {
				// Claude's own turn, as it came back: its thinking stays with the tool calls it led to.
				$messages[] = array( 'role' => 'assistant', 'content' => $own );
				continue;
			}
			if ( ! $messages || $messages[ count( $messages ) - 1 ]['role'] !== $role ) {
				$messages[] = array( 'role' => $role, 'content' => array() );
			}
			$i = count( $messages ) - 1;
			if ( 'tool' === ( $message['role'] ?? '' ) ) {
				$messages[ $i ]['content'][] = array(
					'type'        => 'tool_result',
					'tool_use_id' => (string) ( $message['tool_call_id'] ?? '' ),
					'content'     => (string) ( $message['content'] ?? '' ),
				);
			} elseif ( '' !== (string) ( $message['content'] ?? '' ) ) {
				$messages[ $i ]['content'][] = array( 'type' => 'text', 'text' => (string) $message['content'] );
			}
			foreach ( $message['tool_calls'] ?? array() as $call ) {
				$messages[ $i ]['content'][] = array(
					'type'  => 'tool_use',
					'id'    => $call['id'],
					'name'  => $call['function']['name'],
					'input' => self::input( (string) ( $call['function']['arguments'] ?? '' ) ),
				);
			}
		}
		// A turn with nothing in it (an empty reply in the history) is refused, so it is left out.
		$messages = array_values(
			array_filter(
				$messages,
				static fn( array $m ): bool => 'system' === $m['role'] || array() !== $m['content']
			)
		);
		$body = array(
			'model'         => $model,
			'max_tokens'    => $chat['max_tokens'] ?? 4096,
			'messages'      => $messages,
			// Caches the request up to its last block, so the next turn reads the instructions and history at the cached rate.
			'cache_control' => array( 'type' => 'ephemeral' ),
		);
		if ( $preset ) {
			$body['output_config'] = array( 'effort' => 'low' );
		}
		if ( $system ) {
			$body['system'] = implode( "\n\n", $system );
		}
		foreach ( $chat['tools'] ?? array() as $tool ) {
			$spec   = $tool['function'];
			$schema = is_array( $spec['parameters'] ?? null ) ? $spec['parameters'] : array( 'type' => 'object' );
			if ( isset( $schema['properties'] ) ) {
				$schema['properties'] = (object) $schema['properties'];
			}
			$body['tools'][] = array(
				'name'         => $spec['name'],
				'description'  => (string) ( $spec['description'] ?? '' ),
				'input_schema' => $schema,
			);
		}
		if ( 'none' === ( $chat['tool_choice'] ?? null ) && ! empty( $body['tools'] ) ) {
			$body['tool_choice'] = array( 'type' => 'none' );
		}
		return $body;
	}

	/**
	 * The OpenAI-style answer for one Messages API response, or null when it isn't one.
	 *
	 * @param array<string,mixed> $raw  the response, decoded to arrays
	 * @param string              $body the response as sent, kept for the turn that is sent back with tool results
	 * @return array<string,mixed>|null
	 */
	public static function response( array $raw, string $body = '' ): ?array {
		if ( ! is_array( $raw['content'] ?? null ) ) {
			return null;
		}
		$stop  = (string) ( $raw['stop_reason'] ?? '' );
		$text  = array();
		$calls = array();
		if ( 'refusal' !== $stop ) {
			foreach ( $raw['content'] as $block ) {
				$type = is_array( $block ) ? ( $block['type'] ?? '' ) : '';
				if ( 'text' === $type ) {
					$text[] = (string) ( $block['text'] ?? '' );
				}
				if ( 'tool_use' === $type && 'tool_use' === $stop ) {
					$calls[] = array(
						'id'       => $block['id'],
						'type'     => 'function',
						'function' => array( 'name' => $block['name'], 'arguments' => json_encode( (object) ( $block['input'] ?? array() ) ) ),
					);
				}
			}
		}
		$message = array( 'content' => implode( "\n", $text ), 'tool_calls' => $calls );
		$sent = $calls && '' !== $body ? json_decode( $body ) : null;
		if ( is_object( $sent ) && is_array( $sent->content ?? null ) ) {
			// Sent back as is with the tool results, so Claude keeps the reasoning behind these calls.
			// Kept as JSON so an empty object stays an object.
			$message['anthropic_content'] = (string) json_encode( $sent->content, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		}
		$finish = match ( true ) {
			'refusal' === $stop                                                   => 'content_filter',
			in_array( $stop, array( 'max_tokens', 'model_context_window_exceeded' ), true ) => 'length',
			(bool) $calls                                                         => 'tool_calls',
			default                                                               => 'stop',
		};
		$answer = array( 'choices' => array( array( 'message' => $message, 'finish_reason' => $finish ) ) );
		if ( is_array( $raw['usage'] ?? null ) ) {
			$u      = $raw['usage'];
			$cached = (int) ( $u['cache_read_input_tokens'] ?? 0 );
			$answer['usage'] = array(
				'prompt_tokens'         => (int) ( $u['input_tokens'] ?? 0 ) + $cached + (int) ( $u['cache_creation_input_tokens'] ?? 0 ),
				'prompt_tokens_details' => array( 'cached_tokens' => $cached ),
				'completion_tokens'     => (int) ( $u['output_tokens'] ?? 0 ),
			);
		}
		return $answer;
	}

	/** A tool call's arguments as the JSON object the Messages API wants. */
	private static function input( string $arguments ): object {
		$decoded = json_decode( $arguments );
		return is_object( $decoded ) ? $decoded : new \stdClass();
	}

	/**
	 * Claude's turn as it came back, when it holds exactly the tool calls kept for it. Doorman keeps at
	 * most a few calls per turn, and every tool_use sent back needs its tool_result.
	 *
	 * @param array<string,mixed> $message
	 * @return array<int,object>|null
	 */
	private static function ownTurn( array $message ): ?array {
		$blocks = is_string( $message['anthropic_content'] ?? null ) ? json_decode( $message['anthropic_content'] ) : null;
		if ( ! is_array( $blocks ) ) {
			return null;
		}
		$sent = array();
		foreach ( $blocks as $block ) {
			if ( ! is_object( $block ) ) {
				return null;
			}
			if ( 'tool_use' === ( $block->type ?? '' ) ) {
				$sent[] = (string) ( $block->id ?? '' );
			}
		}
		$kept = array_map( static fn( $call ): string => (string) ( $call['id'] ?? '' ), $message['tool_calls'] ?? array() );
		sort( $sent );
		sort( $kept );
		return $sent && $sent === $kept ? $blocks : null;
	}
}
