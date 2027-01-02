<?php
/**
 * Follow-up in wp-admin. Forms and captured leads remain in their original stores.
 *
 * @package DoormanAi
 */

declare(strict_types=1);

namespace DoormanAi\WordPress;

defined( 'ABSPATH' ) || exit;

final class Inbox {
	private const SIZE = 15;
	private const FILTERS = array(
		'open'     => 'resolved_at = 0',
		'unsent'   => 'resolved_at = 0 AND mailed = 0',
		'resolved' => 'resolved_at > 0',
	);

	public function __construct( private Plugin $plugin ) {}

	public static function url( string $filter = 'open', int $page = 1 ): string {
		return add_query_arg(
			array( 'page' => Admin::PAGE, 'view' => 'inbox', 'queue' => $filter, 'paged' => $page ),
			admin_url( 'options-general.php' )
		);
	}

	public static function form( array $row ): array {
		return array(
			'key'     => 'form-' . VisitorRequests::token( $row ),
			'at'      => (int) strtotime( (string) ( $row['at'] ?? '' ) ),
			'channel' => __( 'Chat form', 'drmn-ai' ),
			'contact' => $row['contact'] ?? '',
			'summary' => trim( ( $row['topic'] ?? '' ) . "\n" . ( $row['notes'] ?? '' ) ),
		) + $row;
	}

	public static function lead( array $row ): array {
		return array(
			'key'     => 'lead-' . $row['id'] . '-' . $row['inbox_version'],
			'at'      => (int) $row['created_at'],
			'channel' => 'voice' === $row['channel'] ? __( 'Voice', 'drmn-ai' ) : __( 'Chat', 'drmn-ai' ),
			'contact' => $row['email'],
		) + $row;
	}

	/** Counts span all retained leads and the site's last 50 visitor forms. */
	public function counts(): ?array {
		$db = $this->plugin->db();
		$rows = $db->all(
			'SELECT COUNT(CASE WHEN resolved_at = 0 THEN 1 END) AS pending,
				COUNT(CASE WHEN resolved_at = 0 AND mailed = 0 THEN 1 END) AS unsent,
				COUNT(CASE WHEN resolved_at > 0 THEN 1 END) AS resolved FROM ' . $db->prefix() . 'leads'
		);
		if ( ! isset( $rows[0] ) ) {
			return null;
		}
		$counts = array( 'open' => (int) $rows[0]['pending'], 'unsent' => (int) $rows[0]['unsent'], 'resolved' => (int) $rows[0]['resolved'] );
		foreach ( ( new VisitorRequests( $this->plugin ) )->recent() as $r ) {
			++$counts[ empty( $r['resolved_at'] ) ? 'open' : 'resolved' ];
			if ( empty( $r['resolved_at'] ) && empty( $r['mailed'] ) ) {
				++$counts['unsent'];
			}
		}
		return $counts;
	}

	/** Read only the lead window that can land on this page after merging the bounded form list. */
	public function items( string $filter, int $page ): array {
		if ( ! isset( self::FILTERS[ $filter ] ) || $page < 1 ) {
			return array();
		}
		$items = array();
		foreach ( ( new VisitorRequests( $this->plugin ) )->recent() as $row ) {
			if ( ( 'resolved' === $filter ) !== ! empty( $row['resolved_at'] ) || ( 'unsent' === $filter && ! empty( $row['mailed'] ) ) ) {
				continue;
			}
			$items[] = self::form( $row );
		}
		$skip = ( $page - 1 ) * self::SIZE;
		$offset = max( 0, $skip - count( $items ) );
		$db = $this->plugin->db();
		$rows = $db->all(
			'SELECT id, name, email, summary, page, channel, mailed, created_at, resolved_at, inbox_version FROM ' .
			$db->prefix() . 'leads WHERE ' . self::FILTERS[ $filter ] .
			' ORDER BY created_at DESC, id DESC LIMIT ' . ( self::SIZE + $skip - $offset ) . ' OFFSET ' . $offset
		);
		foreach ( $rows as $row ) {
			$items[] = self::lead( $row );
		}
		// Stable sort keeps the same tie order as the two sources above.
		usort( $items, static fn( $a, $b ) => $b['at'] <=> $a['at'] );
		return array_slice( $items, $skip - $offset, self::SIZE );
	}

	private static function nonceAction( string $key, string $operation ): string {
		return 'doorman_inbox_' . get_current_blog_id() . '_' . $operation . '_' . $key;
	}

	public function handle(): void {
		if ( 'POST' !== Request::method() || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'drmn-ai' ), '', array( 'response' => 403 ) );
		}
		// The nonce is checked below, once the record and operation it was made for are known.
		// phpcs:disable WordPress.Security.NonceVerification.Missing
		$key = isset( $_POST['record'] ) && is_string( $_POST['record'] ) ? sanitize_text_field( wp_unslash( $_POST['record'] ) ) : '';
		$op  = isset( $_POST['operation'] ) && is_string( $_POST['operation'] ) ? sanitize_key( wp_unslash( $_POST['operation'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( ! in_array( $op, array( 'resolve', 'reopen' ), true ) || strlen( $key ) > 100 ) {
			wp_die( esc_html__( 'Unknown inbox action.', 'drmn-ai' ), '', array( 'response' => 400 ) );
		}
		check_admin_referer( self::nonceAction( $key, $op ) );
		$resolve = 'resolve' === $op;
		$updated = false;
		if ( str_starts_with( $key, 'form-' ) ) {
			$updated = ( new VisitorRequests( $this->plugin ) )->setResolved( substr( $key, 5 ), $resolve );
		} elseif ( preg_match( '/^lead-([1-9][0-9]*)-([0-9]+)$/D', $key, $match ) ) {
			$db = $this->plugin->db();
			$updated = 1 === $db->run(
				'UPDATE ' . $db->prefix() . 'leads SET resolved_at = ?, inbox_version = inbox_version + 1
				WHERE id = ? AND inbox_version = ? AND resolved_at ' . ( $resolve ? '= 0' : '> 0' ),
				array( $resolve ? time() : 0, $match[1], $match[2] )
			);
		}
		if ( ! $updated ) {
			wp_die( esc_html__( 'The inbox changed or could not be saved. Reload it before trying again.', 'drmn-ai' ), '', array( 'response' => 409, 'back_link' => true ) );
		}
		$queue  = isset( $_POST['queue'] ) && is_string( $_POST['queue'] ) ? sanitize_key( wp_unslash( $_POST['queue'] ) ) : '';
		$filter = isset( self::FILTERS[ $queue ] ) ? $queue : 'open';
		$page   = max( 1, isset( $_POST['paged'] ) ? absint( wp_unslash( $_POST['paged'] ) ) : 1 );
		wp_safe_redirect( add_query_arg( 'updated_request', $op, self::url( $filter, $page ) ) );
		exit;
	}

	public function navigation(): void {
		$counts = $this->counts();
		?>
		<div class="drmn-actions">
			<?php if ( null === $counts ) : ?>
				<span class="drmn-issues"><?php esc_html_e( 'Inbox unavailable. Check the database status in the Status card.', 'drmn-ai' ); ?></span>
			<?php else : ?>
				<?php if ( $counts['unsent'] ) : ?>
					<span class="drmn-issues"><?php
						/* translators: %s: requests without a sent email */
						echo esc_html( sprintf( __( '%s without email confirmation', 'drmn-ai' ), number_format_i18n( $counts['unsent'] ) ) );
					?></span>
				<?php endif; ?>
				<a class="drmn-inbox" href="<?php echo esc_url( self::url() ); ?>">
					<span class="dashicons dashicons-email-alt" aria-hidden="true"></span>
					<?php esc_html_e( 'Inbox', 'drmn-ai' ); ?>
					<span class="drmn-count" aria-hidden="true"><?php echo esc_html( number_format_i18n( $counts['open'] ) ); ?></span>
					<span class="screen-reader-text"><?php
						/* translators: %s: open requests */
						echo esc_html( sprintf( _n( '%s open request', '%s open requests', $counts['open'], 'drmn-ai' ), number_format_i18n( $counts['open'] ) ) );
					?></span>
				</a>
			<?php endif; ?>
			<a class="drmn-privacy" href="<?php echo esc_url( Privacy::url() ); ?>"><span class="dashicons dashicons-shield" aria-hidden="true"></span><?php esc_html_e( 'Data & privacy', 'drmn-ai' ); ?></a>
		</div>
		<?php
	}

	public function page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$counts = $this->counts();
		if ( null === $counts ) {
			echo '<p>' . esc_html__( 'Inbox unavailable. Check the database status in drmn.ai settings.', 'drmn-ai' ) . '</p>';
			return;
		}
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- view selection only.
		$queue   = isset( $_GET['queue'] ) && is_string( $_GET['queue'] ) ? sanitize_key( wp_unslash( $_GET['queue'] ) ) : '';
		$filter  = isset( self::FILTERS[ $queue ] ) ? $queue : 'open';
		$pages   = max( 1, (int) ceil( $counts[ $filter ] / self::SIZE ) );
		$page    = min( $pages, max( 1, isset( $_GET['paged'] ) ? absint( wp_unslash( $_GET['paged'] ) ) : 1 ) );
		$updated = isset( $_GET['updated_request'] ) && is_string( $_GET['updated_request'] ) ? sanitize_key( wp_unslash( $_GET['updated_request'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$labels = array( 'open' => __( 'Open', 'drmn-ai' ), 'unsent' => __( 'No email', 'drmn-ai' ), 'resolved' => __( 'Resolved', 'drmn-ai' ) );
		$linked = isset( $_GET['record'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only link to one request.
		if ( $linked ) {
			$key   = is_string( $_GET['record'] ) ? sanitize_text_field( wp_unslash( $_GET['record'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only link to one request.
			$item  = ( new Privacy( $this->plugin ) )->request( $key );
			$items = $item ? array( $item ) : array();
			$pages = 1;
			$filter = ! empty( $item['resolved_at'] ) ? 'resolved' : 'open';
		} else {
			$items = $this->items( $filter, $page );
		}
		require __DIR__ . '/inbox-panel.php';
	}
}
