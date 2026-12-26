<?php
/**
 * Booking appointments in the chat, on the site owner's Google Calendar.
 *
 * The assistant looks up open times, offers two or three, reads the chosen one back, and books
 * it only after the visitor confirms. Google then emails the visitor an invitation.
 *
 * Copyright (C) 2026 Arnaud Budkiewicz
 *
 * @package DoormanAi
 */

declare(strict_types=1);

namespace DoormanAi\WordPress\Capabilities;

defined( 'ABSPATH' ) || exit;

use DoormanAi\Core\BookingSlots;
use DoormanAi\Core\GoogleCalendar;
use DoormanAi\Core\Lead;
use DoormanAi\WordPress\Limits;
use DoormanAi\WordPress\Plugin;

final class CalendarBooking extends PluginCapability {

	/** The refresh token and who connected it. Not autoloaded. */
	public const TOKENS = 'doorman_ai_google';

	private const ACCESS = 'doorman_ai_google_access';

	/** Bookings per visitor and for the whole site, each day. */
	public const VISITOR_LIMIT = 2;
	public const SITE_LIMIT    = 20;

	/** @var array<string,array<string,string>> Bookings made during this request, by start and email. */
	private array $booked = array();

	/** @param \Closure|null $transport How Google is called. Tests pass a fake; the site uses send(). */
	public function __construct( Plugin $plugin, private ?\Closure $transport = null ) {
		parent::__construct( $plugin );
	}

	public function id(): string {
		return 'calendar-booking';
	}

	public function title(): string {
		return __( 'Book appointments in the chat (Google Calendar)', 'doorman-ai' );
	}

	public function description(): string {
		return __( 'The assistant checks your Google Calendar for open times within your hours, offers two or three, and books the one the visitor confirms. Google emails them the invitation. It reads only free and busy times, never what your events are. Connect your Google account below this form once you have saved a client ID and secret.', 'doorman-ai' );
	}

	public function meta(): array {
		return array(
			'source' => 'bundled',
			'tier'   => 'core',
		);
	}

	public function defaultEnabled(): bool {
		return false;
	}

	public function fields(): array {
		return array(
			array(
				'key'   => 'client_id',
				'type'  => 'text',
				'label' => __( 'Google client ID', 'doorman-ai' ),
				'help'  => __( 'From an OAuth client of type Web application in Google Cloud, with the Google Calendar API turned on. See the redirect address below this form.', 'doorman-ai' ),
			),
			array(
				'key'   => 'client_secret',
				'type'  => 'secret',
				'label' => __( 'Google client secret', 'doorman-ai' ),
				'help'  => __( 'Stored in this site\'s database and never sent to the browser.', 'doorman-ai' ),
			),
			array(
				'key'         => 'calendar',
				'type'        => 'text',
				'label'       => __( 'Calendar', 'doorman-ai' ),
				'placeholder' => 'primary',
				'help'        => __( 'Optional. Leave empty for the main calendar of the connected account, or paste another calendar\'s ID.', 'doorman-ai' ),
			),
			array(
				'key'         => 'hours',
				'type'        => 'textarea',
				'label'       => __( 'Hours you can be booked', 'doorman-ai' ),
				'placeholder' => "Mon-Fri 10:00-18:00\nSat 10:00-14:00",
				/* translators: %s: the site's time zone, such as America/Los_Angeles */
				'help'        => sprintf( __( 'One rule a line, such as "Mon-Fri 10:00-18:00" or "Tue, Thu 9:00-12:00, 14:00-18:00". In the site\'s time zone, %s. Empty means Mon-Fri 10:00-18:00.', 'doorman-ai' ), wp_timezone_string() ),
			),
			array(
				'key'   => 'length',
				'type'  => 'number',
				'label' => __( 'Appointment length (minutes)', 'doorman-ai' ),
				'help'  => __( 'Empty means 60.', 'doorman-ai' ),
			),
			array(
				'key'   => 'buffer',
				'type'  => 'number',
				'label' => __( 'Free time around each appointment (minutes)', 'doorman-ai' ),
				'help'  => __( 'Kept clear before and after. Empty means none.', 'doorman-ai' ),
			),
			array(
				'key'   => 'notice',
				'type'  => 'number',
				'label' => __( 'Minimum notice (hours)', 'doorman-ai' ),
				'help'  => __( 'How soon the earliest time can be. Empty means 24. 0 allows any later time today.', 'doorman-ai' ),
			),
			array(
				'key'   => 'days',
				'type'  => 'number',
				'label' => __( 'How far ahead (days)', 'doorman-ai' ),
				'help'  => __( 'Empty means 21. At most 60.', 'doorman-ai' ),
			),
			array(
				'key'         => 'title',
				'type'        => 'text',
				'label'       => __( 'Appointment name', 'doorman-ai' ),
				'placeholder' => __( 'Consultation', 'doorman-ai' ),
				'help'        => __( 'Used in the event title, such as "Consultation with Ada".', 'doorman-ai' ),
			),
			array(
				'key'   => 'details',
				'type'  => 'textarea',
				'label' => __( 'Details in the invitation', 'doorman-ai' ),
				'help'  => __( 'Optional. Where you meet or how to join, and anything to bring. Added to every invitation and told to the visitor.', 'doorman-ai' ),
			),
		);
	}

	public function sanitize( array $input, array $old ): array {
		$secret = trim( (string) ( $input['client_secret'] ?? '' ) );
		if ( '' === $secret || str_contains( $secret, '•' ) ) {
			$secret = (string) ( $old['client_secret'] ?? '' );
		}
		$calendar = trim( sanitize_text_field( (string) ( $input['calendar'] ?? '' ) ) );
		return array(
			'enabled'       => empty( $input['enabled'] ) ? 0 : 1,
			'client_id'     => mb_substr( trim( sanitize_text_field( (string) ( $input['client_id'] ?? '' ) ) ), 0, 200 ),
			'client_secret' => mb_substr( sanitize_text_field( $secret ), 0, 200 ),
			'calendar'      => 'primary' === $calendar ? '' : mb_substr( $calendar, 0, 200 ),
			'hours'         => mb_substr( sanitize_textarea_field( (string) ( $input['hours'] ?? '' ) ), 0, 1000 ),
			'length'        => max( 0, min( 480, (int) ( $input['length'] ?? 0 ) ) ),
			'buffer'        => max( 0, min( 240, (int) ( $input['buffer'] ?? 0 ) ) ),
			'notice'        => '' === trim( (string) ( $input['notice'] ?? '' ) ) ? '' : max( 0, min( 720, (int) $input['notice'] ) ),
			'days'          => max( 0, min( 60, (int) ( $input['days'] ?? 0 ) ) ),
			'title'         => mb_substr( sanitize_text_field( (string) ( $input['title'] ?? '' ) ), 0, 80 ),
			'details'       => mb_substr( sanitize_textarea_field( (string) ( $input['details'] ?? '' ) ), 0, 1000 ),
		);
	}

	// ---------------------------------------------------------------- state

	/** Saved client and a working connection: only then does the assistant offer to book. */
	public function connected(): bool {
		$tokens = $this->tokens();
		return $this->google()->ready() && '' !== (string) ( $tokens['refresh'] ?? '' ) && empty( $tokens['broken'] );
	}

	/** @return array<string,mixed> */
	private function tokens(): array {
		$tokens = get_option( self::TOKENS, array() );
		return is_array( $tokens ) ? $tokens : array();
	}

	public static function redirectUri(): string {
		return admin_url( 'admin-post.php?action=doorman_ai_google_callback' );
	}

	private function google(): GoogleCalendar {
		return new GoogleCalendar(
			$this->stored( 'client_id' ),
			$this->stored( 'client_secret' ),
			self::redirectUri(),
			$this->transport ?? \Closure::fromCallable( array( self::class, 'send' ) )
		);
	}

	/**
	 * @param array<string,string> $headers
	 * @return array{status:int,body:string}|null
	 */
	public static function send( string $method, string $url, array $headers, ?string $body ): ?array {
		$response = wp_remote_request(
			$url,
			array(
				'method'      => $method,
				'headers'     => $headers,
				'body'        => $body,
				'timeout'     => 15,
				'redirection' => 0,
			)
		);
		if ( is_wp_error( $response ) ) {
			return null;
		}
		return array(
			'status' => (int) wp_remote_retrieve_response_code( $response ),
			'body'   => (string) wp_remote_retrieve_body( $response ),
		);
	}

	/** An access token, refreshed when the cached one has run out. Empty when Google refuses. */
	private function access(): string {
		$cached = get_transient( self::ACCESS );
		if ( is_string( $cached ) && '' !== $cached ) {
			return $cached;
		}
		$tokens = $this->tokens();
		$google = $this->google();
		$fresh  = $google->refresh( (string) ( $tokens['refresh'] ?? '' ) );
		if ( null === $fresh ) {
			// Pause booking only when Google turned the connection down for good. A timeout or a Google outage
			// fails this one call, and the next visitor's request tries again.
			if ( $google->refused() ) {
				$this->broke();
			}
			return '';
		}
		set_transient( self::ACCESS, $fresh['access'], max( 60, $fresh['expires'] - 120 ) );
		return $fresh['access'];
	}

	/** Google stopped accepting the connection. Stop offering to book, and tell the site owner once. */
	private function broke(): void {
		$tokens = $this->tokens();
		if ( ! empty( $tokens['broken'] ) ) {
			return;
		}
		$tokens['broken'] = time();
		update_option( self::TOKENS, $tokens, false );
		$settings = admin_url( 'options-general.php?page=doorman-ai&tab=integrations' );
		wp_mail(
			(string) get_option( 'admin_email' ),
			/* translators: %s: site name */
			sprintf( __( '[%s] Chat booking is paused: connect Google Calendar again', 'doorman-ai' ), $this->plugin->siteName() ),
			/* translators: %s: settings page address */
			sprintf( __( "Google no longer accepts the assistant's connection to your calendar, so it has stopped offering to book times. This happens when access is removed in your Google account, or every 7 days while the Google Cloud app is still in Testing.\n\nConnect again here: %s", 'doorman-ai' ), $settings )
		);
	}

	/** @return array{length:int,buffer:int,notice:int,days:int} */
	public function rules(): array {
		$length = (int) $this->stored( 'length', '0' );
		$notice = $this->stored( 'notice' );
		$days   = (int) $this->stored( 'days', '0' );
		return array(
			'length' => $length > 0 ? $length : 60,
			'buffer' => (int) $this->stored( 'buffer', '0' ),
			'notice' => ( '' === $notice ? 24 : max( 0, (int) $notice ) ) * 60,
			'days'   => $days > 0 ? $days : 21,
		);
	}

	/** @return array<int,array<int,array{0:int,1:int}>> */
	private function hours(): array {
		$hours = BookingSlots::parseHours( $this->stored( 'hours' ) );
		return $hours ? $hours : BookingSlots::parseHours( BookingSlots::DEFAULT_HOURS );
	}

	private function calendar(): string {
		$id = $this->stored( 'calendar' );
		return '' !== $id ? $id : 'primary';
	}

	// ---------------------------------------------------------------- assistant

	public function prompt( array $context ): array {
		if ( ! $this->connected() ) {
			return array();
		}
		return self::instructions( (string) ( $context['channel'] ?? 'web' ), $this->stored( 'details' ) );
	}

	/** @return array<int,string> */
	public static function instructions( string $channel, string $details = '' ): array {
		if ( 'voice' === $channel ) {
			return array( 'Appointments can be booked in the text chat, where the assistant offers open times. Suggest that when someone wants to book.' );
		}
		$who   = 'agent' === $channel ? 'the user' : 'the visitor';
		$lines = array(
			'You can book appointments on the site owner\'s calendar yourself, with the find_times and book_time tools. This is the one action you may take for an appointment.',
			"When {$who} wants an appointment, call find_times, with a day or a part of the day if they gave one, and offer two or three of the times it returns, in a short list. Never name a time the tool did not return.",
			"When they pick one, read back the day and time, their name, and their email address, and ask them to confirm. Ask for whatever is missing first. Call book_time only after they clearly say yes, and only once for that time.",
			'Tell them the booking is made only when book_time says so, and say the invitation goes to their email. If a tool says it could not book or read the calendar, say so plainly and offer another way, such as the request form or the booking calendar if you have them.',
		);
		if ( 'web' === $channel ) {
			$lines[] = 'Use the email address exactly as the visitor typed it in this chat. Do not use these tools for anything other than booking an appointment.';
		}
		$details = trim( $details );
		if ( '' !== $details ) {
			$lines[] = 'What the site owner says about appointments (meeting place, how to join, what to bring): ' . preg_replace( '/\s+/', ' ', $details );
		}
		return $lines;
	}

	public function tools( array $context ): array {
		// The widget's direct tool route runs a tool without a conversation, so nothing shows that a visitor
		// asked for or confirmed a time. Booking happens only inside a chat or an agent conversation.
		if ( ! empty( $context['direct'] ) || ! $this->connected() ) {
			return array();
		}
		return self::toolDefinitions( array( $this, 'findTimes' ), array( $this, 'bookTime' ) );
	}

	/** @return array<int,array<string,mixed>> */
	public static function toolDefinitions( callable $find, callable $book ): array {
		return array(
			array(
				'name'        => 'find_times',
				'description' => 'Open appointment times on the site owner\'s calendar. Returns up to three times, spread out. Offer these and no others.',
				'parameters'  => array(
					'type'       => 'object',
					'properties' => array(
						'from_date' => array(
							'type'        => 'string',
							'description' => 'Optional. The first day to look at, as YYYY-MM-DD, when they asked for a day or a week.',
						),
						'part_of_day' => array(
							'type'        => 'string',
							'enum'        => array( 'any', 'morning', 'afternoon', 'evening' ),
							'description' => 'Optional. Morning is before noon, afternoon noon to 5 PM, evening after 5 PM.',
						),
					),
				),
				'channels'    => array( 'web', 'agent' ),
				'handle'      => $find,
			),
			array(
				'name'        => 'book_time',
				'description' => 'Books one appointment and emails the invitation. Call only after the person confirmed the time, their name and their email address.',
				'parameters'  => array(
					'type'       => 'object',
					'properties' => array(
						'start' => array(
							'type'        => 'string',
							'description' => 'The start exactly as find_times returned it.',
						),
						'name'  => array(
							'type'        => 'string',
							'description' => 'Their name',
						),
						'email' => array(
							'type'        => 'string',
							'description' => 'Their email address, where the invitation goes',
						),
						'topic' => array(
							'type'        => 'string',
							'description' => 'Optional. What the appointment is about, in a sentence.',
						),
					),
					'required'   => array( 'start', 'name', 'email' ),
				),
				'channels'    => array( 'web', 'agent' ),
				'handle'      => $book,
			),
		);
	}

	/**
	 * Tool handler for find_times.
	 *
	 * @param array<string,mixed> $args
	 * @param array<string,mixed> $context
	 * @return array<string,mixed>
	 */
	public function findTimes( array $args, array $context ): array {
		$part = (string) ( $args['part_of_day'] ?? '' );
		$part = in_array( $part, array( 'morning', 'afternoon', 'evening' ), true ) ? $part : '';
		$from = (string) ( $args['from_date'] ?? '' );
		$from = 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $from ) ? $from : '';
		$rules = $this->rules();
		$now   = time();
		$zone  = wp_timezone();
		$busy  = $this->busy( $now, $now + $rules['days'] * 86400 + 86400 );
		if ( null === $busy ) {
			return array( 'error' => 'The calendar could not be read just now. Say so, and offer another way to ask for an appointment. Do not name any time.' );
		}
		$times = BookingSlots::pick( BookingSlots::open( $this->hours(), $busy, $now, $zone, $rules ), $zone, 3, $part, $from );
		if ( ! $times ) {
			return array(
				'times'   => array(),
				'message' => 'No open time matches. Offer to look at other days or another part of the day, or another way to ask for an appointment.',
			);
		}
		$out = array();
		foreach ( $times as $start ) {
			$out[] = array(
				'start' => BookingSlots::iso( $start, $zone ),
				'label' => BookingSlots::label( $start, $zone ),
			);
		}
		return array(
			'times'          => $out,
			'length_minutes' => $rules['length'],
			'site_time_zone' => $zone->getName(),
			'message'        => 'Offer these times, in the site\'s time zone. Book only after the person confirms one.',
		);
	}

	/**
	 * Tool handler for book_time.
	 *
	 * @param array<string,mixed> $args
	 * @param array<string,mixed> $context
	 * @return array<string,mixed>
	 */
	public function bookTime( array $args, array $context ): array {
		$start = BookingSlots::parseIso( (string) ( $args['start'] ?? '' ) );
		$name  = mb_substr( trim( sanitize_text_field( (string) ( $args['name'] ?? '' ) ) ), 0, 100 );
		$email = trim( (string) ( $args['email'] ?? '' ) );
		$topic = mb_substr( trim( sanitize_text_field( (string) ( $args['topic'] ?? '' ) ) ), 0, 300 );
		if ( null === $start ) {
			return array( 'error' => 'Nothing was booked: the start time was not one from find_times. Call find_times again.' );
		}
		if ( '' === $name || ! Lead::email( $email ) ) {
			return array( 'error' => 'Nothing was booked. A name and a valid email address are needed. Ask for whatever is missing.' );
		}
		$channel = (string) ( $context['channel'] ?? 'web' );
		if ( ! empty( $context['direct'] ) || ( 'agent' !== $channel && ( ! is_string( $context['user_text'] ?? null ) || '' === trim( $context['user_text'] ) ) ) ) {
			return array( 'error' => 'Nothing was booked: a time is booked only in a conversation with the visitor.' );
		}
		if ( isset( $context['user_text'] ) && is_string( $context['user_text'] ) && ! Lead::emailWasGiven( $email, $context['user_text'] ) ) {
			return array( 'error' => 'Nothing was booked: that email does not appear in the visitor\'s own words. Ask them to type it, and wait.' );
		}
		$zone = wp_timezone();
		$key  = $start . "\0" . strtolower( $email );
		if ( isset( $this->booked[ $key ] ) ) {
			return $this->booked[ $key ];
		}
		$visitor = Limits::visitor();
		$day     = gmdate( 'Ymd' );
		$limits  = $this->plugin->limits();
		if ( $limits->used( 'book_' . $visitor . '_' . $day ) >= self::VISITOR_LIMIT || ! $limits->allow( 'book_site_' . $day, self::SITE_LIMIT, DAY_IN_SECONDS ) ) {
			return array( 'error' => 'Nothing was booked: too many bookings were made today. Offer another way to ask for an appointment.' );
		}
		// One booking at a time, so two visitors who confirm the same time a moment apart can't both get it:
		// the second one re-reads the calendar after the first event is in.
		if ( ! self::lock() ) {
			$limits->giveBack( 'book_site_' . $day, DAY_IN_SECONDS );
			return array( 'error' => 'Nothing was booked: another booking was being made at the same moment. Call find_times again and offer what it returns.' );
		}
		try {
			return $this->insertBooking( $start, $name, $email, $topic, $zone, $context, $visitor, $day );
		} finally {
			self::unlock();
		}
	}

	/**
	 * The part of book_time that runs while holding the lock: check the time once more, then add the event.
	 *
	 * @param array<string,mixed> $context
	 * @return array<string,mixed>
	 */
	private function insertBooking( int $start, string $name, string $email, string $topic, \DateTimeZone $zone, array $context, string $visitor, string $day ): array {
		$limits = $this->plugin->limits();
		$rules  = $this->rules();
		$busy   = $this->busy( $start - DAY_IN_SECONDS, $start + DAY_IN_SECONDS );
		if ( null === $busy ) {
			$limits->giveBack( 'book_site_' . $day, DAY_IN_SECONDS );
			return array( 'error' => 'Nothing was booked: the calendar could not be read just now. Say so, and offer another way to ask for an appointment.' );
		}
		if ( ! BookingSlots::bookable( $start, $this->hours(), $busy, time(), $zone, $rules ) ) {
			$limits->giveBack( 'book_site_' . $day, DAY_IN_SECONDS );
			return array( 'error' => 'Nothing was booked: that time is no longer open. Call find_times again and offer what it returns.' );
		}
		$event = self::event(
			$start,
			$rules['length'],
			$zone,
			array(
				'name'    => $name,
				'email'   => $email,
				'topic'   => $topic,
				'title'   => $this->stored( 'title' ),
				'details' => $this->stored( 'details' ),
				'site'    => $this->plugin->siteName(),
				'channel' => (string) ( $context['channel'] ?? 'web' ),
			)
		);
		$access = $this->access();
		$made   = '' !== $access ? $this->google()->insert( $access, $this->calendar(), $event ) : null;
		if ( null === $made ) {
			$limits->giveBack( 'book_site_' . $day, DAY_IN_SECONDS );
			return array( 'error' => 'Nothing was booked: the calendar did not accept it. Say so, and offer another way to ask for an appointment. Do not say it is booked.' );
		}
		$limits->allow( 'book_' . $visitor . '_' . $day, self::VISITOR_LIMIT, DAY_IN_SECONDS );
		/**
		 * Fires after an appointment was booked in the chat.
		 *
		 * @param array{start:int,name:string,email:string,topic:string,event:string,channel:string} $booking
		 */
		do_action(
			'doorman_ai_booking_created',
			array(
				'start'   => $start,
				'name'    => $name,
				'email'   => $email,
				'topic'   => $topic,
				'event'   => $made['id'],
				'channel' => (string) ( $context['channel'] ?? 'web' ),
			)
		);
		$result = array(
			'booked'  => true,
			'when'    => BookingSlots::label( $start, $zone ),
			'message' => 'Booked. Tell them it is confirmed for that time and that the invitation is on its way to ' . $email . '. Do not book it again.',
		);
		$this->booked[ $start . "\0" . strtolower( $email ) ] = $result;
		return $result;
	}

	/** Option row used as a booking lock. INSERT IGNORE is atomic, unlike add_option(). */
	private const LOCK = 'doorman_ai_booking_lock';

	/** A lock older than this was left by a request that died; it is taken over. */
	private const LOCK_STALE = 60;

	private static function lock(): bool {
		global $wpdb;
		$now = time();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( 1 === (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", self::LOCK, (string) $now ) ) ) {
			return true;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$held = (string) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::LOCK ) );
		if ( '' === $held || (int) $held > $now - self::LOCK_STALE ) {
			return false;
		}
		// Take over a stale lock only if nobody else did first.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return 1 === (int) $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", (string) $now, self::LOCK, $held ) );
	}

	private static function unlock(): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s", self::LOCK ) );
	}

	/**
	 * The Calendar API event for one booking.
	 *
	 * @param array{name:string,email:string,topic:string,title:string,details:string,site:string,channel:string} $who
	 * @return array<string,mixed>
	 */
	public static function event( int $start, int $minutes, \DateTimeZone $zone, array $who ): array {
		$title = '' !== trim( $who['title'] ) ? trim( $who['title'] ) : 'Consultation';
		$via   = 'agent' === $who['channel'] ? 'their personal AI agent' : 'the chat on ' . $who['site'];
		$lines = array( 'Booked by ' . $who['name'] . ' through ' . $via . '.' );
		if ( '' !== $who['topic'] ) {
			$lines[] = 'About: ' . $who['topic'];
		}
		if ( '' !== trim( $who['details'] ) ) {
			$lines[] = '';
			$lines[] = trim( $who['details'] );
		}
		$end = $start + $minutes * 60;
		return array(
			'summary'     => $title . ' with ' . $who['name'],
			'description' => implode( "\n", $lines ),
			'start'       => array(
				'dateTime' => BookingSlots::iso( $start, $zone ),
				'timeZone' => $zone->getName(),
			),
			'end'         => array(
				'dateTime' => BookingSlots::iso( $end, $zone ),
				'timeZone' => $zone->getName(),
			),
			'attendees'   => array(
				array(
					'email'       => $who['email'],
					'displayName' => $who['name'],
				),
			),
			'guestsCanInviteOthers'   => false,
			'guestsCanSeeOtherGuests' => false,
		);
	}

	/** @return array<int,array{0:int,1:int}>|null */
	private function busy( int $from, int $to ): ?array {
		$access = $this->access();
		if ( '' === $access ) {
			return null;
		}
		$busy = $this->google()->busy( $access, $this->calendar(), $from, $to );
		if ( null === $busy ) {
			// The cached token may have been revoked early. Try once more with a new one.
			delete_transient( self::ACCESS );
			$access = $this->access();
			$busy   = '' !== $access ? $this->google()->busy( $access, $this->calendar(), $from, $to ) : null;
		}
		return $busy;
	}

	public function discovery(): array {
		if ( ! $this->connected() ) {
			return array();
		}
		return array(
			'title'       => $this->title(),
			'description' => __( 'The assistant can offer open appointment times and book one after the person confirms it.', 'doorman-ai' ),
			'source'      => 'bundled',
			'tier'        => 'core',
		);
	}

	// ---------------------------------------------------------------- connecting

	public function boot(): void {
		add_action( 'admin_post_doorman_ai_google_connect', array( $this, 'connect' ) );
		add_action( 'admin_post_doorman_ai_google_callback', array( $this, 'callback' ) );
		add_action( 'admin_post_doorman_ai_google_disconnect', array( $this, 'disconnect' ) );
	}

	private static function back( string $note ): void {
		set_transient( 'doorman_ai_google_note_' . get_current_user_id(), $note, 5 * MINUTE_IN_SECONDS );
		wp_safe_redirect( admin_url( 'options-general.php?page=doorman-ai&tab=integrations' ) );
		exit;
	}

	public function connect(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'doorman-ai' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'doorman_ai_google_connect' );
		$google = $this->google();
		if ( ! $google->ready() ) {
			self::back( __( 'Save a Google client ID and secret first.', 'doorman-ai' ) );
		}
		$state = wp_generate_password( 32, false );
		set_transient( 'doorman_ai_google_state_' . get_current_user_id(), $state, 15 * MINUTE_IN_SECONDS );
		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Google's sign-in page.
		wp_redirect( $google->authUrl( $state ) );
		exit;
	}

	public function callback(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'doorman-ai' ), '', array( 'response' => 403 ) );
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the state value checks this request.
		$state = isset( $_GET['state'] ) ? sanitize_text_field( wp_unslash( $_GET['state'] ) ) : '';
		$code  = isset( $_GET['code'] ) ? sanitize_text_field( wp_unslash( $_GET['code'] ) ) : '';
		$error = isset( $_GET['error'] ) ? sanitize_text_field( wp_unslash( $_GET['error'] ) ) : '';
		// phpcs:enable
		$key      = 'doorman_ai_google_state_' . get_current_user_id();
		$expected = get_transient( $key );
		delete_transient( $key );
		if ( ! is_string( $expected ) || '' === $state || ! hash_equals( $expected, $state ) ) {
			self::back( __( 'That sign-in link had expired. Try Connect again.', 'doorman-ai' ) );
		}
		if ( '' !== $error || '' === $code ) {
			self::back( __( 'Google Calendar was not connected.', 'doorman-ai' ) );
		}
		$tokens = $this->google()->exchange( $code );
		if ( null === $tokens ) {
			self::back( __( 'Google did not complete the connection. Check the client ID, the secret, and the redirect address, then try again.', 'doorman-ai' ) );
		}
		if ( ! str_contains( $tokens['scopes'], 'calendar.events' ) || ! str_contains( $tokens['scopes'], 'calendar.freebusy' ) ) {
			$this->google()->revoke( $tokens['refresh'] );
			self::back( __( 'Google Calendar was not connected, because not every permission was allowed. Try again and tick both calendar permissions.', 'doorman-ai' ) );
		}
		update_option(
			self::TOKENS,
			array(
				'refresh' => $tokens['refresh'],
				'email'   => $tokens['email'],
				'at'      => time(),
			),
			false
		);
		if ( '' !== $tokens['access'] && $tokens['expires'] > 180 ) {
			set_transient( self::ACCESS, $tokens['access'], $tokens['expires'] - 120 );
		} else {
			delete_transient( self::ACCESS );
		}
		self::back( __( 'Google Calendar is connected.', 'doorman-ai' ) );
	}

	public function disconnect(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'doorman-ai' ), '', array( 'response' => 403 ) );
		}
		check_admin_referer( 'doorman_ai_google_disconnect' );
		$tokens = $this->tokens();
		if ( '' !== (string) ( $tokens['refresh'] ?? '' ) && $this->google()->ready() ) {
			$this->google()->revoke( (string) $tokens['refresh'] );
		}
		delete_option( self::TOKENS );
		delete_transient( self::ACCESS );
		self::back( __( 'Google Calendar is disconnected.', 'doorman-ai' ) );
	}

	public function adminAfter(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tokens = $this->tokens();
		$note   = get_transient( 'doorman_ai_google_note_' . get_current_user_id() );
		if ( ! $this->wantsEnabled() && '' === (string) ( $tokens['refresh'] ?? '' ) && ! is_string( $note ) ) {
			return;
		}
		echo '<h2 id="doorman-google">' . esc_html__( 'Google Calendar for chat booking', 'doorman-ai' ) . '</h2>';
		if ( is_string( $note ) ) {
			delete_transient( 'doorman_ai_google_note_' . get_current_user_id() );
			echo '<div class="notice notice-info inline"><p>' . esc_html( $note ) . '</p></div>';
		}
		echo '<p>' . esc_html__( 'Redirect address to add to your Google OAuth client:', 'doorman-ai' ) . ' <code>' . esc_html( self::redirectUri() ) . '</code></p>';
		if ( '' !== (string) ( $tokens['refresh'] ?? '' ) ) {
			$who = (string) ( $tokens['email'] ?? '' );
			if ( ! empty( $tokens['broken'] ) ) {
				echo '<p><strong>' . esc_html__( 'Google stopped accepting the connection, so the assistant is not offering to book. Connect again.', 'doorman-ai' ) . '</strong></p>';
			} else {
				/* translators: %s: Google account email, or "your Google account" */
				echo '<p>' . esc_html( sprintf( __( 'Connected to %s.', 'doorman-ai' ), '' !== $who ? $who : __( 'your Google account', 'doorman-ai' ) ) ) . ( $this->enabled() ? '' : ' ' . esc_html__( 'Turn the capability on above for the assistant to book.', 'doorman-ai' ) ) . '</p>';
			}
		} else {
			echo '<p>' . esc_html__( 'Not connected.', 'doorman-ai' ) . '</p>';
		}
		echo '<p>';
		if ( $this->google()->ready() ) {
			$connect = wp_nonce_url( admin_url( 'admin-post.php?action=doorman_ai_google_connect' ), 'doorman_ai_google_connect' );
			echo '<a class="button button-primary" href="' . esc_url( $connect ) . '">' . esc_html( '' !== (string) ( $tokens['refresh'] ?? '' ) ? __( 'Connect again', 'doorman-ai' ) : __( 'Connect Google Calendar', 'doorman-ai' ) ) . '</a> ';
		} else {
			echo esc_html__( 'Save a Google client ID and secret above, then connect here.', 'doorman-ai' ) . ' ';
		}
		if ( '' !== (string) ( $tokens['refresh'] ?? '' ) ) {
			$drop = wp_nonce_url( admin_url( 'admin-post.php?action=doorman_ai_google_disconnect' ), 'doorman_ai_google_disconnect' );
			echo '<a class="button" href="' . esc_url( $drop ) . '">' . esc_html__( 'Disconnect', 'doorman-ai' ) . '</a>';
		}
		echo '</p>';
	}
}
