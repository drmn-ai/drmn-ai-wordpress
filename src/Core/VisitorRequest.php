<?php
declare(strict_types=1);

namespace DoormanAi\Core;

defined( 'ABSPATH' ) || exit;

/**
 * A request a website visitor asks the assistant to pass on to the site owner, such as
 * booking a consultation. The model writes it as a last line of the form
 * [[request: {"name":"…","contact":"…","topic":"…","when":"…","notes":"…"}]]
 * once the visitor has confirmed the details; the host sends it and strips the line.
 */
final class VisitorRequest {

	private const FIELDS = array(
		'name'    => 100,
		'contact' => 200,
		'topic'   => 500,
		'when'    => 300,
		'notes'   => 1000,
	);

	/**
	 * Splits a reply into the text for the visitor and the request, if it holds a valid one.
	 * Any request line is removed from the text, valid or not. `marker` says whether there was one,
	 * so a reply that promised to pass on a request it couldn't read can be corrected.
	 *
	 * @return array{text:string,request:?array<string,string>,marker:bool}
	 */
	public static function extract( string $reply ): array {
		$request = null;
		$marker  = false;
		$text    = preg_replace_callback(
			'/\[\[\s*request\s*:(.*?)\]\]/is',
			static function ( array $m ) use ( &$request, &$marker ): string {
				$marker = true;
				if ( null === $request ) {
					$request = self::clean( json_decode( trim( $m[1] ), true ) );
				}
				return '';
			},
			$reply
		);
		// A reply cut off by the length cap can stop inside a request line, with no closing brackets.
		$text = preg_replace_callback(
			'/\[\[\s*request\s*:.*$/is',
			static function () use ( &$marker ): string {
				$marker = true;
				return '';
			},
			(string) $text
		);
		return array(
			'text'    => trim( (string) $text ),
			'request' => $request,
			'marker'  => $marker,
		);
	}

	/**
	 * Keeps the known fields, trimmed and capped, and checks there is a name and a way to reply.
	 *
	 * @param mixed $data
	 * @return array<string,string>|null
	 */
	public static function clean( $data ): ?array {
		if ( ! is_array( $data ) ) {
			return null;
		}
		$out = array();
		foreach ( self::FIELDS as $field => $max ) {
			$value         = is_scalar( $data[ $field ] ?? null ) ? (string) $data[ $field ] : '';
			$value         = trim( (string) preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $value ) );
			$out[ $field ] = mb_substr( $value, 0, $max );
		}
		if ( '' === $out['name'] || ! self::contactable( $out['contact'] ) ) {
			return null;
		}
		return $out;
	}

	/** An email address, or a phone number of 7 to 15 digits. */
	public static function contactable( string $contact ): bool {
		if ( false !== filter_var( $contact, FILTER_VALIDATE_EMAIL ) ) {
			return true;
		}
		$digits = (string) preg_replace( '/\D+/', '', $contact );
		return (bool) preg_match( '/^\+?[\d\s().\-]+$/', $contact ) && strlen( $digits ) >= 7 && strlen( $digits ) <= 15;
	}

	/**
	 * Splits a reply into the text for the visitor and a request form to open, filled in with what the
	 * visitor already said. The model writes it as a last line [[form: {"name":"…",…}]]. The visitor checks
	 * the form and sends it themselves, so these values only prefill it and need no name or contact yet.
	 *
	 * @return array{text:string,form:?array<string,string>,marker:bool}
	 */
	public static function extractForm( string $reply ): array {
		$form   = null;
		$marker = false;
		$text   = preg_replace_callback(
			'/\[\[\s*form\s*:(.*?)\]\]/is',
			static function ( array $m ) use ( &$form, &$marker ): string {
				$marker = true;
				if ( null === $form ) {
					$form = self::prefill( json_decode( trim( $m[1] ), true ) );
				}
				return '';
			},
			$reply
		);
		// Cut off by the length cap: still open an empty form, since the visitor asked for one.
		$text = preg_replace_callback(
			'/\[\[\s*form\s*:.*$/is',
			static function () use ( &$marker ): string {
				$marker = true;
				return '';
			},
			(string) $text
		);
		if ( $marker && null === $form ) {
			$form = self::prefill( array() );
		}
		return array(
			'text'   => trim( (string) $text ),
			'form'   => $form,
			'marker' => $marker,
		);
	}

	/**
	 * Splits a reply into the text for the visitor and whether to show the booking calendar button,
	 * which the model asks for with a last line [[booking]].
	 *
	 * @return array{text:string,booking:bool}
	 */
	public static function extractBooking( string $reply ): array {
		$booking = false;
		$text    = preg_replace_callback(
			'/\[\[\s*booking\s*\]\]|\[\[\s*booking\s*$/i',
			static function () use ( &$booking ): string {
				$booking = true;
				return '';
			},
			$reply
		);
		return array(
			'text'    => trim( (string) $text ),
			'booking' => $booking,
		);
	}

	/**
	 * The known fields, trimmed and capped, for prefilling the form. Missing fields are empty.
	 *
	 * @param mixed $data
	 * @return array<string,string>
	 */
	public static function prefill( $data ): array {
		$data = is_array( $data ) ? $data : array();
		$out  = array();
		foreach ( self::FIELDS as $field => $max ) {
			$value         = is_scalar( $data[ $field ] ?? null ) ? (string) $data[ $field ] : '';
			$value         = trim( (string) preg_replace( '/[\x00-\x1F\x7F]+/u', ' ', $value ) );
			$out[ $field ] = mb_substr( $value, 0, $max );
		}
		return $out;
	}

	/** A booking page address the widget may link to: https only, no credentials. Empty when it isn't one. */
	public static function bookingUrl( string $url ): string {
		$url   = trim( $url );
		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || 'https' !== strtolower( (string) ( $parts['scheme'] ?? '' ) ) || '' === (string) ( $parts['host'] ?? '' )
			|| isset( $parts['user'] ) || isset( $parts['pass'] ) || 1 === preg_match( '/[\s<>"\\\\]/', $url ) ) {
			return '';
		}
		return $url;
	}

	/**
	 * The assistant's instructions for taking requests on the website chat. The visitor types their
	 * details into a form in the chat, so the assistant never collects them message by message.
	 *
	 * @param string $ask     What the site owner wants asked; empty for the default.
	 * @param bool   $booking Whether a booking calendar is set, so visitors pick a time themselves.
	 * @param bool   $live    Whether the assistant books appointments itself with a connected calendar.
	 * @return array<int,string>
	 */
	public static function instructions( string $ask, bool $booking = false, bool $live = false ): array {
		$ask   = '' !== trim( $ask ) ? trim( $ask ) : 'what it is about, whether they prefer to meet in person or online, and when suits them';
		$lines = array();
		if ( $live ) {
			$lines[] = 'For appointments, use the booking tools described below. Use the form below only for other requests, or when the booking tools cannot book a time.'
				. ( $booking ? ' In that case you may instead offer the booking calendar: say so in one short sentence and end that reply with this exact line: [[booking]].' : '' );
			$lines[] = 'You can also pass a request from the visitor to the site owner, such as a question or asking to be contacted. Apart from booking with the tools, you cannot book, confirm, or promise anything: the site owner replies to them directly.';
		} elseif ( $booking ) {
			$lines[] = 'Visitors can book an appointment themselves on the site owner\'s booking calendar, which shows the open times. When a visitor wants to book or asks about availability, say in one short sentence that they can pick a time there, and end that reply with this exact line: [[booking]]. Do not write the calendar\'s address and do not name or promise any time yourself.';
		}
		if ( ! $live ) {
			$lines[] = 'You can also pass a request from the visitor to the site owner, such as ' . ( $booking ? 'a question before booking or a time the calendar doesn\'t show' : 'booking a consultation' ) . ' or asking to be contacted. You cannot book, confirm, or promise anything: the site owner replies to them directly.';
		}
		$lines[] = "When a visitor wants that, do not ask for their details one by one. In one short sentence, say you'll open a short form for them, and end that reply with this exact line: [[form: {\"name\":\"\",\"contact\":\"\",\"topic\":\"\",\"when\":\"\",\"notes\":\"\"}]]";
		$lines[] = "Fill in that line only with what the visitor already told you in this chat: their name, an email address or phone number, {$ask}. Leave anything they didn't say as an empty string, and never guess.";
		$lines[] = 'The visitor checks the form and sends it themselves. Never say it was sent, and never write that line more than once in a row or for anyone but this visitor.';
		return $lines;
	}
}
