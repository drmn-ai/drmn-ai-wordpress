<?php
/**
 * Keeps and emails the requests visitors ask the assistant to pass on, such as booking a consultation.
 *
 * @package DoormanAi
 */

declare(strict_types=1);

namespace DoormanAi\WordPress;

defined( 'ABSPATH' ) || exit;

final class VisitorRequests {

	public const OPTION = 'doorman_ai_visitor_requests';
	private const KEEP  = 50;

	public function __construct( private Plugin $plugin ) {}

	/** Where requests go: the address in the settings, or the site's admin email. */
	public function recipient(): string {
		$to = sanitize_email( (string) $this->plugin->setting( 'requests_email' ) );
		return '' !== $to ? $to : (string) get_option( 'admin_email' );
	}

	/**
	 * Keeps the request and emails it to the site owner.
	 *
	 * @param array<string,string> $request Cleaned by VisitorRequest::clean().
	 * @return bool False when the visitor or the site sent too many requests today, or the request could be
	 *              neither emailed nor kept.
	 */
	public function submit( array $request ): bool {
		$limits = $this->plugin->limits();
		if ( ! $limits->allow( 'vreq_' . gmdate( 'Ymd' ) . '_' . Limits::visitor(), 3, DAY_IN_SECONDS )
			|| ! $limits->allow( 'vreq_' . gmdate( 'Ymd' ), 30, DAY_IN_SECONDS ) ) {
			return false;
		}
		$request['at']     = gmdate( 'c' );
		$request['mailed'] = $this->mail( $request ) ? '1' : '0';

		// Even two identical submissions in the same second need distinct row tokens.
		$request['inbox_id'] = wp_generate_uuid4();
		$kept = false;
		for ( $attempt = 0; $attempt < 3 && ! $kept; ++$attempt ) {
			$all  = $this->recent();
			$kept = $this->replace( $all, array_slice( array_merge( array( $request ), $all ), 0, self::KEEP ) );
		}
		return $kept || '1' === $request['mailed']; // Kept nowhere: don't tell the visitor it was passed on.
	}

	/** @return array<int,array<string,string>> Newest first. */
	public function recent(): array {
		// Older installations may have identical submissions. Assign stable IDs
		// before issuing any row token, retrying if another writer got there first.
		for ( $attempt = 0; $attempt < 3; ++$attempt ) {
			$old  = (array) get_option( self::OPTION, array() );
			$rows = array_values( array_filter( $old, 'is_array' ) );
			$seen = array();
			foreach ( $rows as $index => $row ) {
				$id = $row['inbox_id'] ?? '';
				if ( ! is_string( $id ) || '' === $id || isset( $seen[ $id ] ) ) {
					$id = wp_generate_uuid4();
					$rows[ $index ]['inbox_id'] = $id;
				}
				$seen[ $id ] = true;
			}
			if ( $rows === $old || $this->replace( $old, $rows ) ) {
				return $rows;
			}
		}
		return array();
	}

	/** Compare the whole list so a stale submission cannot resurrect a deleted request. */
	private function replace( array $old, array $next ): bool {
		global $wpdb;
		if ( ! $old && add_option( self::OPTION, $next, '', false ) ) {
			return true;
		}
		// A compare-and-swap on this plugin's own option row, so two requests saved at the same moment
		// can't overwrite each other. WordPress has no API for a conditional update, and it is never cached.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$written = $wpdb->query(
			$wpdb->prepare(
				"UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND BINARY option_value = %s",
				maybe_serialize( $next ),
				self::OPTION,
				maybe_serialize( $old )
			)
		);
		wp_cache_delete( self::OPTION, 'options' );
		return 1 === $written;
	}

	/** A row cannot silently change identity when a new request arrives. */
	public static function token( array $row ): string {
		return wp_hash( get_current_blog_id() . '|' . maybe_serialize( $row ) );
	}

	/** The token covers the whole row, including the latest status revision. */
	public function setResolved( string $token, bool $resolve ): bool {
		$rows = $this->recent();
		foreach ( $rows as $index => $row ) {
			if ( hash_equals( self::token( $row ), $token ) ) {
				if ( $resolve === ! empty( $row['resolved_at'] ) ) {
					return false;
				}
				$next = $rows;
				$next[ $index ]['resolved_at']   = $resolve ? (string) time() : '0';
				$next[ $index ]['inbox_version'] = (string) ( 1 + (int) ( $row['inbox_version'] ?? 0 ) );
				return $this->replace( $rows, $next );
			}
		}
		return false;
	}

	/** Leave a concurrent submission or reopen untouched. Daily upkeep can retry later. */
	public function expireResolved( int $cutoff ): void {
		$rows = $this->recent();
		$keep = array_filter( $rows, static fn( $r ) => (int) ( $r['resolved_at'] ?? 0 ) <= 0 || (int) $r['resolved_at'] > $cutoff );
		if ( count( $keep ) !== count( $rows ) ) {
			$this->replace( $rows, array_values( $keep ) );
		}
	}

	public function record( string $token, bool $remove ): ?array {
		$rows = $this->recent();
		foreach ( $rows as $index => $row ) {
			if ( hash_equals( self::token( $row ), $token ) ) {
				$before = $rows;
				unset( $rows[ $index ] );
				return ! $remove || $this->replace( $before, array_values( $rows ) ) ? $row : null;
			}
		}
		return null;
	}

	/** @param array<string,string> $r */
	private function mail( array $r ): bool {
		$site = $this->plugin->siteName();
		/* translators: 1: visitor's name, 2: site name */
		$subject = sprintf( __( 'New request from %1$s via the %2$s assistant', 'doorman-ai' ), $r['name'], $site );
		$lines   = array(
			__( 'A visitor asked the website assistant to pass this on to you.', 'doorman-ai' ),
			'',
			__( 'Name', 'doorman-ai' ) . ': ' . $r['name'],
			__( 'Contact', 'doorman-ai' ) . ': ' . $r['contact'],
			__( 'About', 'doorman-ai' ) . ': ' . $r['topic'],
			__( 'When', 'doorman-ai' ) . ': ' . $r['when'],
		);
		if ( '' !== $r['notes'] ) {
			$lines[] = __( 'Notes', 'doorman-ai' ) . ': ' . $r['notes'];
		}
		$lines[] = '';
		$lines[] = __( 'The visitor typed these details in the chat; they haven\'t been checked. Reply to them directly.', 'doorman-ai' );
		$headers = array();
		if ( is_email( $r['contact'] ) ) {
			$headers[] = 'Reply-To: ' . str_replace( array( "\r", "\n", '<', '>', '"', ',' ), '', $r['name'] ) . ' <' . $r['contact'] . '>';
		}
		return (bool) wp_mail( $this->recipient(), $subject, implode( "\n", $lines ), $headers );
	}
}
