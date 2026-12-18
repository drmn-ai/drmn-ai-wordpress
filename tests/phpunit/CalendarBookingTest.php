<?php
/**
 * Booking in the chat: who may book, the checks before an event is added, the lock, the Google
 * connection's failure modes, and the connect, callback and disconnect screens.
 *
 * Copyright (C) 2026 Arnaud Budkiewicz
 */

declare(strict_types=1);

namespace DoormanAi\Tests;

use DoormanAi\Core\BookingSlots;
use DoormanAi\WordPress\Capabilities\CalendarBooking;
use DoormanAi\WordPress\Plugin;
use DoormanTestStop;
use PHPUnit\Framework\TestCase;

final class CalendarBookingTest extends TestCase {

	/** @var array<int,array{method:string,url:string,body:?string}> */
	private array $calls = array();

	/** @var array{status:int,body:string}|null */
	private ?array $tokenReply = null;

	/** @var array{status:int,body:string}|null */
	private ?array $insertReply = null;

	/** @var array<int,array{start:string,end:string}> */
	private array $busy = array();

	protected function setUp(): void {
		$GLOBALS['doorman_test_options']    = array(
			Plugin::OPTION => array(
				'capabilities' => array(
					'calendar-booking' => array(
						'enabled'       => 1,
						'client_id'     => 'client.apps',
						'client_secret' => 'secret',
						'hours'         => 'Mon-Sun 08:00-20:00',
						'notice'        => '0',
						'days'          => '30',
						'length'        => '60',
					),
				),
			),
			CalendarBooking::TOKENS => array( 'refresh' => 'r1', 'email' => 'owner@example.com' ),
			'admin_email'           => 'admin@example.com',
		);
		$GLOBALS['doorman_test_transients'] = array( 'doorman_ai_google_access' => 'a1' );
		$GLOBALS['doorman_test_mail']       = array();
		$GLOBALS['doorman_test_caps']       = array();
		$GLOBALS['doorman_test_nonce']      = '';
		$GLOBALS['wpdb']->rows              = array();
		$_SERVER['REMOTE_ADDR']             = '203.0.113.7';
		$_GET                               = array();
		$this->calls                        = array();
		$this->tokenReply                   = null;
		$this->insertReply                  = null;
		$this->busy                         = array();
	}

	public function testTheWidgetsDirectToolRouteGetsNoBookingTools(): void {
		$booking = $this->booking();
		$this->assertCount( 2, $booking->tools( array( 'channel' => 'web' ) ) );
		$this->assertSame( array(), $booking->tools( array( 'channel' => 'web', 'direct' => true ) ) );

		$out = $booking->bookTime( $this->args(), array( 'channel' => 'web', 'direct' => true, 'user_text' => 'ada@example.com' ) );
		$this->assertArrayHasKey( 'error', $out );
		$this->assertSame( array(), $this->calls, 'nothing reaches Google' );
	}

	public function testAWebBookingNeedsTheVisitorsOwnWordsWithTheEmail(): void {
		$booking = $this->booking();

		$this->assertArrayHasKey( 'error', $booking->bookTime( $this->args(), array( 'channel' => 'web' ) ) );
		$this->assertArrayHasKey( 'error', $booking->bookTime( $this->args(), array( 'channel' => 'web', 'user_text' => '   ' ) ) );
		$out = $booking->bookTime( $this->args(), array( 'channel' => 'web', 'user_text' => 'Book me in please' ) );
		$this->assertStringContainsString( 'does not appear', $out['error'] );
		$this->assertSame( array(), $this->inserts() );
	}

	public function testAConfirmedTimeIsBookedWithTheVisitorAsTheOnlyGuest(): void {
		$out = $this->booking()->bookTime( $this->args(), $this->web() );

		$this->assertTrue( $out['booked'] ?? false );
		$inserts = $this->inserts();
		$this->assertCount( 1, $inserts );
		$this->assertStringContainsString( 'calendars/primary/events?sendUpdates=all', $inserts[0]['url'] );
		$event = json_decode( (string) $inserts[0]['body'], true );
		$this->assertSame( array( array( 'email' => 'ada@example.com', 'displayName' => 'Ada' ) ), $event['attendees'] );
		$this->assertSame( array(), $GLOBALS['wpdb']->rows, 'the lock is let go' );
	}

	public function testAgentConversationsBookWithoutVisitorText(): void {
		$out = $this->booking()->bookTime( $this->args(), array( 'channel' => 'agent' ) );
		$this->assertTrue( $out['booked'] ?? false );
	}

	public function testABusyTimeIsRefusedAndTheSiteCountIsGivenBack(): void {
		$start      = $this->start();
		$this->busy = array( array( 'start' => gmdate( 'c', $start - 1800 ), 'end' => gmdate( 'c', $start + 1800 ) ) );

		$out = $this->booking()->bookTime( $this->args(), $this->web() );

		$this->assertStringContainsString( 'no longer open', $out['error'] );
		$this->assertSame( array(), $this->inserts() );
		$this->assertSame( 0, $this->booking()->usedToday( 'site' ) );
		$this->assertSame( array(), $GLOBALS['wpdb']->rows );
	}

	public function testAFailedInsertIsNotReportedAsBooked(): void {
		$this->insertReply = array( 'status' => 500, 'body' => '{}' );

		$out = $this->booking()->bookTime( $this->args(), $this->web() );

		$this->assertArrayNotHasKey( 'booked', $out );
		$this->assertStringContainsString( 'did not accept', $out['error'] );
		$this->assertSame( 0, $this->booking()->usedToday( 'site' ) );
		$this->assertSame( 0, $this->booking()->usedToday( 'visitor' ) );
	}

	public function testOneVisitorBooksAtMostTwoTimesADay(): void {
		$booking = $this->booking();
		$this->assertTrue( $booking->bookTime( $this->args( 0 ), $this->web() )['booked'] ?? false );
		$this->assertTrue( $booking->bookTime( $this->args( 2 ), $this->web() )['booked'] ?? false );
		$third = $booking->bookTime( $this->args( 4 ), $this->web() );
		$this->assertStringContainsString( 'too many', $third['error'] );
		$this->assertCount( 2, $this->inserts() );
	}

	public function testABookingInProgressHoldsOffASecondOne(): void {
		$GLOBALS['wpdb']->rows['doorman_ai_booking_lock'] = (string) time();
		$out = $this->booking()->bookTime( $this->args(), $this->web() );
		$this->assertStringContainsString( 'same moment', $out['error'] );
		$this->assertSame( array(), $this->inserts() );
		$this->assertSame( 0, $this->booking()->usedToday( 'site' ) );

		$GLOBALS['wpdb']->rows['doorman_ai_booking_lock'] = (string) ( time() - 120 );
		$this->assertTrue( $this->booking()->bookTime( $this->args(), $this->web() )['booked'] ?? false, 'a lock left by a dead request is taken over' );
	}

	public function testAGoogleOutageFailsTheCallButKeepsBookingOn(): void {
		unset( $GLOBALS['doorman_test_transients']['doorman_ai_google_access'] );
		$this->tokenReply = array( 'status' => 503, 'body' => '{"error":"backend_error"}' );

		$out = $this->booking()->bookTime( $this->args(), $this->web() );

		$this->assertArrayHasKey( 'error', $out );
		$this->assertArrayNotHasKey( 'broken', $GLOBALS['doorman_test_options'][ CalendarBooking::TOKENS ] );
		$this->assertSame( array(), $GLOBALS['doorman_test_mail'] );
		$this->assertTrue( $this->booking()->connected() );
	}

	public function testARevokedGrantPausesBookingAndTellsTheOwnerOnce(): void {
		unset( $GLOBALS['doorman_test_transients']['doorman_ai_google_access'] );
		$this->tokenReply = array( 'status' => 400, 'body' => '{"error":"invalid_grant"}' );

		$this->booking()->bookTime( $this->args(), $this->web() );
		$this->booking()->bookTime( $this->args(), $this->web() );

		$this->assertArrayHasKey( 'broken', $GLOBALS['doorman_test_options'][ CalendarBooking::TOKENS ] );
		$this->assertCount( 1, $GLOBALS['doorman_test_mail'] );
		$this->assertSame( 'admin@example.com', $GLOBALS['doorman_test_mail'][0]['to'] );
		$this->assertFalse( $this->booking()->connected() );
	}

	public function testANoticeOfZeroAllowsLaterTimesToday(): void {
		$this->assertSame( 0, $this->booking()->rules()['notice'] );
		$GLOBALS['doorman_test_options'][ Plugin::OPTION ]['capabilities']['calendar-booking']['notice'] = '';
		$this->assertSame( 24 * 60, $this->booking()->rules()['notice'] );
	}

	public function testConnectNeedsAnAdminAndTheNonce(): void {
		$this->assertStop( 'die', fn() => $this->booking()->connect() );

		$GLOBALS['doorman_test_caps']['manage_options'] = true;
		$this->assertStop( 'die', fn() => $this->booking()->connect() );

		$GLOBALS['doorman_test_nonce'] = 'doorman_ai_google_connect';
		$stop                          = $this->assertStop( 'redirect', fn() => $this->booking()->connect() );
		$this->assertStringStartsWith( 'https://accounts.google.com/', $stop->target );
		$state = $GLOBALS['doorman_test_transients']['doorman_ai_google_state_1'];
		$this->assertStringContainsString( 'state=' . $state, $stop->target );
	}

	public function testTheCallbackChecksTheStateAndBothPermissions(): void {
		$GLOBALS['doorman_test_caps']['manage_options'] = true;
		unset( $GLOBALS['doorman_test_options'][ CalendarBooking::TOKENS ] );

		$GLOBALS['doorman_test_transients']['doorman_ai_google_state_1'] = 'good';
		$_GET = array( 'state' => 'forged', 'code' => 'c1' );
		$this->assertStop( 'redirect', fn() => $this->booking()->callback() );
		$this->assertArrayNotHasKey( CalendarBooking::TOKENS, $GLOBALS['doorman_test_options'] );
		$this->assertSame( array(), $this->callsTo( 'oauth2.googleapis.com/token' ), 'a wrong state never reaches Google' );

		$GLOBALS['doorman_test_transients']['doorman_ai_google_state_1'] = 'good';
		$_GET             = array( 'state' => 'good', 'code' => 'c1' );
		$this->tokenReply = array( 'status' => 200, 'body' => '{"access_token":"a2","refresh_token":"r2","expires_in":3600,"scope":"openid email https://www.googleapis.com/auth/calendar.freebusy"}' );
		$this->assertStop( 'redirect', fn() => $this->booking()->callback() );
		$this->assertArrayNotHasKey( CalendarBooking::TOKENS, $GLOBALS['doorman_test_options'], 'a missing permission is not saved' );
		$this->assertCount( 1, $this->callsTo( 'oauth2.googleapis.com/revoke' ) );

		$GLOBALS['doorman_test_transients']['doorman_ai_google_state_1'] = 'good';
		$this->tokenReply = array( 'status' => 200, 'body' => '{"access_token":"a2","refresh_token":"r2","expires_in":3600,"scope":"https://www.googleapis.com/auth/calendar.freebusy https://www.googleapis.com/auth/calendar.events"}' );
		$this->assertStop( 'redirect', fn() => $this->booking()->callback() );
		$this->assertSame( 'r2', $GLOBALS['doorman_test_options'][ CalendarBooking::TOKENS ]['refresh'] );
		$this->assertArrayNotHasKey( 'doorman_ai_google_state_1', $GLOBALS['doorman_test_transients'], 'a state is used once' );
	}

	public function testDisconnectRevokesAndForgetsTheToken(): void {
		$GLOBALS['doorman_test_caps']['manage_options'] = true;
		$GLOBALS['doorman_test_nonce']                  = 'doorman_ai_google_disconnect';

		$this->assertStop( 'redirect', fn() => $this->booking()->disconnect() );

		$this->assertCount( 1, $this->callsTo( 'oauth2.googleapis.com/revoke' ) );
		$this->assertArrayNotHasKey( CalendarBooking::TOKENS, $GLOBALS['doorman_test_options'] );
		$this->assertArrayNotHasKey( 'doorman_ai_google_access', $GLOBALS['doorman_test_transients'] );
	}

	// ---------------------------------------------------------------- helpers

	private function booking(): TestableCalendarBooking {
		return new TestableCalendarBooking( new Plugin(), \Closure::fromCallable( array( $this, 'google' ) ) );
	}

	/**
	 * The fake Google: token, revoke, free/busy and insert.
	 *
	 * @param array<string,string> $headers
	 * @return array{status:int,body:string}|null
	 */
	public function google( string $method, string $url, array $headers, ?string $body ): ?array {
		$this->calls[] = array( 'method' => $method, 'url' => $url, 'body' => $body );
		if ( str_contains( $url, 'oauth2.googleapis.com/token' ) ) {
			return $this->tokenReply ?? array( 'status' => 200, 'body' => '{"access_token":"a1","expires_in":3600}' );
		}
		if ( str_contains( $url, 'oauth2.googleapis.com/revoke' ) ) {
			return array( 'status' => 200, 'body' => '' );
		}
		if ( str_contains( $url, '/freeBusy' ) ) {
			return array( 'status' => 200, 'body' => (string) json_encode( array( 'calendars' => array( 'primary' => array( 'busy' => $this->busy ) ) ) ) );
		}
		if ( str_contains( $url, '/events' ) ) {
			return $this->insertReply ?? array( 'status' => 200, 'body' => '{"id":"ev' . count( $this->calls ) . '","htmlLink":"https://calendar.example/ev"}' );
		}
		return null;
	}

	/** Tomorrow at 10:00 in the site's time zone, plus some hours. */
	private function start( int $plusHours = 0 ): int {
		$day = new \DateTimeImmutable( 'tomorrow 10:00', wp_timezone() );
		return $day->getTimestamp() + $plusHours * 3600;
	}

	/** @return array<string,string> */
	private function args( int $plusHours = 0 ): array {
		return array(
			'start' => BookingSlots::iso( $this->start( $plusHours ), wp_timezone() ),
			'name'  => 'Ada',
			'email' => 'ada@example.com',
			'topic' => 'A first consultation',
		);
	}

	/** @return array<string,string> */
	private function web(): array {
		return array(
			'channel'   => 'web',
			'user_text' => "Hi, I'd like an appointment\nI'm Ada, ada@example.com",
		);
	}

	/** @return array<int,array{method:string,url:string,body:?string}> */
	private function inserts(): array {
		return $this->callsTo( '/events' );
	}

	/** @return array<int,array{method:string,url:string,body:?string}> */
	private function callsTo( string $part ): array {
		return array_values( array_filter( $this->calls, fn( $call ) => str_contains( $call['url'], $part ) ) );
	}

	private function assertStop( string $kind, callable $run ): DoormanTestStop {
		try {
			$run();
		} catch ( DoormanTestStop $stop ) {
			$this->assertSame( $kind, $stop->kind );
			return $stop;
		}
		$this->fail( 'Expected a ' . $kind . '.' );
	}
}

/** Reads the day's booking counters, which are otherwise private to the limiter. */
final class TestableCalendarBooking {

	private CalendarBooking $inner;

	public function __construct( private Plugin $plugin, \Closure $transport ) {
		$this->inner = new CalendarBooking( $plugin, $transport );
	}

	public function usedToday( string $who ): int {
		$day = gmdate( 'Ymd' );
		return 'site' === $who
			? $this->plugin->limits()->used( 'book_site_' . $day )
			: $this->plugin->limits()->used( 'book_' . \DoormanAi\WordPress\Limits::visitor() . '_' . $day );
	}

	/** @param array<int,mixed> $args */
	public function __call( string $name, array $args ) {
		return $this->inner->$name( ...$args );
	}
}
