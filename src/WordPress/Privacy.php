<?php
/**
 * Site-local visitor record management. Inbox owns follow-up status.
 *
 * @package DoormanAi
 */
declare(strict_types=1);

namespace DoormanAi\WordPress;

use DoormanAi\Core\ProviderCatalog;

defined( 'ABSPATH' ) || exit;

final class Privacy {
	private const OPTION = 'doorman_ai_privacy';
	private const DAYS   = array( 0, 30, 90, 180, 365 );
	private const SIZE   = 15;

	public function __construct( private Plugin $plugin ) {}

	public static function url( string $record = '', string $kind = '', int $page = 1 ): string {
		$query = array( 'page' => Admin::PAGE, 'view' => 'privacy' );
		if ( '' !== $record ) {
			$query['record'] = $record;
		} elseif ( '' !== $kind ) {
			$query['kind']  = $kind;
			$query['paged'] = $page;
		}
		return add_query_arg( $query, admin_url( 'options-general.php' ) );
	}

	public static function settings(): array {
		$stored = get_option( self::OPTION, array() );
		$days   = $stored['days'] ?? 0;
		$notice = is_string( $stored['notice'] ?? null ) ? $stored['notice'] : '';
		return array(
			'days'   => in_array( $days, self::DAYS, true ) ? $days : 0,
			'notice' => $notice,
			'agree'  => '' !== trim( $notice ) && true === ( $stored['agree'] ?? false ),
		);
	}

	/** Public identifier of the current notice. The widget sends it only after agreement. */
	public static function noticeVersion( array $settings ): string {
		return $settings['agree'] ? hash( 'sha256', get_current_blog_id() . ':' . $settings['notice'] ) : '';
	}

	public function tidy(): void {
		global $wpdb;
		$db = $this->plugin->db();
		if ( ! self::settings()['days'] || false === $db->run( 'START TRANSACTION' ) ) {
			return;
		}
		// Serialize both deletions with update_option(). Lock before reading the
		// policy from storage, since the cache can predate a concurrent save.
		$committed = false;
		try {
			if ( false === $db->run( "UPDATE {$wpdb->options} SET option_value = option_value WHERE option_name = ?", array( self::OPTION ) ) ) {
				return;
			}
			$rows   = $db->all( "SELECT option_value FROM {$wpdb->options} WHERE option_name = ?", array( self::OPTION ) );
			$policy = maybe_unserialize( $rows[0]['option_value'] ?? '' );
			$days   = $policy['days'] ?? 0;
			if ( ! $days || ! in_array( $days, self::DAYS, true ) ) {
				return;
			}
			$cutoff = time() - $days * DAY_IN_SECONDS;
			if ( false === $db->run( 'DELETE FROM ' . $db->prefix() . 'leads WHERE resolved_at > 0 AND resolved_at <= ?', array( $cutoff ) ) ) {
				return;
			}
			( new VisitorRequests( $this->plugin ) )->expireResolved( $cutoff );
			$committed = false !== $db->run( 'COMMIT' );
		} finally {
			if ( ! $committed ) {
				$db->run( 'ROLLBACK' );
			}
			wp_cache_delete( VisitorRequests::OPTION, 'options' );
		}
	}

	/** Only substitute zero for a column confirmed missing on a legacy table. */
	private function leadFields(): array {
		$columns = Tables::leadColumns();
		return array(
			'version' => $columns && ! in_array( 'inbox_version', $columns, true ) ? "'0'" : 'inbox_version',
			'status'  => $columns && ! in_array( 'resolved_at', $columns, true ) ? '0' : 'resolved_at',
		);
	}

	/** Bind links to the original record and its status revision, never an array position. */
	public function request( string $key ): ?array {
		if ( preg_match( '/^form-([a-f0-9]{32})$/D', $key, $m ) ) {
			$row = ( new VisitorRequests( $this->plugin ) )->record( $m[1], false );
			return $row ? Inbox::form( $row ) : null;
		}
		if ( ! preg_match( '/^lead-([1-9][0-9]{0,19})-([0-9]{1,19})$/D', $key, $m ) ) {
			return null;
		}
		$db     = $this->plugin->db();
		$fields = $this->leadFields();
		$rows   = $db->all(
			'SELECT id, name, email, summary, page, channel, mailed, created_at, ' .
			$fields['status'] . ' AS resolved_at, ' . $fields['version'] . ' AS inbox_version FROM ' .
			$db->prefix() . 'leads WHERE id = ? AND ' . $fields['version'] . ' = ?',
			array( $m[1], $m[2] )
		);
		return $rows ? Inbox::lead( $rows[0] ) : null;
	}

	/** A posted field. handle() and page() check the nonce for the record or search it names. */
	private static function field( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- the caller verifies the nonce for this record.
		return isset( $_POST[ $key ] ) && is_string( $_POST[ $key ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ $key ] ) ) : '';
	}

	private static function nonce( string $key ): string {
		return 'doorman_privacy_' . get_current_blog_id() . '_' . $key;
	}

	private function conversation( string $id ): ?array {
		$db = $this->plugin->db();
		// A single snapshot prevents a failed transcript query or concurrent
		// delete from looking like a valid header with an empty transcript.
		$rows = $db->all(
			'SELECT c.id, c.client_name, c.created_at, c.updated_at, c.closed, e.body FROM ' .
			$db->prefix() . 'conversations c LEFT JOIN ' . $db->prefix() .
			'events e ON e.conversation_id = c.id WHERE c.id = ? ORDER BY e.seq', array( $id )
		);
		if ( ! $rows ) {
			return null;
		}
		$record = $rows[0];
		unset( $record['body'] );
		$record['events'] = array();
		foreach ( $rows as $row ) {
			if ( null !== $row['body'] ) {
				$event = json_decode( $row['body'], true );
				if ( ! is_array( $event ) ) {
					return null;
				}
				$record['events'][] = $event;
			}
		}
		return $record;
	}

	private function removeConversation( string $id ): bool {
		$db = $this->plugin->db();
		if ( false === $db->run( 'START TRANSACTION' ) ) {
			return false;
		}
		$ok = 1 === $db->run(
			'DELETE FROM ' . $db->prefix() . 'conversations WHERE id = ? AND closed = 1 AND working = 0 AND lock_until < ?',
			array( $id, time() )
		);
		// Keep only a start receipt's unique digest and a dated deletion marker.
		// A delayed retry cannot recreate erased content. Daily upkeep expires it.
		$ok = $ok && false !== $db->run(
			'UPDATE ' . $db->prefix() . "requests SET conversation_id = '', body_hash = '', path = ?, kind = 'erased', status = 410, acted = 1 WHERE conversation_id = ? AND path = '/'",
			array( '/erased/' . gmdate( 'YmdHis' ), $id )
		);
		foreach ( array( 'events', 'requests', 'bindings' ) as $table ) {
			$ok = $ok && false !== $db->run( 'DELETE FROM ' . $db->prefix() . $table . ' WHERE conversation_id = ?', array( $id ) );
		}
		if ( ! $ok ) {
			$db->run( 'ROLLBACK' );
			return false;
		}
		return false !== $db->run( 'COMMIT' );
	}

	public function handle(): void {
		if ( 'POST' !== Request::method() || ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Not allowed.', 'doorman-ai' ), '', array( 'response' => 403 ) );
		}
		$key = self::field( 'record' );
		$op  = self::field( 'operation' );
		check_admin_referer( self::nonce( $key ) );
		if ( 'settings' === $key && 'save' === $op ) {
			$notice = trim( sanitize_textarea_field( self::field( 'notice' ) ) );
			$agree  = 'yes' === self::field( 'agree' );
			$days   = self::field( 'days' );
			if ( ! in_array( $days, array_map( 'strval', self::DAYS ), true ) || mb_strlen( $notice ) > 300 || ( $agree && '' === $notice ) ) {
				wp_die( esc_html__( 'Choose a valid retention period and enter a notice of up to 300 characters when requiring agreement.', 'doorman-ai' ), '', array( 'response' => 400, 'back_link' => true ) );
			}
			$settings = array( 'notice' => $notice, 'agree' => $agree, 'days' => (int) $days );
			update_option( self::OPTION, $settings, false );
			if ( self::settings() != $settings ) {
				wp_die( esc_html__( 'Could not save privacy settings.', 'doorman-ai' ), '', array( 'response' => 500 ) );
			}
			wp_safe_redirect( add_query_arg( 'saved', 'settings', self::url() ) );
			exit;
		}
		$remove = 'delete' === $op && 'yes' === self::field( 'confirmed' );
		if ( ! $remove && 'export' !== $op ) {
			wp_die( esc_html__( 'Confirm deletion first.', 'doorman-ai' ), '', array( 'response' => 400 ) );
		}
		$row = null;
		if ( preg_match( '/^cnv_[A-Za-z0-9_-]{20}$/D', $key ) ) {
			$row = $remove ? $this->removeConversation( $key ) : $this->conversation( $key );
		} elseif ( preg_match( '/^form-([a-f0-9]{32})$/D', $key, $m ) ) {
			$row = ( new VisitorRequests( $this->plugin ) )->record( $m[1], $remove );
		} elseif ( str_starts_with( $key, 'lead-' ) ) {
			$row = $this->request( $key );
			if ( $row && $remove ) {
				$db  = $this->plugin->db();
				$row = 1 === $db->run( 'DELETE FROM ' . $db->prefix() . 'leads WHERE id = ? AND ' . $this->leadFields()['version'] . ' = ?', array( $row['id'], $row['inbox_version'] ) );
			}
		}
		if ( ! $row ) {
			wp_die( esc_html__( 'The record changed, is still active or was removed. Refresh before trying again.', 'doorman-ai' ), '', array( 'response' => 409, 'back_link' => true ) );
		}
		if ( $remove ) {
			wp_safe_redirect( add_query_arg( 'saved', 'deleted', self::url() ) );
			exit;
		}
		unset( $row['key'], $row['inbox_version'], $row['inbox_id'] );
		nocache_headers();
		header( 'Content-Disposition: attachment; filename="visitor-record.json"' );
		wp_send_json( $row );
	}

	/** The record index never includes a complete contact address or message. */
	private static function index( array $item ): array {
		$lead = isset( $item['id'] );
		return array(
			'key'   => $item['key'],
			'title' => $item['channel'] . ( $lead ? ' #' . $item['id'] : '' ),
			'at'    => $item['at'],
			'hint'  => mb_substr( (string) $item['contact'], 0, 1 ) . '•••',
		);
	}

	private function records( string $kind, string $term, int $page ): array {
		$db     = $this->plugin->db();
		$offset = ( $page - 1 ) * self::SIZE;
		$limit  = ' LIMIT ' . ( self::SIZE + 1 ) . ' OFFSET ' . $offset;
		if ( 'forms' === $kind ) {
			$rows = ( new VisitorRequests( $this->plugin ) )->recent();
			if ( '' !== $term ) {
				$rows = array_filter( $rows, static fn( $row ) => 0 === strcasecmp( $row['contact'] ?? '', $term ) );
			}
			return array_map( static fn( $r ) => self::index( Inbox::form( $r ) ), array_slice( $rows, $offset, self::SIZE + 1 ) );
		}
		if ( 'leads' === $kind ) {
			$rows = $db->all(
				'SELECT id, channel, created_at, ' . $this->leadFields()['version'] . ' AS inbox_version, LEFT(email,1) AS email FROM ' . $db->prefix() .
				'leads' . ( '' !== $term ? ' WHERE LOWER(email) = LOWER(?)' : '' ) . ' ORDER BY created_at DESC,id DESC' . $limit,
				'' !== $term ? array( $term ) : array()
			);
			return array_map( static fn( $r ) => self::index( Inbox::lead( $r ) ), $rows );
		}
		if ( 'agents' === $kind ) {
			$rows = $db->all( 'SELECT id, updated_at, closed FROM ' . $db->prefix() . 'conversations ORDER BY updated_at DESC,id DESC' . $limit );
			return array_map( static fn( $r ) => array(
				'key'    => $r['id'],
				'title'  => (int) $r['closed'] ? __( 'Closed conversation', 'doorman-ai' ) : __( 'Active conversation', 'doorman-ai' ),
				'at'     => (int) $r['updated_at'],
				'hint'   => $r['id'],
				'closed' => (bool) $r['closed'],
			), $rows );
		}
		return array();
	}

	public function page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tabs = array( 'leads' => __( 'Leads', 'doorman-ai' ), 'forms' => __( 'Chat forms', 'doorman-ai' ), 'agents' => __( 'Agent conversations', 'doorman-ai' ) );
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only list filters and links.
		$kind = isset( $_GET['kind'] ) && is_string( $_GET['kind'] ) ? sanitize_key( wp_unslash( $_GET['kind'] ) ) : '';
		$kind = isset( $tabs[ $kind ] ) ? $kind : '';
		$page = isset( $_GET['paged'] ) ? max( 1, min( 1000000, absint( wp_unslash( $_GET['paged'] ) ) ) ) : 1;
		$term = '';
		if ( 'POST' === Request::method() && isset( $_POST['find'] ) ) {
			check_admin_referer( self::nonce( 'search' ) );
			$term = sanitize_text_field( self::field( 'find' ) );
		}
		$linked = isset( $_GET['record'] );
		$legacy = ( 'leads' === $kind || $linked ) && array_diff( array( 'inbox_version', 'resolved_at' ), Tables::leadColumns() );
		if ( $linked ) {
			$record = $this->request( is_string( $_GET['record'] ) ? sanitize_text_field( wp_unslash( $_GET['record'] ) ) : '' );
			$rows   = $record ? array( self::index( $record ) ) : array();
		} else {
			$rows = $this->records( $kind, $term, $page );
		}
		$saved    = isset( $_GET['saved'] ) && is_string( $_GET['saved'] ) ? sanitize_key( wp_unslash( $_GET['saved'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
		$more     = count( $rows ) > self::SIZE;
		$settings = self::settings();
		$provider = ProviderCatalog::chatProviderId( (string) $this->plugin->setting( 'base_url' ) );
		$chat     = ProviderCatalog::chatProviders()[ $provider ]['label'] ?? __( 'Custom provider', 'doorman-ai' );
		$voice    = $this->plugin->voiceProvider();
		require __DIR__ . '/privacy-panel.php';
	}
}
