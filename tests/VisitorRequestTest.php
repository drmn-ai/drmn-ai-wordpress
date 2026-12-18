<?php
declare(strict_types=1);

use DoormanAi\Core\ChatBrain;
use DoormanAi\Core\VisitorRequest;

$line  = '[[request: {"name":"Ana Lopez","contact":"ana@example.com","topic":"Style consultation","when":"Weekday mornings","notes":"Online"}]]';
$split = VisitorRequest::extract( "Thanks Ana, I've passed it on.\n" . $line );
check( "Thanks Ana, I've passed it on." === $split['text'], 'the request line is removed from the reply' );
check( 'Ana Lopez' === ( $split['request']['name'] ?? null ) && 'Online' === $split['request']['notes'], 'the request details are read' );

$split = VisitorRequest::extract( 'Done. [[request: {"name":"Ana","contact":"not a contact"}]]' );
check( null === $split['request'] && 'Done.' === $split['text'], 'a request with no email or phone is dropped, and its line removed' );

$split = VisitorRequest::extract( 'Done. [[request: {broken json]]' );
check( null === $split['request'] && 'Done.' === $split['text'], 'a malformed request line is removed' );

check( null === VisitorRequest::extract( 'No request here.' )['request'], 'a plain reply has no request' );
check( VisitorRequest::contactable( '+1 (408) 555-0100' ), 'a phone number is a way to reply' );
check( ! VisitorRequest::contactable( '12345' ), 'too few digits is not a phone number' );

$long = VisitorRequest::clean( array( 'name' => str_repeat( 'a', 300 ), 'contact' => 'a@b.co', 'topic' => "x\r\nBcc: evil@example.com" ) );
check( 100 === mb_strlen( $long['name'] ) && ! str_contains( $long['topic'], "\n" ), 'fields are capped and lose line breaks' );

$brain = new ChatBrain( new FakeProvider( array() ), new NoKnowledge(), array( 'requests' => true, 'requests_ask' => 'which service' ) );
$web   = $brain->system( array( 'channel' => 'web' ) );
check( str_contains( $web, '[[form:' ) && str_contains( $web, 'which service' ), 'the web chat is told how to open the request form' );
check( ! str_contains( $web, 'one or two questions at a time' ), 'it no longer collects details message by message' );
check( ! str_contains( $web, '[[booking]]' ), 'without a booking calendar, there is no booking button' );
check( ! str_contains( $brain->system( array( 'channel' => 'voice' ) ), '[[form:' ), 'voice is not' );
check( ! str_contains( $brain->system( array( 'channel' => 'agent' ) ), '[[form:' ), 'personal agents are not' );
$off = new ChatBrain( new FakeProvider( array() ), new NoKnowledge(), array() );
check( ! str_contains( $off->system( array( 'channel' => 'web' ) ), '[[form:' ), 'with requests off, nothing changes' );

$cal    = 'https://calendar.app.google/abc123';
$booked = new ChatBrain( new FakeProvider( array() ), new NoKnowledge(), array( 'requests' => true, 'booking_url' => $cal ) );
$web    = $booked->system( array( 'channel' => 'web' ) );
check( str_contains( $web, '[[booking]]' ) && str_contains( $web, '[[form:' ) && ! str_contains( $web, $cal ), 'with a calendar, the web chat offers the button and the form, without the address' );
check( str_contains( $booked->system( array( 'channel' => 'agent' ) ), $cal ), 'personal agents get the calendar address' );
check( ! str_contains( $booked->system( array( 'channel' => 'voice' ) ), $cal ) && str_contains( $booked->system( array( 'channel' => 'voice' ) ), 'booking calendar' ), 'voice mentions the calendar without reading out the address' );
$book_only = new ChatBrain( new FakeProvider( array() ), new NoKnowledge(), array( 'booking_url' => $cal ) );
check( str_contains( $book_only->system( array( 'channel' => 'web' ) ), '[[booking]]' ) && ! str_contains( $book_only->system( array( 'channel' => 'web' ) ), '[[form:' ), 'a calendar works with requests off' );
$bad = new ChatBrain( new FakeProvider( array() ), new NoKnowledge(), array( 'booking_url' => 'http://example.org/book' ) );
check( ! str_contains( $bad->system( array( 'channel' => 'web' ) ), '[[booking]]' ), 'a calendar address that is not https is ignored' );

$form = VisitorRequest::extractForm( "I'll open a short form.\n" . '[[form: {"name":"Ana","contact":"","topic":"Wardrobe review","when":"","notes":"","extra":"x"}]]' );
check( "I'll open a short form." === $form['text'] && $form['marker'], 'the form line is removed from the reply' );
check( 'Ana' === $form['form']['name'] && '' === $form['form']['contact'] && ! isset( $form['form']['extra'] ) && 5 === count( $form['form'] ), 'the prefill keeps the five fields, and may lack a contact' );
$form = VisitorRequest::extractForm( 'Here you go. [[form: {broken' );
check( array( 'name' => '', 'contact' => '', 'topic' => '', 'when' => '', 'notes' => '' ) === $form['form'] && 'Here you go.' === $form['text'], 'a cut-off form line still opens an empty form' );
check( null === VisitorRequest::extractForm( 'No form.' )['form'], 'a plain reply opens no form' );
$long = VisitorRequest::prefill( array( 'name' => str_repeat( 'b', 300 ), 'topic' => "a\nb" ) );
check( 100 === mb_strlen( $long['name'] ) && 'a b' === $long['topic'], 'prefill values are capped and lose line breaks' );

$book = VisitorRequest::extractBooking( "You can pick a time there.\n[[booking]]" );
check( $book['booking'] && 'You can pick a time there.' === $book['text'], 'the booking line is removed and noticed' );
check( VisitorRequest::extractBooking( 'Pick a time. [[ booking' )['booking'], 'a cut-off booking line is noticed' );
check( ! VisitorRequest::extractBooking( 'Nothing to book.' )['booking'], 'a plain reply shows no button' );

check( $cal === VisitorRequest::bookingUrl( " {$cal} " ), 'an https booking address is kept' );
check( '' === VisitorRequest::bookingUrl( 'http://calendar.app.google/x' ) && '' === VisitorRequest::bookingUrl( 'javascript:alert(1)' ), 'other schemes are refused' );
check( '' === VisitorRequest::bookingUrl( 'https://user:pw@example.org/' ) && '' === VisitorRequest::bookingUrl( 'https://example.org/a b' ), 'credentials and spaces are refused' );
check( VisitorRequest::extract( 'Done. [[request: {broken json]]' )['marker'] && ! VisitorRequest::extract( 'No request here.' )['marker'], 'a request line that could not be read is still noticed' );
$cut = VisitorRequest::extract( "I've passed it on. [[request: {\"name\":\"Ana\"" );
check( $cut['marker'] && null === $cut['request'] && "I've passed it on." === $cut['text'], 'a request line cut off by the length cap is removed and noticed' );

// ---- the rest of the prompt follows live booking

$cal  = 'https://calendar.app.google/eHBpwTPmRMFdsjBw5';
$live = new ChatBrain( new FakeProvider( array() ), new NoKnowledge(), array( 'requests' => true, 'booking_url' => $cal, 'live_booking' => true ) );
$sys  = $live->system( array( 'channel' => 'web' ) );
check( ! str_contains( $sys, 'You cannot book or hold a time yourself' ) && str_contains( $sys, 'book an appointment with the booking tools' ), 'with live booking, the chat is not told it cannot book' );
check( str_contains( $sys, 'For appointments, use the booking tools' ) && str_contains( $sys, '[[booking]]' ) && str_contains( $sys, '[[form:' ), 'the form and the calendar button stay as fallbacks' );
$agent = $live->system( array( 'channel' => 'agent' ) );
check( str_contains( $agent, 'If the booking tools cannot book a time' ) && ! str_contains( $agent, 'You cannot book or hold a time yourself' ), 'personal agents get the calendar address only as a fallback' );
check( ! str_contains( $live->system( array( 'channel' => 'voice' ) ), 'booking tools described below' ), 'voice is not told it can book' );
$plain = implode( "\n", VisitorRequest::instructions( '', false, true ) );
check( str_contains( $plain, 'For appointments, use the booking tools' ) && ! str_contains( $plain, '[[booking]]' ), 'live booking without a calendar page offers no button' );
