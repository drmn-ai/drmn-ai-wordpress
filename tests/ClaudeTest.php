<?php
declare(strict_types=1);

use DoormanAi\Core\Claude;
use DoormanAi\Core\ProviderCatalog;

check( 'anthropic' === ProviderCatalog::chatProviderId( 'https://api.anthropic.com/v1/' ), 'Claude preset' );
check( 'claude-haiku-5-5' === ProviderCatalog::chatDefaultModel( 'anthropic' ), 'Haiku by default' );
check( array( 'claude-haiku-5-5', 'claude-sonnet-5-5', 'claude-opus-5-5' ) === array_keys( ProviderCatalog::chatModels( 'anthropic' ) ), 'Claude model list' );

$claude_request = Claude::request(
	array(
		'model'      => 'claude-sonnet-5-5',
		'max_tokens' => 500,
		'messages'   => array(
			array( 'role' => 'system', 'content' => 'Help visitors.' ),
			array( 'role' => 'user', 'content' => 'Which items are in stock?' ),
			array( 'role' => 'assistant', 'content' => '', 'tool_calls' => array(
				array( 'id' => 'tool_id', 'function' => array( 'name' => 'stock', 'arguments' => '{}' ) ),
			) ),
			array( 'role' => 'tool', 'tool_call_id' => 'tool_id', 'content' => 'Available' ),
		),
		'tools'      => array( array( 'function' => array( 'name' => 'stock', 'description' => 'Stock', 'parameters' => array( 'type' => 'object', 'properties' => array() ) ) ) ),
	)
);
check( 'Help visitors.' === $claude_request['system'] && 500 === $claude_request['max_tokens'], 'Claude instructions and reply cap' );
check( 'tool_use' === $claude_request['messages'][1]['content'][0]['type'], 'Claude tool call' );
check( 'tool_id' === $claude_request['messages'][2]['content'][0]['tool_use_id'], 'Claude tool result' );
check( is_object( $claude_request['tools'][0]['input_schema']['properties'] ), 'Empty tool schema is an object' );
$claude_answer = Claude::response(
	array(
		'stop_reason' => 'tool_use',
		'usage'       => array( 'input_tokens' => 10, 'cache_read_input_tokens' => 5, 'output_tokens' => 7 ),
		'content'     => array(
			array( 'type' => 'thinking', 'thinking' => 'private' ),
			array( 'type' => 'text', 'text' => 'Checking' ),
			array( 'type' => 'tool_use', 'name' => 'stock', 'id' => 'abc', 'input' => array() ),
		),
	)
);
check( 'Checking' === $claude_answer['choices'][0]['message']['content'], 'Visible Claude text only' );
check( '{}' === $claude_answer['choices'][0]['message']['tool_calls'][0]['function']['arguments'], 'Preserves empty argument object' );
check( 15 === $claude_answer['usage']['prompt_tokens'], 'Includes cached tokens' );
check( null === Claude::response( array( 'stop_reason' => 'refusal', 'content' => array() ) ), 'Refusal never runs a tool' );
