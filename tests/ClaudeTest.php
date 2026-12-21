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
check( array() === Claude::response( array( 'stop_reason' => 'refusal', 'content' => array( array( 'type' => 'tool_use', 'name' => 'stock', 'id' => 'x', 'input' => array() ) ) ) )['choices'][0]['message']['tool_calls'], 'Refusal never runs a tool' );

// Requests the Messages API refuses: a conversation that starts with Claude, an empty turn.
$claude_request = Claude::request(
	array(
		'model'    => 'claude-haiku-5-5',
		'messages' => array(
			array( 'role' => 'system', 'content' => 'Help visitors.' ),
			array( 'role' => 'assistant', 'content' => 'Earlier reply cut by the window' ),
			array( 'role' => 'user', 'content' => 'Hi' ),
			array( 'role' => 'assistant', 'content' => '' ),
			array( 'role' => 'user', 'content' => 'Still there?' ),
			array( 'role' => 'system', 'content' => 'Pages for the latest question.' ),
		),
	)
);
check( 'user' === $claude_request['messages'][0]['role'], 'Claude: the conversation starts with the visitor' );
check( 3 === count( $claude_request['messages'] ) && 'user' === $claude_request['messages'][1]['role'], 'Claude: an empty turn is left out' );
check( array( 'role' => 'system', 'content' => 'Pages for the latest question.' ) === $claude_request['messages'][2], 'Claude: the pages stay after the latest message on a preset model' );
check( 'Help visitors.' === $claude_request['system'] && array( 'type' => 'ephemeral' ) === $claude_request['cache_control'], 'Claude: stable instructions, cached' );
$claude_request = Claude::request(
	array(
		'model'    => 'claude-sonnet-5',
		'messages' => array(
			array( 'role' => 'system', 'content' => 'Help visitors.' ),
			array( 'role' => 'user', 'content' => 'Hi' ),
			array( 'role' => 'system', 'content' => 'Pages.' ),
		),
	)
);
check( "Help visitors.\n\nPages." === $claude_request['system'] && 1 === count( $claude_request['messages'] ), 'Claude: another model gets the pages in its instructions' );
check( ! isset( $claude_request['output_config'] ), 'Claude: effort only on the preset models' );

// The tool round goes back as Claude sent it, thinking included, and the last round can't call tools.
$claude_body   = '{"stop_reason":"tool_use","content":[{"type":"thinking","thinking":"","signature":"sig"},{"type":"tool_use","id":"t1","name":"stock","input":{}}]}';
$claude_answer = Claude::response( json_decode( $claude_body, true ), $claude_body );
$claude_turn   = $claude_answer['choices'][0]['message'];
$claude_tools  = array( array( 'function' => array( 'name' => 'stock', 'description' => 'Stock', 'parameters' => array( 'type' => 'object', 'properties' => array() ) ) ) );
$claude_json   = json_encode(
	Claude::request(
		array(
			'model'       => 'claude-opus-5-5',
			'tool_choice' => 'none',
			'tools'       => $claude_tools,
			'messages'    => array(
				array( 'role' => 'user', 'content' => 'In stock?' ),
				array( 'role' => 'assistant', 'content' => '', 'tool_calls' => $claude_turn['tool_calls'], 'anthropic_content' => $claude_turn['anthropic_content'] ),
				array( 'role' => 'tool', 'tool_call_id' => 't1', 'content' => 'Yes' ),
			),
		)
	)
);
check( str_contains( $claude_json, '{"type":"thinking","thinking":"","signature":"sig"}' ) && str_contains( $claude_json, '"input":{}' ), 'Claude: thinking and an empty input go back unchanged' );
check( str_contains( $claude_json, '"tool_choice":{"type":"none"}' ), 'Claude: the last round keeps its tools, switched off' );
$claude_json = json_encode(
	Claude::request(
		array(
			'model'    => 'claude-opus-5-5',
			'messages' => array(
				array( 'role' => 'user', 'content' => 'In stock?' ),
				array( 'role' => 'assistant', 'content' => '', 'tool_calls' => array(), 'anthropic_content' => $claude_turn['anthropic_content'] ),
			),
		)
	)
);
check( ! str_contains( $claude_json, 'sig' ), 'Claude: a turn whose calls were not all kept is rebuilt' );
$claude_answer = Claude::response( array( 'stop_reason' => 'refusal', 'content' => array( array( 'type' => 'text', 'text' => 'partial' ) ) ) );
check( 'content_filter' === $claude_answer['choices'][0]['finish_reason'] && '' === $claude_answer['choices'][0]['message']['content'], 'Claude: a refusal is an empty answer, not a lost connection' );
