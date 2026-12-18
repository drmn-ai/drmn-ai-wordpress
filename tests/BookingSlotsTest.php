<?php
/**
 * Chat booking: reading the owner's hours, finding open times, the Google calls, and the prompt.
 */

declare(strict_types=1);

use DoormanAi\Core\BookingSlots;
use DoormanAi\Core\ChatBrain;
use DoormanAi\Core\GoogleCalendar;
use DoormanAi\Core\VisitorRequest;
use DoormanAi\WordPress\Capabilities\CalendarBooking;

// ---- hours

$hours = BookingSlots::parseHours( "Mon-Fri 10:00-18:00\nSat 10-14\n# closed Sunday\nnonsense line\nTue, Thu 19:00-20:30" );
check( array( 1, 2, 3, 4, 5, 6 ) === array_keys( $hours ), 'weekdays and Saturday are read, the comment and the bad line are skipped' );
check( array( array( 600, 1080 ), array( 1140, 1230 ) ) === $hours[2], 'a later line adds hours to the same day, in order' );
check( array( array( 600, 840 ) ) === $hours[6], 'bare hours read as whole hours' );
check( array( 7 => array( array( 540, 780 ) ), 1 => array( array( 540, 780 ) ) ) == BookingSlots::parseHours( 'Sun-Mon 9am-1pm' ), 'a range can wrap past Sunday, and am/pm reads' );
check( array( array( 540, 720 ), array( 840, 1080 ) ) === BookingSlots::parseHours( 'Wednesday 9:00-12:00, 14:00-18:00' )[3], 'full day names and two ranges on one line' );
check( array() === BookingSlots::parseHours( "Mon 18:00-10:00\nFunday 9-5\nMon 25:00-26:00" ), 'backwards ranges, unknown days and impossible times are dropped' );
check( array( 1 => array( array( 600, 1080 ) ) ) == array_slice( BookingSlots::parseHours( BookingSlots::DEFAULT_HOURS ), 0, 1, true ), 'the default hours read' );

// ---- open times

$la    = new DateTimeZone( 'America/Los_Angeles' );
$now   = ( new DateTimeImmutable( '2026-12-21 08:00', $la ) )->getTimestamp(); // A Monday.
$rules = array( 'length' => 60, 'buffer' => 0, 'notice' => 120, 'days' => 7 );
$week  = BookingSlots::parseHours( 'Mon-Fri 10:00-12:00' );
$open  = BookingSlots::open( $week, array(), $now, $la, $rules );
$first = ( new DateTimeImmutable( '@' . $open[0] ) )->setTimezone( $la );
check( '2026-12-21 10:00' === $first->format( 'Y-m-d H:i' ), 'two hours of notice from 8 AM allows 10 AM the same day' );
check( 3 === count( array_filter( $open, static fn( int $t ): bool => ( new DateTimeImmutable( '@' . $t ) )->setTimezone( $la )->format( 'Y-m-d' ) === '2026-12-21' ) ), 'a two hour window holds 10:00, 10:30 and 11:00 for a one hour appointment' );
$late = BookingSlots::open( $week, array(), ( new DateTimeImmutable( '2026-12-21 09:31', $la ) )->getTimestamp(), $la, $rules );
check( '2026-12-21 11:30' !== ( new DateTimeImmutable( '@' . $late[0] ) )->setTimezone( $la )->format( 'Y-m-d H:i' ) && '2026-12-22 10:00' === ( new DateTimeImmutable( '@' . $late[0] ) )->setTimezone( $la )->format( 'Y-m-d H:i' ), 'a time inside the notice is skipped' );

$busy = array( array( ( new DateTimeImmutable( '2026-12-22 10:30', $la ) )->getTimestamp(), ( new DateTimeImmutable( '2026-12-22 11:00', $la ) )->getTimestamp() ) );
$tue  = array_map( static fn( int $t ): string => ( new DateTimeImmutable( '@' . $t ) )->setTimezone( $la )->format( 'H:i' ), array_values( array_filter( BookingSlots::open( $week, $busy, $now, $la, $rules ), static fn( int $t ): bool => ( new DateTimeImmutable( '@' . $t ) )->setTimezone( $la )->format( 'Y-m-d' ) === '2026-12-22' ) ) );
check( array( '11:00' ) === $tue, 'a busy half hour blocks every appointment that overlaps it' );
$buffered = $rules;
$buffered['buffer'] = 15;
$tue = array_values( array_filter( BookingSlots::open( $week, $busy, $now, $la, $buffered ), static fn( int $t ): bool => ( new DateTimeImmutable( '@' . $t ) )->setTimezone( $la )->format( 'Y-m-d' ) === '2026-12-22' ) );
check( array() === $tue, 'the buffer keeps 11:00 clear of a meeting that ends at 11:00' );
check( array() === BookingSlots::open( array(), array(), $now, $la, $rules ), 'no hours, no times' );

// ---- picking a few

$pick = BookingSlots::pick( $open, $la );
$days = array_map( static fn( int $t ): string => ( new DateTimeImmutable( '@' . $t ) )->setTimezone( $la )->format( 'D H:i' ), $pick );
check( array( 'Mon 10:00', 'Tue 10:00', 'Wed 10:00' ) === $days, 'three options on three different days first' );
$one   = BookingSlots::open( BookingSlots::parseHours( 'Mon 9:00-18:00' ), array(), $now - 7200, $la, array( 'length' => 30, 'buffer' => 0, 'notice' => 0, 'days' => 1 ) );
$spread = array_map( static fn( int $t ): string => ( new DateTimeImmutable( '@' . $t ) )->setTimezone( $la )->format( 'H:i' ), BookingSlots::pick( $one, $la ) );
check( array( '09:00', '11:00', '13:00' ) === $spread, 'on a single day the options are at least two hours apart' );
$after = array_map( static fn( int $t ): string => ( new DateTimeImmutable( '@' . $t ) )->setTimezone( $la )->format( 'H:i' ), BookingSlots::pick( $one, $la, 3, 'afternoon' ) );
check( array( '12:00', '14:00', '16:00' ) === $after, 'afternoon keeps noon to 5 PM' );
check( 1 === count( BookingSlots::pick( $one, $la, 3, 'evening' ) ), 'evening keeps 5 PM on, and two options on one day stay two hours apart' );
$from = array_map( static fn( int $t ): string => ( new DateTimeImmutable( '@' . $t ) )->setTimezone( $la )->format( 'Y-m-d' ), BookingSlots::pick( $open, $la, 3, '', '2026-12-24' ) );
check( '2026-12-24' === $from[0], 'from_date skips earlier days' );
check( 2 === count( BookingSlots::pick( $open, $la, 2 ) ), 'the number offered can be capped' );

// ---- one time, checked again just before booking

$monTen = ( new DateTimeImmutable( '2026-12-22 10:00', $la ) )->getTimestamp();
check( BookingSlots::bookable( $monTen, $week, array(), $now, $la, $rules ), 'an open time can be booked' );
check( ! BookingSlots::bookable( $monTen, $week, $busy, $now, $la, $rules ), 'a time that became busy cannot' );
check( ! BookingSlots::bookable( $monTen + 600, $week, array(), $now, $la, $rules ), 'a time off the half-hour grid cannot' );
check( ! BookingSlots::bookable( ( new DateTimeImmutable( '2026-12-22 11:30', $la ) )->getTimestamp(), $week, array(), $now, $la, $rules ), 'an appointment that would run past closing cannot' );
check( ! BookingSlots::bookable( ( new DateTimeImmutable( '2026-12-26 10:00', $la ) )->getTimestamp(), $week, array(), $now, $la, $rules ), 'a day without hours cannot' );
check( ! BookingSlots::bookable( ( new DateTimeImmutable( '2027-01-05 10:00', $la ) )->getTimestamp(), $week, array(), $now, $la, $rules ), 'a time past the booking window cannot' );
check( ! BookingSlots::bookable( $now + 3600, BookingSlots::parseHours( 'Mon 8:00-18:00' ), array(), $now, $la, $rules ), 'a time inside the notice cannot' );

// ---- times as text

check( '2026-12-22T10:00:00-08:00' === BookingSlots::iso( $monTen, $la ), 'the start is ISO 8601 with the site offset' );
check( $monTen === BookingSlots::parseIso( '2026-12-22T10:00:00-08:00' ) && $monTen === BookingSlots::parseIso( '2026-12-22T18:00:00Z' ), 'ISO times with an offset read back' );
check( null === BookingSlots::parseIso( '2026-12-22 10:00' ) && null === BookingSlots::parseIso( 'next Tuesday' ), 'a time without an offset, or free text, is refused' );
check( 'Tue, Dec 22 at 10:00 AM (PST)' === BookingSlots::label( $monTen, $la ), 'the label reads like a person would say it' );

// ---- Google calls, with a fake network

$sent = array();
$reply = array();
$send = static function ( string $method, string $url, array $headers, ?string $body ) use ( &$sent, &$reply ): ?array {
	$sent[] = array( $method, $url, $headers, $body );
	return array_shift( $reply );
};
$google = new GoogleCalendar( 'id.apps.googleusercontent.com', 's3cret', 'https://example.org/wp-admin/admin-post.php?action=doorman_ai_google_callback', Closure::fromCallable( $send ) );
$auth   = $google->authUrl( 'st4te' );
parse_str( (string) parse_url( $auth, PHP_URL_QUERY ), $q );
check( str_starts_with( $auth, 'https://accounts.google.com/o/oauth2/v2/auth?' ) && 'offline' === $q['access_type'] && 'consent' === $q['prompt'] && 'st4te' === $q['state'], 'the sign-in link asks for offline access and carries the state' );
check( str_contains( $q['scope'], 'calendar.freebusy' ) && str_contains( $q['scope'], 'calendar.events' ) && ! str_contains( $q['scope'], 'auth/calendar ' ) && ! str_ends_with( $q['scope'], 'auth/calendar' ), 'it asks for free/busy and events only, not the whole calendar' );
check( 'https://example.org/wp-admin/admin-post.php?action=doorman_ai_google_callback' === $q['redirect_uri'], 'the redirect address goes through unchanged' );

$payload = rtrim( strtr( base64_encode( '{"email":"owner@example.com"}' ), '+/', '-_' ), '=' );
$reply   = array( array( 'status' => 200, 'body' => json_encode( array( 'refresh_token' => 'r1', 'access_token' => 'a1', 'expires_in' => 3599, 'id_token' => "x.{$payload}.y", 'scope' => GoogleCalendar::SCOPES ) ) ) );
$tokens  = $google->exchange( 'c0de' );
check( null !== $tokens && 'r1' === $tokens['refresh'] && 'owner@example.com' === $tokens['email'], 'the code becomes a refresh token, and the account email is read' );
check( 'https://oauth2.googleapis.com/token' === $sent[0][1] && str_contains( (string) $sent[0][3], 'grant_type=authorization_code' ) && str_contains( (string) $sent[0][3], 'client_secret=s3cret' ), 'the code is traded at Google\'s token endpoint' );
$reply = array( array( 'status' => 200, 'body' => '{"access_token":"a1"}' ) );
check( null === $google->exchange( 'c0de' ), 'no refresh token, no connection' );
$reply = array( array( 'status' => 400, 'body' => '{"error":"invalid_grant"}' ) );
check( null === $google->refresh( 'r1' ), 'a refused refresh says so' );
check( $google->refused(), 'a revoked grant counts as refused' );
$reply = array( array( 'status' => 503, 'body' => '{"error":"backend_error"}' ) );
check( null === $google->refresh( 'r1' ) && ! $google->refused(), 'a Google outage fails the call but is not a refusal' );
$reply = array( null );
check( null === $google->refresh( 'r1' ) && ! $google->refused(), 'a timeout is not a refusal' );
check( GoogleCalendar::isRefusal( 401, '{"error":"invalid_client"}' ) && GoogleCalendar::isRefusal( 400, '{"error":"unauthorized_client"}' ), 'a removed client counts as refused' );
check( ! GoogleCalendar::isRefusal( 400, '{"error":"invalid_request"}' ) && ! GoogleCalendar::isRefusal( 500, '{"error":"invalid_grant"}' ) && ! GoogleCalendar::isRefusal( 400, 'not json' ), 'other errors are not' );

$sent  = array();
$reply = array( array( 'status' => 200, 'body' => '{"calendars":{"primary":{"busy":[{"start":"2026-12-22T18:30:00Z","end":"2026-12-22T19:00:00Z"}]}}}' ) );
$busy2 = $google->busy( 'a1', 'primary', $now, $now + 86400 * 7 );
check( array( array( strtotime( '2026-12-22T18:30:00Z' ), strtotime( '2026-12-22T19:00:00Z' ) ) ) === $busy2, 'busy times are read' );
check( 'Bearer a1' === $sent[0][2]['Authorization'] && str_ends_with( $sent[0][1], '/freeBusy' ), 'free/busy is asked with the access token' );
$reply = array( array( 'status' => 200, 'body' => '{"calendars":{"primary":{"errors":[{"reason":"notFound"}]}}}' ) );
check( null === $google->busy( 'a1', 'primary', $now, $now + 3600 ), 'a calendar error is not read as a free day' );
$reply = array( array( 'status' => 200, 'body' => '{"calendars":{"owner@example.com":{"busy":[{"start":"2026-12-22T18:30:00Z","end":"2026-12-22T19:00:00Z"}]}}}' ) );
check( array( array( strtotime( '2026-12-22T18:30:00Z' ), strtotime( '2026-12-22T19:00:00Z' ) ) ) === $google->busy( 'a1', 'primary', $now, $now + 3600 ), 'an answer keyed by the address instead of primary is still read' );
$reply = array( array( 'status' => 200, 'body' => '{"calendars":{"a@example.com":{"busy":[]},"b@example.com":{"busy":[]}}}' ) );
check( null === $google->busy( 'a1', 'primary', $now, $now + 3600 ), 'an answer for other calendars is not read as a free day' );

$sent  = array();
$reply = array( array( 'status' => 200, 'body' => '{"id":"ev1","htmlLink":"https://calendar.google.com/event?eid=1"}' ) );
$made  = $google->insert( 'a1', 'team@group.calendar.google.com', array( 'summary' => 'x' ) );
check( null !== $made && 'ev1' === $made['id'], 'an event is added' );
check( str_contains( $sent[0][1], 'calendars/team%40group.calendar.google.com/events?sendUpdates=all' ), 'the invitation is emailed, and the calendar id is escaped' );
$reply = array( array( 'status' => 409, 'body' => '{}' ) );
check( null === $google->insert( 'a1', 'primary', array() ), 'a refused event says so' );
check( '' === GoogleCalendar::emailFromIdToken( 'not.a-token' ) && '' === GoogleCalendar::emailFromIdToken( '' ), 'a bad ID token gives no email' );

// ---- what the assistant is told

$web = implode( "\n", CalendarBooking::instructions( 'web', 'Studio at 12 Main St.' ) );
check( str_contains( $web, 'find_times' ) && str_contains( $web, 'book_time' ) && str_contains( $web, 'two or three' ), 'the web chat offers two or three times with the tools' );
check( str_contains( $web, 'only after they clearly say yes' ) && str_contains( $web, 'Never name a time the tool did not return' ), 'it books only after a clear yes, and invents no times' );
check( str_contains( $web, 'Studio at 12 Main St.' ), 'the owner\'s appointment details are passed on' );
check( str_contains( implode( "\n", CalendarBooking::instructions( 'agent' ) ), 'the user' ) && ! str_contains( implode( "\n", CalendarBooking::instructions( 'agent' ) ), 'typed' ), 'a personal agent gets the same steps, without the typed email rule' );
check( ! str_contains( implode( "\n", CalendarBooking::instructions( 'voice' ) ), 'book_time' ), 'voice points to the chat instead of booking' );
$noop  = static fn(): array => array();
$tools = CalendarBooking::toolDefinitions( $noop, $noop );
check( array( 'find_times', 'book_time' ) === array_column( $tools, 'name' ), 'two tools' );
check( array( 'web', 'agent' ) === $tools[0]['channels'] && array( 'web', 'agent' ) === $tools[1]['channels'], 'the tools are for the web chat and personal agents, not voice' );
check( array( 'start', 'name', 'email' ) === $tools[1]['parameters']['required'], 'booking needs the start, a name and an email' );

$event = CalendarBooking::event( $monTen, 45, $la, array( 'name' => 'Ada', 'email' => 'ada@example.com', 'topic' => 'Wedding outfit', 'title' => 'Style consultation', 'details' => 'Studio at 12 Main St.', 'site' => "Ada's Bikes", 'channel' => 'web' ) );
check( 'Style consultation with Ada' === $event['summary'], 'the event is named for the appointment and the visitor' );
check( '2026-12-22T10:00:00-08:00' === $event['start']['dateTime'] && '2026-12-22T10:45:00-08:00' === $event['end']['dateTime'] && 'America/Los_Angeles' === $event['start']['timeZone'], 'it runs for the appointment length in the site time zone' );
check( array( array( 'email' => 'ada@example.com', 'displayName' => 'Ada' ) ) === $event['attendees'], 'the visitor is the guest' );
check( str_contains( $event['description'], 'Wedding outfit' ) && str_contains( $event['description'], 'Studio at 12 Main St.' ) && str_contains( $event['description'], "the chat on Ada's Bikes" ), 'the invitation says what it is about, where, and how it was booked' );
check( false === $event['guestsCanSeeOtherGuests'] && false === $event['guestsCanInviteOthers'], 'guests cannot see or invite others' );
check( 'Consultation with Ada' === CalendarBooking::event( $monTen, 60, $la, array( 'name' => 'Ada', 'email' => 'a@b.co', 'topic' => '', 'title' => '', 'details' => '', 'site' => 'X', 'channel' => 'agent' ) )['summary'], 'the default appointment name' );

