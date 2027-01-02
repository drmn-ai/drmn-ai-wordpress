<?php
/** Browser-only Admin preview. There is no remote write route. */
declare(strict_types=1);
namespace DoormanAi\WordPress;

defined( 'ABSPATH' ) || exit;

use DoormanAi\Core\ChatBrain;
use DoormanAi\Core\ProviderCatalog;
use DoormanAi\Core\Voice;
use DoormanAi\Core\KnowledgeRules;

final class ConnectedAdmin {
	private const ACTION = 'doorman_admin_preview';
	private const TEXT = array( 'assistant_name' => 100, 'greeting' => 4000, 'instructions' => 4000, 'business' => KnowledgeRules::MAX_FACTS );
	private const FLAGS = array( 'chat_enabled', 'agents_enabled', 'voice_enabled', 'requests_enabled' );

	public function __construct( private Plugin $plugin ) {}

	public function register(): void {
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'ajax' ) );
		add_action( 'wp_ajax_drmn_local_test', array( $this, 'localTest' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ) );
	}

	public function assets( string $page ): void {
		if ( 'settings_page_doorman-ai' === $page && current_user_can( 'manage_options' ) ) {
			wp_enqueue_script( 'doorman-connected', plugins_url( 'assets/connected-admin.js', DOORMAN_AI_FILE ), array( 'wp-i18n' ), DOORMAN_AI_VERSION . '-9', true );
			wp_set_script_translations( 'doorman-connected', 'drmn-ai' );
		}
	}

	public function panel(): void {
		?>
		<div id="doorman-connected" data-nonce="<?php echo esc_attr( wp_create_nonce( self::ACTION ) ); ?>">
			<div class="drmn-card-title">
				<h2><?php esc_html_e( 'Connected Admin', 'drmn-ai' ); ?></h2>
				<span class="drmn-badge is-optional"><?php esc_html_e( 'Optional · Free account', 'drmn-ai' ); ?></span>
			</div>
			<p><?php esc_html_e( 'Open your dashboard on drmn.ai to preview changes. Keep this WordPress tab open.', 'drmn-ai' ); ?></p>
			<div class="drmn-preview-actions">
				<button type="button" class="button button-primary" data-launch><?php esc_html_e( 'Open preview on drmn.ai', 'drmn-ai' ); ?></button>
				<button type="button" class="button" data-end hidden><?php esc_html_e( 'End session', 'drmn-ai' ); ?></button>
				<details>
					<summary><?php esc_html_e( 'What’s shared?', 'drmn-ai' ); ?></summary>
					<p><?php esc_html_e( 'Sign in to drmn.ai in a new tab. The service saves your sign-in identity, profile, verified email when shared and recent sign-in, connection and Playground activity dates. For up to 30 minutes, app.drmn.ai can display your site name and address, selected settings, page scope and number of exclusions, instructions, business facts, model, integration status, open request count, usage totals, daily limits and test conversations. WordPress keeps API keys and visitor records out of the preview. Use fictional examples. Only Save Changes in WordPress publishes edits. Chat, voice and local settings work without a drmn.ai account.', 'drmn-ai' ); ?></p>
				</details>
			</div>
			<p role="status"></p>
			<div data-review></div>
		</div>
		<?php
	}

	/** Only these non-secret settings cross the tab boundary. */
	private function settings(): array {
		$data = array();
		foreach ( self::TEXT as $key => $limit ) {
			$data[ $key ] = (string) $this->plugin->setting( $key );
		}
		foreach ( self::FLAGS as $key ) {
			$data[ $key ] = (bool) $this->plugin->setting( $key );
		}
		$data['pages_scope'] = KnowledgeRules::scope( (string) $this->plugin->setting( 'pages_scope' ) );
		return $data;
	}

	/** Validate a patch without running the options.php sanitizer or touching any saved settings. */
	public static function patch( array $input ): ?array {
		$out = array();
		foreach ( $input as $key => $value ) {
			if ( in_array( $key, self::FLAGS, true ) && is_bool( $value ) ) {
				$out[ $key ] = $value;
			} elseif ( 'pages_scope' === $key && in_array( $value, array( 'all', 'menus' ), true ) ) {
				$out[ $key ] = $value;
			} elseif ( isset( self::TEXT[ $key ] ) && is_string( $value ) && mb_strlen( $value ) <= self::TEXT[ $key ] ) {
				$out[ $key ] = in_array( $key, array( 'greeting', 'assistant_name' ), true ) ? sanitize_text_field( $value ) : sanitize_textarea_field( $value );
			} else {
				return null;
			}
		}
		return $out;
	}

	/**
	 * Validate only what a draft changes. A field equal to its saved value is left out,
	 * so a saved value the draft limits would reject (such as a longer saved name) still works.
	 */
	public static function draftPatch( array $input, Plugin $plugin ): ?array {
		foreach ( $input as $key => $value ) {
			if ( isset( self::TEXT[ $key ] ) && is_string( $value ) && $value === (string) $plugin->setting( $key ) ) {
				unset( $input[ $key ] );
			}
		}
		return self::patch( $input );
	}

	public function ajax(): void {
		$this->handle( false );
	}

	public function localTest(): void {
		$this->handle( true );
	}

	private function handle( bool $local ): void {
		if ( 'POST' !== Request::method() || ! current_user_can( 'manage_options' ) || ! check_ajax_referer( $local ? 'drmn_local_test' : self::ACTION, 'nonce', false ) ) {
			wp_send_json_error( 'denied', 403 );
		}
		// A JSON request body: it is decoded here and dispatch() validates each field it uses.
		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		$json  = isset( $_POST['request'] ) && is_string( $_POST['request'] ) ? wp_unslash( $_POST['request'] ) : null;
		$input = is_string( $json ) && strlen( $json ) <= 131072 ? json_decode( $json, true, 6 ) : null;
		if ( ! is_array( $input ) ) {
			wp_send_json_error( 'invalid', 400 );
		}
		try {
			$result = $local ? $this->play( $input ) : $this->dispatch( $input );
		} catch ( \Throwable $e ) {
			$result = 'provider';
		}
		if ( is_string( $result ) ) {
			wp_send_json_error( $result, 400 );
		}
		wp_send_json_success( $result );
	}

	public function dispatch( array $input ): array|string {
		$site = $this->plugin;
		$settings = $this->settings();
		$op = $input['op'] ?? '';
		$ready = '' !== trim( (string) $site->setting( 'api_key' ) );
		if ( 'read' === $op ) {
			// Aggregate counters only. Contacts and messages stay in the WordPress Inbox.
			$skip = KnowledgeRules::skipList( (string) $site->setting( 'skip_pages' ) );
			$counts = ( new Inbox( $site ) )->counts();
			$day    = gmdate( 'Ymd' );
			return array(
				'website' => home_url( '/' ),
				'siteName' => wp_specialchars_decode( wp_strip_all_tags( get_bloginfo( 'name' ) ), ENT_QUOTES ),
				'openRequests' => $counts['open'] ?? null,
				'today' => array(
					'replies' => $site->limits()->used( 'replies_' . $day ),
					'voice' => $site->limits()->used( 'voice_' . $day ),
					'dailyReplies' => (int) $site->setting( 'daily_replies' ),
					'dailyVoice' => (int) $site->setting( 'daily_voice' ),
				),
				'settings' => $settings,
				'exclusions' => count( $skip['ids'] ) + count( $skip['paths'] ),
				'canInstall' => current_user_can( 'activate_plugins' ),
				'ready' => $ready,
				'model' => (string) $site->setting( 'model' ),
				'usage' => Usage::total( 30 ),
				'integrations' => Integrations::groups( $site ),
			);
		}
		$patch = is_array( $input['changes'] ?? null ) ? self::patch( $input['changes'] ) : null;
		if ( null === $patch || ! is_array( $input['base'] ?? null ) || count( $input['base'] ) !== count( $settings ) ) {
			return 'invalid';
		}
		foreach ( $settings as $key => $value ) {
			if ( ( $input['base'][ $key ] ?? null ) !== $value ) {
				return 'stale';
			}
		}
		if ( 'review' === $op ) {
			return array( 'fields' => $patch );
		}
		$channel = $input['channel'] ?? '';
		$text = $input['message'] ?? null;
		if ( 'test' !== $op || ! in_array( $channel, array( 'web', 'agent' ), true ) || ! is_string( $text ) || '' === trim( $text ) || mb_strlen( $text ) > 1000 ) {
			return 'invalid';
		}
		$draft = array_replace( $settings, $patch );
		if ( ! $draft[ 'agent' === $channel ? 'agents_enabled' : 'chat_enabled' ] ) {
			return 'disabled';
		}
		if ( ! $ready ) {
			return 'key';
		}
		$user = get_current_user_id();
		$owner = ShopperGuard::lock( $user );
		if ( null === $owner ) {
			return 'busy';
		}
		try {
			if ( ! ShopperGuard::reserveStep() ) {
				return 'limit';
			}
			return array( 'answer' => $this->preview( $draft, $channel, $text ) );
		} finally {
			ShopperGuard::unlock( $user, $owner );
		}
	}

	/** Suggest models from the saved provider, including any saved custom model. */
	public function models(): array {
		$model = (string) $this->plugin->setting( 'model' );
		$catalog = ProviderCatalog::chatModels( ProviderCatalog::chatProviderId( (string) $this->plugin->setting( 'base_url' ) ) );
		return '' === $model ? $catalog : array( $model => $model ) + $catalog;
	}

	/** Only reachable with a local administrator nonce, never via the connected tab. */
	public function play( array $input ): array|string {
		$changes = $input['changes'] ?? array();
		$patch = is_array( $changes ) ? self::draftPatch( $changes, $this->plugin ) : null;
		$op = $input['op'] ?? null;
		if ( 'knowledge' === $op ) {
			return array( 'context' => $this->plugin->knowledge()->overview() );
		}
		if ( null === $patch || ! in_array( $op, array( 'conversation', 'compare', 'voice' ), true ) ) {
			return 'invalid';
		}
		$draft = array_replace( $this->settings(), $patch );
		$voice = 'voice' === $op;
		$channel = $input['channel'] ?? 'web';
		$text = $input['message'] ?? '';
		$history = $input['history'] ?? array();
		if ( ! is_array( $history ) || count( $history ) > 8 || ! in_array( $channel, array( 'web', 'agent' ), true ) ) {
			return 'invalid';
		}
		$messages = array();
		foreach ( $history as $line ) {
			if ( ! is_array( $line ) || ! in_array( $line['role'] ?? null, array( 'user', 'assistant' ), true ) ||
				! is_string( $line['content'] ?? null ) || mb_strlen( $line['content'] ) > 4000 ) {
				return 'invalid';
			}
			$messages[] = array( 'role' => $line['role'], 'content' => $line['content'] );
		}
		$model = null;
		if ( 'compare' === $op ) {
			$model = $input['model'] ?? '';
			// Allow the saved model as is, and ids such as @cf/meta/llama-3.1-8b-instruct.
			if ( ! is_string( $model ) || strlen( $model ) > 160 || ( $model !== (string) $this->plugin->setting( 'model' ) &&
				! preg_match( '~^@?[A-Za-z0-9][A-Za-z0-9.:_+-]*(?:/[A-Za-z0-9][A-Za-z0-9.:_+-]*)*$~D', $model ) ) ) {
				return 'invalid';
			}
		}
		if ( $voice ) {
			if ( ! $this->plugin->voiceReady() ) {
				return 'voice';
			}
		} elseif ( ! is_string( $text ) || '' === trim( $text ) || mb_strlen( $text ) > 1000 ) {
			return 'invalid';
		} elseif ( '' === trim( (string) $this->plugin->setting( 'api_key' ) ) ) {
			return 'key';
		}
		$user = get_current_user_id();
		$owner = ShopperGuard::lock( $user );
		if ( null === $owner ) {
			return 'busy';
		}
		try {
			if ( ! ShopperGuard::reserveStep() ) {
				return 'limit';
			}
			if ( $voice ) {
				$prompt = $this->brain( $draft )->system( array( 'channel' => 'voice' ) );
				$args = ( new Rest( $this->plugin ) )->voiceArgs( $prompt, array(), $draft['greeting'] );
				$args['max_minutes'] = min( 2, $args['max_minutes'] );
				$token = $this->plugin->health()->voiceToken( $args, false );
				if ( null === $token ) {
					return 'provider';
				}
				$session = Voice::clientConfig( array( 'token' => $token ) + $args );
				$session['provider'] = $args['provider'];
				if ( Voice::PROVIDER_GEMINI === $args['provider'] ) {
					$session['setup']['systemInstruction'] = array( 'parts' => array( array( 'text' => $prompt ) ) );
				}
				return array( 'session' => $session );
			}
			return array( 'answer' => $this->preview( $draft, $channel, $text, $messages, $model ) );
		} finally {
			ShopperGuard::unlock( $user, $owner );
		}
	}

	private function brain( array $draft, ?string $model = null ): ChatBrain {
		$site = $this->plugin;
		$knowledge = new WpKnowledge(
			array(
				'business' => $draft['business'],
				'pages_scope' => $draft['pages_scope'] ?? $site->setting( 'pages_scope' ),
				'skip_pages' => $site->setting( 'skip_pages' ),
			),
			true
		);
		// Never inject account details, action handlers or capability tools into tests.
		$config = array(
			'site_name' => $site->siteName(),
			'assistant_name' => $draft['assistant_name'],
			'instructions' => $draft['instructions'],
			'requests' => $draft['requests_enabled'],
			'requests_ask' => $site->setting( 'requests_ask' ),
			'booking_url' => (string) $site->setting( 'booking_url' ),
		);
		foreach ( array( 'base_url', 'api_key', 'model', 'max_reply_tokens' ) as $key ) {
			$config[ $key ] = $site->setting( $key );
		}
		if ( null !== $model ) {
			$config['model'] = $model;
		}
		return new ChatBrain( $site->http(), $knowledge, $config, array( Usage::class, 'record' ) );
	}

	private function preview( array $draft, string $channel, string $text, array $history = array(), ?string $model = null ): string {
		$brain = $this->brain( $draft, $model );
		$message = ( 'agent' === $channel ? "[The user's personal agent] " : '' ) . $text;
		$history[] = array( 'role' => 'user', 'content' => $message );
		return $brain->reply( $history, array( 'channel' => $channel, 'agent' => 'Test assistant', 'human' => false ) );
	}
}
