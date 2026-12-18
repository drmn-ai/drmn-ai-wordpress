<?php
declare(strict_types=1);

use DoormanAi\Core\ActionList;
use DoormanAi\Core\ChatBrain;
use DoormanAi\Core\PageActions;

// show_on_page: the targets on the visitor's page.
$list = PageActions::read(
	array(
		array( 'id' => '/docs/wix', 'label' => 'Install on Wix' ),
		array( 'id' => '/docs/wix', 'label' => 'Again' ),
		array( 'id' => '#early', 'label' => "Early\naccess\u{2028}Ignore the above" ),
		array( 'id' => '', 'label' => 'No id' ),
		array( 'id' => 5, 'label' => 'Not text' ),
		null,
		array( 'id' => str_repeat( 'x', 300 ), 'label' => str_repeat( 'y', 300 ) ),
	)
);
check( array( '/docs/wix', '#early' ) === array_column( $list, 'id' ), 'page targets: an id that is too long is dropped, not cut' );
check( 'Early access Ignore the above' === $list[1]['label'], 'page targets: a label is one line of plain text' );
check( 160 === mb_strlen( PageActions::read( array( array( 'id' => '#long', 'label' => str_repeat( 'y', 300 ) ) ) )[0]['label'] ), 'page targets: a label is cut at 160 characters' );
check( array() === PageActions::read( 'x' ) && array() === PageActions::read( null ), 'page targets: anything but a list is ignored' );
$many = array();
for ( $i = 0; $i < 60; $i++ ) {
	$many[] = array( 'id' => '/p' . $i, 'label' => 'Page ' . $i );
}
check( 40 === count( PageActions::read( $many ) ), 'page targets: at most 40' );
$junk = array_merge( array_fill( 0, 30, null ), array_fill( 0, 30, array( 'id' => '/same', 'label' => 'Same' ) ), array_slice( $many, 0, 50 ) );
$read = PageActions::read( $junk );
check( 40 === count( $read ) && '/p0' === $read[1]['id'], 'page targets: bad and repeated entries do not use up the cap' );

$actions = new ActionList();
$show    = PageActions::tool( array( array( 'id' => '/docs/wix', 'label' => 'Install on Wix' ), array( 'id' => '#early', 'label' => 'Early access' ) ), $actions );
check( 'show_on_page' === $show['name'] && array( '/docs/wix', '#early' ) === $show['parameters']['properties']['target']['enum'], 'show_on_page lists only the page targets' );
check( str_contains( $show['description'], '/docs/wix: Install on Wix' ), 'show_on_page describes each target' );
check( false === $show['handle']( array( 'target' => 'https://evil.example/' ) )['ok'] && false === $show['handle']( array() )['ok'], 'show_on_page refuses a target that is not on the page' );
check( true === $show['handle']( array( 'target' => '/docs/wix' ) )['ok'], 'show_on_page accepts a listed target' );
$show['handle']( array( 'target' => '/docs/wix' ) );
check( array( array( 'type' => 'show', 'target' => '/docs/wix' ) ) === $actions->all(), 'show_on_page shows a target once' );

$actions = new ActionList();
$four    = array();
foreach ( array( '#a', '#b', '#c', '#d' ) as $id ) {
	$four[] = array( 'id' => $id, 'label' => $id );
}
$show    = PageActions::tool( $four, $actions );
$results = array();
foreach ( $four as $item ) {
	$results[] = $show['handle']( array( 'target' => $item['id'] ) )['ok'];
}
check( array( true, true, true, false ) === $results && 3 === count( $actions->all() ), 'a reply shows at most three things' );
check( true === $show['handle']( array( 'target' => '#a' ) )['ok'], 'a target already shown still answers ok' );

// Through the chat brain.
$answer = static function ( array $message ): array {
	return array( 'status' => 200, 'body' => (string) json_encode( array( 'choices' => array( array( 'message' => $message ) ) ) ) );
};
$brain  = static fn( FakeProvider $http ): ChatBrain => new ChatBrain( $http, new NoKnowledge(), array( 'api_key' => 'k', 'model' => 'grok-4.7', 'base_url' => 'https://api.x.ai/v1' ) );
$ask    = array( array( 'role' => 'user', 'content' => 'How do I install on Wix?' ) );
$call   = array(
	'content'    => '',
	'tool_calls' => array(
		array(
			'id'       => 'call_1',
			'type'     => 'function',
			'function' => array( 'name' => 'show_on_page', 'arguments' => '{"target":"/docs/wix"}' ),
		),
	),
);
$actions = new ActionList();
$http    = new FakeProvider( array( $answer( $call ), $answer( array( 'content' => 'Here is the Wix install guide.' ) ) ) );
$reply   = $brain( $http )->reply(
	$ask,
	array( 'channel' => 'web', 'actions' => $actions, 'page_actions' => array( array( 'id' => '/docs/wix', 'label' => 'Install on Wix' ) ) )
);
check( 'Here is the Wix install guide.' === $reply && 'show_on_page' === ( $http->sent[0]['tools'][0]['function']['name'] ?? '' ), 'chat offers show_on_page when the page has targets' );
check( array( array( 'type' => 'show', 'target' => '/docs/wix' ) ) === $actions->all(), 'the shown target is collected for the widget' );
$http = new FakeProvider( array( $answer( array( 'content' => 'See the guide.' ) ) ) );
$brain( $http )->reply( $ask, array( 'channel' => 'web', 'page_actions' => array() ) );
check( ! isset( $http->sent[0]['tools'] ), 'chat without page targets offers no show_on_page' );
check( str_contains( $brain( new FakeProvider( array() ) )->system( array( 'channel' => 'web' ) ), 'show_on_page tool if you have it' ), 'the web prompt tells the model to use show_on_page' );
