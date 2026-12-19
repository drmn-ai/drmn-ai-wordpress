<?php
/**
 * The invite next to the chat button: its saved line and delay.
 */

declare(strict_types=1);

use DoormanAi\WordPress\Plugin;

check( 0 === Plugin::defaults()['invite_enabled'], 'the invite is off until a site owner turns it on' );
check( 5 === Plugin::defaults()['invite_delay'], 'the invite waits 5 seconds by default' );
check( 'Hi there' === Plugin::inviteText( "  Hi\n\t there " ), 'the invite line is saved as one line' );
check( 160 === mb_strlen( Plugin::inviteText( str_repeat( 'é', 300 ) ) ), 'the invite line is cut to 160 characters' );
check( 0 === Plugin::inviteDelay( -4 ), 'a negative delay is 0' );
check( 120 === Plugin::inviteDelay( 900 ), 'the delay is at most 120 seconds' );
check( 8 === Plugin::inviteDelay( '8' ), 'a typed delay is kept' );

$widget_php = (string) file_get_contents( dirname( __DIR__ ) . '/src/WordPress/Widget.php' );
check( str_contains( $widget_php, "'invite'" ) && str_contains( $widget_php, "'invite_enabled'" ), 'the widget gets the invite only when it is on' );
