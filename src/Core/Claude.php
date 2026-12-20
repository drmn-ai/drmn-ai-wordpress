<?php
declare(strict_types=1);

namespace DoormanAi\Core;

defined( 'ABSPATH' ) || exit;

/** Map Doorman's shared chat contract to the Anthropic Messages API. */
final class Claude {
	public static function request( array $chat ): array {
		$system   = array();
		$messages = array();
		foreach ( $chat['messages'] as $message ) {
			if ( 'system' === $message['role'] ) {
				$system[] = $message['content'];
				continue;
			}
			$role = 'assistant' === $message['role'] ? 'assistant' : 'user';
			if ( ! $messages || $messages[ count( $messages ) - 1 ]['role'] !== $role ) {
				$messages[] = array( 'role' => $role, 'content' => array() );
			}
			$i = count( $messages ) - 1;
			if ( 'tool' === $message['role'] ) {
				$messages[ $i ]['content'][] = array(
					'type'        => 'tool_result',
					'tool_use_id' => $message['tool_call_id'],
					'content'     => $message['content'],
				);
			} elseif ( '' !== (string) ( $message['content'] ?? '' ) ) {
				$messages[ $i ]['content'][] = array( 'type' => 'text', 'text' => $message['content'] );
			}
			foreach ( $message['tool_calls'] ?? array() as $call ) {
				$messages[ $i ]['content'][] = array(
					'type'  => 'tool_use',
					'id'    => $call['id'],
					'name'  => $call['function']['name'],
					'input' => (object) json_decode( $call['function']['arguments'] ),
				);
			}
		}
		$body = array(
			'model'      => $chat['model'],
			'max_tokens' => $chat['max_tokens'] ?? 4096,
			'messages'   => $messages,
		);
		if ( isset( ProviderCatalog::chatModels( ProviderCatalog::CHAT_ANTHROPIC )[ $chat['model'] ] ) ) {
			$body['output_config'] = array( 'effort' => 'low' );
		}
		if ( $system ) {
			$body['system'] = implode( "\n\n", $system );
		}
		foreach ( $chat['tools'] ?? array() as $tool ) {
			$spec   = $tool['function'];
			$schema = $spec['parameters'];
			if ( isset( $schema['properties'] ) ) {
				$schema['properties'] = (object) $schema['properties'];
			}
			$body['tools'][] = array(
				'name'         => $spec['name'],
				'description'  => $spec['description'],
				'input_schema' => $schema,
			);
		}
		return $body;
	}

	public static function response( array $raw ): ?array {
		$stop = $raw['stop_reason'] ?? '';
		if ( ! is_array( $raw['content'] ?? null ) || in_array( $stop, array( 'refusal', 'pause_turn', 'model_context_window_exceeded' ), true ) ) {
			return null;
		}
		$text  = array();
		$calls = array();
		foreach ( $raw['content'] as $block ) {
			if ( 'text' === $block['type'] ) {
				$text[] = $block['text'];
			}
			if ( 'tool_use' === $block['type'] && 'tool_use' === $stop ) {
				$calls[] = array(
					'id'       => $block['id'],
					'type'     => 'function',
					'function' => array( 'name' => $block['name'], 'arguments' => json_encode( (object) $block['input'] ) ),
				);
			}
		}
		$choice = array(
			'message'       => array( 'content' => implode( "\n", $text ), 'tool_calls' => $calls ),
			'finish_reason' => 'max_tokens' === $stop ? 'length' : ( $calls ? 'tool_calls' : 'stop' ),
		);
		$answer = array( 'choices' => array( $choice ) );
		if ( isset( $raw['usage'] ) ) {
			$u      = $raw['usage'];
			$cached = $u['cache_read_input_tokens'] ?? 0;
			$answer['usage'] = array(
				'prompt_tokens'         => $u['input_tokens'] + $cached + ( $u['cache_creation_input_tokens'] ?? 0 ),
				'prompt_tokens_details' => array( 'cached_tokens' => $cached ),
				'completion_tokens'     => $u['output_tokens'],
			);
		}
		return $answer;
	}
}
