<?php
/**
 * Optional owner-only shopper. The account API never receives a URL, goal or turn.
 *
 * @package DoormanAi
 */
declare(strict_types=1);

namespace DoormanAi\WordPress;

defined( 'ABSPATH' ) || exit;

use DoormanAi\Core\MysteryVisit;

final class Shopper {
	public const OPTION = 'doorman_ai_shopper';
	private const SERVICE = 'https://app.drmn.ai';
	private const ACTION = 'doorman_ai_shopper';

	public function __construct( private Plugin $plugin ) {}

	public function register(): void {
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'ajax' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	public function assets( string $page ): void {
		if ( 'settings_page_doorman-ai' !== $page || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		wp_enqueue_style( 'doorman-shopper', plugins_url( 'assets/shopper.css', DOORMAN_AI_FILE ), array(), DOORMAN_AI_VERSION );
		wp_enqueue_script( 'doorman-shopper', plugins_url( 'assets/shopper.js', DOORMAN_AI_FILE ), array( 'wp-i18n' ), DOORMAN_AI_VERSION . '-8', true );
		wp_set_script_translations( 'doorman-shopper', 'drmn-ai' );
	}

	private function remote( string $action, string $token ): ?array {
		if ( ! preg_match( '/^[a-f0-9]{64}$/D', $token ) ) {
			return null;
		}
		$res = wp_safe_remote_post(
			self::SERVICE . '/api/wordpress?action=' . $action,
			array(
				'timeout' => 12,
				'redirection' => 0,
				'limit_response_size' => 65536,
				'user-agent' => 'Doorman-WordPress-Shopper/1',
				'headers' => array( 'Authorization' => 'Bearer ' . $token ),
				'cookies' => array(),
				'body' => '',
			)
		);
		if ( is_wp_error( $res ) || 200 !== wp_remote_retrieve_response_code( $res ) ) {
			return null;
		}
		$result = json_decode( wp_remote_retrieve_body( $res ), true );
		return is_bool( $result['connected'] ?? null ) ? $result : null;
	}

	/** A posted field, read only after ajax() has checked the nonce. */
	private static function field( string $name ): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- ajax() verifies the nonce before any field is read.
		return isset( $_POST[ $name ] ) && is_string( $_POST[ $name ] ) ? sanitize_textarea_field( wp_unslash( $_POST[ $name ] ) ) : '';
	}

	public function ajax(): void {
		if ( 'POST' !== Request::method() || ! current_user_can( 'manage_options' ) || ! check_ajax_referer( self::ACTION, 'nonce', false ) ) {
			wp_send_json_error( 'denied', 403 );
		}
		$user  = get_current_user_id();
		$owner = ShopperGuard::lock( $user );
		if ( null === $owner ) {
			wp_send_json_error( 'busy', 409 );
		}
		try {
			$result = $this->dispatch( self::field( 'op' ), $user );
		} catch ( \Throwable $e ) {
			// Never return a provider response, credential, stack trace or site settings.
			$result = 'provider';
		} finally {
			ShopperGuard::unlock( $user, $owner );
		}
		if ( is_string( $result ) ) {
			wp_send_json_error( $result, 400 );
		}
		wp_send_json_success( $result );
	}

	private function dispatch( string $op, int $user ): array|string {
		$pending = 'dai_shopper_pair_' . $user;
		$key = 'dai_shopper_visit_' . $user;
		$token = (string) get_option( self::OPTION, '' );
		if ( 'connect' === $op && '' === $token ) {
			$secret = bin2hex( random_bytes( 32 ) );
			if ( ! set_transient( $pending, $secret, 600 ) ) {
				return 'storage';
			}
			return array( 'pair' => hash( 'sha256', $secret ) );
		}
		if ( 'check' === $op && '' === $token ) {
			$secret = (string) get_transient( $pending );
			if ( '' === $secret ) {
				return 'expired';
			}
			$result = $this->remote( 'check', $secret );
			if ( null === $result ) {
				return 'service';
			}
			if ( $result['connected'] ) {
				if ( ! add_option( self::OPTION, $secret, '', false ) ) {
					return 'storage';
				}
				delete_transient( $pending );
			}
			return $result;
		}
		if ( 'clear' === $op ) {
			// Only the visit this tab shows: a stale tab must not clear a visit started in another one.
			$stored = get_transient( $key );
			if ( is_array( $stored ) && is_string( $stored['id'] ?? null ) && hash_equals( $stored['id'], self::field( 'id' ) ) ) {
				delete_transient( $key );
			}
			return array();
		}
		if ( '' === $token ) {
			return 'account';
		}
		if ( 'disconnect' === $op ) {
			$removed = $this->remote( 'disconnect', $token );
			delete_option( self::OPTION );
			delete_transient( $key );
			delete_transient( $pending );
			return array( 'removed' => false === ( $removed['connected'] ?? null ) );
		}
		if ( 'check' === $op ) {
			return array( 'connected' => true );
		}
		$run = get_transient( $key );
		$fingerprint = hash( 'sha256', $token );
		$current = is_array( $run ) && $run['expires'] > time() && $run['connection'] === $fingerprint;
		if ( 'restore' === $op ) {
			return $current ? self::view( $run ) : array();
		}
		$config = array( 'site_name' => $this->plugin->siteName() );
		foreach ( array( 'api_key', 'model', 'base_url', 'max_reply_tokens', 'instructions', 'assistant_name' ) as $field ) {
			$config[ $field ] = $this->plugin->setting( $field );
		}
		if ( '' === trim( (string) $config['api_key'] ) ) {
			return 'key';
		}
		if ( 'start' === $op ) {
			// Decode the raw JSON first. draftPatch() sanitizes each text field it keeps.
			// phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- ajax() verifies the nonce; draftPatch() validates and sanitizes.
			$raw = isset( $_POST['draft'] ) && is_string( $_POST['draft'] ) ? wp_unslash( $_POST['draft'] ) : '';
			$draft = '' === $raw ? array() : ( strlen( $raw ) <= 131072 ? json_decode( $raw, true, 3 ) : null );
			$patch = is_array( $draft ) ? ConnectedAdmin::draftPatch( $draft, $this->plugin ) : null;
			if ( null === $patch ) {
				return 'input';
			}
			$profile = self::field( 'profile' );
			$goal = trim( self::field( 'goal' ) );
			if ( ! in_array( $profile, MysteryVisit::PROFILES, true ) || '' === $goal || mb_strlen( $goal ) > 600 ) {
				return 'input';
			}
			$library = $this->remote( 'profiles', $token );
			if ( null === $library ) {
				return 'service';
			}
			if ( ! $library['connected'] ) {
				delete_option( self::OPTION );
				return 'account';
			}
			$run = MysteryVisit::begin( $profile, $goal, $library['profiles'] ?? array(), $config['model'] );
			$run['connection'] = $fingerprint;
			$run['draft'] = array_intersect_key( $patch, array_flip( array( 'instructions', 'business', 'assistant_name' ) ) );
		} elseif ( 'next' === $op ) {
			if ( ! $current || ! hash_equals( $run['id'], self::field( 'id' ) ) || $run['model'] !== $config['model'] ) {
				return 'expired';
			}
			if ( isset( $run['report'] ) || (string) count( $run['turns'] ) !== self::field( 'step' ) ) {
				return self::view( $run ); // Duplicate delivery or a lost reply.
			}
			if ( ! ShopperGuard::reserveStep() ) {
				return 'limit';
			}
			$draft = $run['draft'] ?? array();
			$knowledge = new WpKnowledge(
				array(
					'business' => $draft['business'] ?? $this->plugin->setting( 'business' ),
					'pages_scope' => $this->plugin->setting( 'pages_scope' ),
					'skip_pages' => $this->plugin->setting( 'skip_pages' ),
				),
				true
			);
			$visit = new MysteryVisit( $this->plugin->http(), $knowledge, array_replace( $config, $draft ) );
			$run = $visit->advance( $run );
		} else {
			return 'input';
		}
		$ttl = $run['expires'] - time();
		if ( $ttl < 1 || ! set_transient( $key, $run, $ttl ) ) {
			return 'storage';
		}
		return self::view( $run );
	}

	private static function view( array $run ): array {
		unset( $run['draft'], $run['guide'], $run['connection'] );
		return $run;
	}

	public function panel(): void {
		$connected = '' !== (string) get_option( self::OPTION, '' );
		$model = (string) $this->plugin->setting( 'model' );
		$nonce = wp_create_nonce( self::ACTION );
		require __DIR__ . '/shopper-panel.php';
	}
}
