<?php
/**
 * Mystery shopper concurrency guards: one step at a time per administrator, and a site-wide daily
 * allowance of billable steps. Both use single SQL statements on the options table, because
 * add_option() and transients read and write separately and let two requests through at once.
 *
 * @package DoormanAi
 */

declare(strict_types=1);

namespace DoormanAi\WordPress;

defined( 'ABSPATH' ) || exit;

final class ShopperGuard {

	/** Per-administrator lock row. Its value is "expiry:owner", so only the request that took it releases it. */
	public const LOCK = 'doorman_ai_shopper_lock_';

	/** One row per UTC day, holding the number of billable steps used on the whole site. */
	public const STEPS = 'doorman_ai_shopper_steps_';

	/** Longer than the slowest step (two provider calls with their timeouts). */
	public const LOCK_TTL = 125;

	public const DAILY_STEPS = 100;

	/** Takes the administrator's lock. Returns the owner value to release it with, or null when a live lock is held. */
	public static function lock( int $user ): ?string {
		global $wpdb;
		$name  = self::LOCK . $user;
		$now   = time();
		$owner = ( $now + self::LOCK_TTL ) . ':' . bin2hex( random_bytes( 8 ) );
		if ( self::insert( $name, $owner ) ) {
			return $owner;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$held = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) );
		if ( null === $held ) {
			// Released between the insert and the read: one more try, which is atomic too.
			return self::insert( $name, $owner ) ? $owner : null;
		}
		if ( self::expiry( (string) $held ) >= $now ) {
			return null;
		}
		// Take over an expired lock only if no other request took it over first.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$taken = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s", $owner, $name, (string) $held ) );
		return 1 === (int) $taken ? $owner : null;
	}

	/** Releases the lock only if this request still owns it, so a late finish never frees someone else's lock. */
	public static function unlock( int $user, string $owner ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name = %s AND option_value = %s", self::LOCK . $user, $owner ) );
	}

	/** Reserves one of today's site-wide steps. The check and the increment are one UPDATE, so at 99 only one request gets through. */
	public static function reserveStep( int $limit = self::DAILY_STEPS ): bool {
		global $wpdb;
		if ( $limit <= 0 ) {
			return false;
		}
		$name = self::STEPS . gmdate( 'Ymd' );
		if ( self::insert( $name, '0' ) ) {
			// First step of the day: earlier days' counters are no longer needed.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name <> %s", $wpdb->esc_like( self::STEPS ) . '%', $name ) );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$reserved = $wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->options} SET option_value = CAST(option_value AS UNSIGNED) + 1 WHERE option_name = %s AND CAST(option_value AS UNSIGNED) < %d", $name, $limit ) );
		return 1 === (int) $reserved;
	}

	private static function insert( string $name, string $value ): bool {
		global $wpdb;
		// INSERT IGNORE is atomic, unlike add_option(), which reads before it writes.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return 1 === (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')", $name, $value ) );
	}

	private static function expiry( string $held ): int {
		$parts = explode( ':', $held, 2 );
		return (int) $parts[0];
	}
}
