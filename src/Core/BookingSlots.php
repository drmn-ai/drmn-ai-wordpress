<?php
/**
 * Open appointment times, worked out from the site owner's hours and their busy times.
 *
 * Copyright (C) 2026 Arnaud Budkiewicz
 *
 * @package DoormanAi
 */

declare(strict_types=1);

namespace DoormanAi\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Pure date arithmetic, no calendar calls, so it can be tested on its own.
 * Times are Unix timestamps; the owner's hours are read in their own time zone.
 */
final class BookingSlots {

	/** What the owner's hours look like until they change them. */
	public const DEFAULT_HOURS = 'Mon-Fri 10:00-18:00';

	/** Candidate start times sit on this grid, in minutes past the hour. */
	public const STEP = 30;

	/** Two options offered on the same day are at least this far apart, in seconds. */
	private const SAME_DAY_GAP = 7200;

	private const DAYS = array(
		'mon' => 1,
		'tue' => 2,
		'wed' => 3,
		'thu' => 4,
		'fri' => 5,
		'sat' => 6,
		'sun' => 7,
	);

	/**
	 * Reads hours written one rule to a line, such as
	 * "Mon-Fri 10:00-18:00", "Sat 10:00-14:00" or "Tue, Thu 9:00-12:00, 14:00-18:00".
	 * Lines that don't read are skipped. A later line for the same day adds to it.
	 *
	 * @return array<int,array<int,array{0:int,1:int}>> ISO weekday (1 = Monday) => [start, end] in minutes after midnight.
	 */
	public static function parseHours( string $text ): array {
		$hours = array();
		foreach ( preg_split( '/\R/', $text ) ?: array() as $line ) {
			$line = strtolower( trim( preg_replace( '/#.*$/', '', $line ) ?? '' ) );
			if ( '' === $line || 1 !== preg_match( '/^([a-z,\s\-–]+?)\s+(\d.*)$/u', $line, $m ) ) {
				continue;
			}
			$days = self::days( $m[1] );
			if ( ! $days ) {
				continue;
			}
			foreach ( preg_split( '/\s*,\s*/', $m[2] ) ?: array() as $range ) {
				$span = self::range( $range );
				if ( null === $span ) {
					continue;
				}
				foreach ( $days as $day ) {
					$hours[ $day ][] = $span;
				}
			}
		}
		foreach ( $hours as $day => $spans ) {
			usort( $spans, static fn( array $a, array $b ): int => $a[0] <=> $b[0] );
			$hours[ $day ] = $spans;
		}
		ksort( $hours );
		return $hours;
	}

	/**
	 * Every start time that is open: inside the hours, far enough ahead, and clear of busy times
	 * with the buffer on both sides.
	 *
	 * @param array<int,array<int,array{0:int,1:int}>> $hours  From parseHours().
	 * @param array<int,array{0:int,1:int}>             $busy   Busy [start, end) timestamps.
	 * @param array{length:int,buffer:int,notice:int,days:int} $rules Minutes, except days.
	 * @return array<int,int> Start timestamps, earliest first.
	 */
	public static function open( array $hours, array $busy, int $now, \DateTimeZone $zone, array $rules ): array {
		$length = max( 5, $rules['length'] ) * 60;
		$buffer = max( 0, $rules['buffer'] ) * 60;
		$first  = $now + max( 0, $rules['notice'] ) * 60;
		$days   = max( 1, min( 60, $rules['days'] ) );
		$out    = array();
		$day    = ( new \DateTimeImmutable( '@' . $now ) )->setTimezone( $zone )->setTime( 0, 0 );
		for ( $i = 0; $i <= $days; $i++, $day = $day->modify( '+1 day' ) ) {
			foreach ( $hours[ (int) $day->format( 'N' ) ] ?? array() as $span ) {
				for ( $minute = $span[0]; $minute + $length / 60 <= $span[1]; $minute += self::STEP ) {
					$start = $day->setTime( intdiv( $minute, 60 ), $minute % 60 )->getTimestamp();
					if ( $start < $first || $start > $now + $days * 86400 ) {
						continue;
					}
					if ( self::clear( $start - $buffer, $start + $length + $buffer, $busy ) ) {
						$out[ $start ] = $start;
					}
				}
			}
		}
		ksort( $out );
		return array_values( $out );
	}

	/**
	 * A few options spread out: on different days first, then times at least two hours apart.
	 * `$part` narrows to morning (before 12), afternoon (12 to 17) or evening (17 on).
	 * `$from`, a local Y-m-d date, skips earlier days.
	 *
	 * @param array<int,int> $open From open().
	 * @return array<int,int>
	 */
	public static function pick( array $open, \DateTimeZone $zone, int $max = 3, string $part = '', string $from = '' ): array {
		$fits = array();
		foreach ( $open as $start ) {
			$local = ( new \DateTimeImmutable( '@' . $start ) )->setTimezone( $zone );
			if ( '' !== $from && $local->format( 'Y-m-d' ) < $from ) {
				continue;
			}
			$hour = (int) $local->format( 'G' );
			if ( ( 'morning' === $part && $hour >= 12 ) || ( 'afternoon' === $part && ( $hour < 12 || $hour >= 17 ) ) || ( 'evening' === $part && $hour < 17 ) ) {
				continue;
			}
			$fits[] = array( $start, $local->format( 'Y-m-d' ) );
		}
		$chosen = array();
		$used   = array();
		foreach ( $fits as $fit ) {
			if ( count( $chosen ) >= $max ) {
				break;
			}
			if ( ! isset( $used[ $fit[1] ] ) ) {
				$chosen[]          = $fit[0];
				$used[ $fit[1] ][] = $fit[0];
			}
		}
		foreach ( $fits as $fit ) {
			if ( count( $chosen ) >= $max ) {
				break;
			}
			if ( in_array( $fit[0], $chosen, true ) ) {
				continue;
			}
			$far = true;
			foreach ( $used[ $fit[1] ] ?? array() as $taken ) {
				if ( abs( $taken - $fit[0] ) < self::SAME_DAY_GAP ) {
					$far = false;
					break;
				}
			}
			if ( $far ) {
				$chosen[]          = $fit[0];
				$used[ $fit[1] ][] = $fit[0];
			}
		}
		sort( $chosen );
		return $chosen;
	}

	/**
	 * Whether this one start time could be booked now: the same tests as open(), for one time.
	 *
	 * @param array<int,array<int,array{0:int,1:int}>>   $hours
	 * @param array<int,array{0:int,1:int}>               $busy
	 * @param array{length:int,buffer:int,notice:int,days:int} $rules
	 */
	public static function bookable( int $start, array $hours, array $busy, int $now, \DateTimeZone $zone, array $rules ): bool {
		$local  = ( new \DateTimeImmutable( '@' . $start ) )->setTimezone( $zone );
		$minute = (int) $local->format( 'G' ) * 60 + (int) $local->format( 'i' );
		if ( 0 !== (int) $local->format( 's' ) ) {
			return false;
		}
		$length = max( 5, $rules['length'] );
		$inside = false;
		foreach ( $hours[ (int) $local->format( 'N' ) ] ?? array() as $span ) {
			if ( $minute >= $span[0] && $minute + $length <= $span[1] && 0 === ( $minute - $span[0] ) % self::STEP ) {
				$inside = true;
				break;
			}
		}
		if ( ! $inside || $start < $now + max( 0, $rules['notice'] ) * 60 || $start > $now + max( 1, min( 60, $rules['days'] ) ) * 86400 ) {
			return false;
		}
		$buffer = max( 0, $rules['buffer'] ) * 60;
		return self::clear( $start - $buffer, $start + $length * 60 + $buffer, $busy );
	}

	/** A start time as people read it, such as "Tue, Dec 23 at 10:30 AM (PST)". */
	public static function label( int $start, \DateTimeZone $zone ): string {
		$local = ( new \DateTimeImmutable( '@' . $start ) )->setTimezone( $zone );
		return $local->format( 'D, M j \a\t g:i A' ) . ' (' . $local->format( 'T' ) . ')';
	}

	/** The start time as ISO 8601 with the owner's offset, such as 2026-12-23T10:30:00-08:00. */
	public static function iso( int $start, \DateTimeZone $zone ): string {
		return ( new \DateTimeImmutable( '@' . $start ) )->setTimezone( $zone )->format( 'Y-m-d\TH:i:sP' );
	}

	/** Reads an ISO 8601 time with an offset. Null for anything else. */
	public static function parseIso( string $value ): ?int {
		$value = trim( $value );
		if ( 1 !== preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?(Z|[+-]\d{2}:?\d{2})$/', $value ) ) {
			return null;
		}
		try {
			return ( new \DateTimeImmutable( $value ) )->getTimestamp();
		} catch ( \Exception $e ) {
			return null;
		}
	}

	/** @param array<int,array{0:int,1:int}> $busy */
	private static function clear( int $from, int $to, array $busy ): bool {
		foreach ( $busy as $range ) {
			if ( $range[0] < $to && $range[1] > $from ) {
				return false;
			}
		}
		return true;
	}

	/** @return array<int,int> */
	private static function days( string $text ): array {
		$out = array();
		foreach ( preg_split( '/\s*,\s*/', trim( $text ) ) ?: array() as $part ) {
			$part = trim( str_replace( '–', '-', $part ) );
			if ( 1 === preg_match( '/^([a-z]{3})[a-z]*\s*-\s*([a-z]{3})[a-z]*$/', $part, $m ) ) {
				if ( ! isset( self::DAYS[ $m[1] ], self::DAYS[ $m[2] ] ) ) {
					return array();
				}
				$day = self::DAYS[ $m[1] ];
				for ( $n = 0; $n < 7; $n++ ) {
					$out[ $day ] = $day;
					if ( $day === self::DAYS[ $m[2] ] ) {
						break;
					}
					$day = 7 === $day ? 1 : $day + 1;
				}
			} elseif ( 1 === preg_match( '/^([a-z]{3})[a-z]*$/', $part, $m ) && isset( self::DAYS[ $m[1] ] ) ) {
				$out[ self::DAYS[ $m[1] ] ] = self::DAYS[ $m[1] ];
			} else {
				return array();
			}
		}
		return array_values( $out );
	}

	/** @return array{0:int,1:int}|null */
	private static function range( string $text ): ?array {
		$parts = preg_split( '/\s*[-–]\s*/u', trim( $text ) );
		if ( ! is_array( $parts ) || 2 !== count( $parts ) ) {
			return null;
		}
		$start = self::minute( $parts[0] );
		$end   = self::minute( $parts[1] );
		if ( null === $start || null === $end || $end <= $start ) {
			return null;
		}
		return array( $start, $end );
	}

	private static function minute( string $text ): ?int {
		if ( 1 !== preg_match( '/^(\d{1,2})(?::(\d{2}))?\s*(am|pm)?$/', trim( $text ), $m ) ) {
			return null;
		}
		$hour   = (int) $m[1];
		$minute = isset( $m[2] ) && '' !== $m[2] ? (int) $m[2] : 0;
		$ampm   = $m[3] ?? '';
		if ( '' !== $ampm ) {
			if ( $hour < 1 || $hour > 12 ) {
				return null;
			}
			$hour = ( 12 === $hour ? 0 : $hour ) + ( 'pm' === $ampm ? 12 : 0 );
		}
		if ( $minute > 59 || $hour > 24 || ( 24 === $hour && 0 !== $minute ) ) {
			return null;
		}
		return $hour * 60 + $minute;
	}
}
