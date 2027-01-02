<?php
/** Test host only. No email or AI requests leave this disposable installation. */
defined( 'ABSPATH' ) || exit;
if ( 'github-hosted' !== getenv( 'RUNNER_ENVIRONMENT' ) || 'directory_qa' !== DB_NAME || ! defined( 'DOORMAN_DIRECTORY_QA' ) ) {
	return;
}
add_filter( 'pre_wp_mail', '__return_true' );
add_filter( 'http_request_host_is_external', static fn( $ok, $host ) => 'agent.example.test' === $host || $ok, 10, 2 );
add_filter( 'http_request_args', static function ( $args, $url ) {
	if ( in_array( wp_parse_url( $url, PHP_URL_HOST ), array( 'agent.example.test', 'shop.example.test' ), true ) ) {
		$args['sslcertificates'] = getenv( 'RUNNER_TEMP' ) . '/directory/cert.pem';
	}
	return $args;
}, 10, 2 );
add_filter( 'pre_http_request', static function ( $pre, $args, $url ) {
	if ( in_array( $url, array( 'https://shop.example.test/.well-known/poppy.json', 'https://agent.example.test/agent.json', 'https://agent.example.test/jwks.json' ), true ) ) {
		return $pre;
	}
	if ( 'https://api.x.ai/v1/chat/completions' === $url ) {
		return array( 'response' => array( 'code' => 200 ), 'body' => '{"choices":[{"message":{"content":"ready"}}]}' );
	}
	return new WP_Error( 'test_offline' );
}, 10, 3 );

// Exercise the log without sending mail, writing an outage or changing the listing screenshots.
if ( isset( $_GET['qa_alerts'] ) ) {
	$failure = array(
		'at'      => '2026-12-11T21:53:00Z',
		'type'    => 'down',
		'since'   => strtotime( '2026-12-11T21:53:00Z' ),
		'kind'    => 'key',
		'host'    => 'api.deepgram.com',
		'channel' => 'voice',
		'status'  => '403',
		'detail'  => 'Insufficient permissions. <code>' . str_repeat( 'x', 160 ) . '</code>',
		'mailed'  => '0',
	);
	$events = array( $failure );
	if ( 'active' === $_GET['qa_alerts'] ) {
		add_filter( 'pre_option_doorman_ai_provider_health', static fn() => array( 'broken' => true ) + $failure );
	} elseif ( 'recovered' === $_GET['qa_alerts'] ) {
		array_unshift( $events, array( 'at' => '2026-12-11T21:56:00Z', 'type' => 'up', 'mailed' => '1', 'since' => $failure['since'] ) );
	}
	add_filter( 'pre_option_doorman_ai_provider_alerts', static fn() => $events );
}
