<?php
/**
 * Settings → drmn.ai: a status checklist, tabbed settings, and a log of agent conversations.
 *
 * @package DoormanAi
 */

declare(strict_types=1);

namespace DoormanAi\WordPress;

defined( 'ABSPATH' ) || exit;

use DoormanAi\Core\Capability;
use DoormanAi\Core\KnowledgeRules;
use DoormanAi\Core\ProviderCatalog;
use DoormanAi\Core\VisitorRequest;
use DoormanAi\Core\Voice;

final class Admin {
	/** The chat host whose wp-config.php key was confirmed earlier in this request, if any. */
	private static ?string $confirmedHost = null;


	public const PAGE = 'doorman-ai';

	/** @var array<int,string> */
	public const TAB_IDS = array( 'overview', 'playground', 'play-voice', 'compare', 'assistant', 'voice', 'requests', 'rules', 'integrations', 'knowledge', 'chat', 'alerts', 'shopper' );

	public function __construct( private Plugin $plugin ) {}

	public function register(): void {
		( new Shopper( $this->plugin ) )->register();
		( new ConnectedAdmin( $this->plugin ) )->register();
		add_action( 'admin_post_doorman_inbox_status', array( new Inbox( $this->plugin ), 'handle' ) );
		add_action( 'admin_post_doorman_privacy', array( new Privacy( $this->plugin ), 'handle' ) );
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_init', array( $this, 'init' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( DOORMAN_AI_FILE ), array( $this, 'links' ) );
		add_filter( 'wp_redirect', array( $this, 'preserveTab' ) );
	}

	/**
	 * Styles and scripts for Settings → drmn.ai. The tab picker runs in the head; the settings
	 * script runs in the footer with the provider catalog it needs. The Inbox and Privacy views use neither.
	 */
	public function enqueue( string $hook ): void {
		if ( current_user_can( 'manage_options' ) && ! is_network_admin() && ! is_user_admin() ) {
			wp_add_inline_style( 'common', '#adminmenu #toplevel_page_drmn-ai .wp-menu-image img{width:20px;height:20px;padding:7px 0 0;opacity:1}' );
		}
		if ( 'settings_page_' . self::PAGE !== $hook ) {
			return;
		}
		$base = plugins_url( 'assets/', DOORMAN_AI_FILE );
		wp_enqueue_style( 'doorman-ai-admin', $base . 'admin.css', array(), DOORMAN_AI_VERSION . '-8' );
		wp_enqueue_script( 'drmn-nav', $base . 'navigation.js', array(), DOORMAN_AI_VERSION . '-8', true );
		if ( '' !== $this->requestedView() ) {
			return;
		}
		wp_enqueue_script( 'drmn-call', $base . 'test-call.js', array(), DOORMAN_AI_VERSION . '-8', true );
		wp_enqueue_script( 'drmn-play', $base . 'playground.js', array( 'drmn-call', 'wp-i18n' ), DOORMAN_AI_VERSION . '-8', true );
		wp_set_script_translations( 'drmn-play', 'drmn-ai' );
		wp_register_script( 'doorman-ai-admin-tabs', false, array(), DOORMAN_AI_VERSION, false );
		wp_enqueue_script( 'doorman-ai-admin-tabs' );
		wp_add_inline_script( 'doorman-ai-admin-tabs', $this->tabBootScript() );
		$json = wp_json_encode( $this->scriptCatalog() );
		if ( ! is_string( $json ) ) {
			return;
		}
		wp_enqueue_script( 'doorman-ai-admin', $base . 'admin.js', array( 'drmn-nav' ), DOORMAN_AI_VERSION . '-8', true );
		wp_add_inline_script( 'doorman-ai-admin', 'var doormanAiCatalog = ' . $json . ';', 'before' );
	}

	/** Which view of the settings page is open: '' for the settings, or 'inbox' or 'privacy'. */
	private function requestedView(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only view selection.
		$view = isset( $_GET['view'] ) && is_string( $_GET['view'] ) ? sanitize_key( wp_unslash( $_GET['view'] ) ) : '';
		return in_array( $view, array( 'inbox', 'privacy' ), true ) ? $view : '';
	}

	public function menu(): void {
		add_options_page( 'drmn.ai', 'drmn.ai', 'manage_options', self::PAGE, array( $this, 'page' ) );

		if ( is_network_admin() || is_user_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		// Point the flyout at the original settings screen. Its hook, saved links and
		// Settings API redirects stay the same regardless of how the user arrives.
		add_menu_page( 'drmn.ai', 'drmn.ai', 'manage_options', 'drmn-ai', '', plugins_url( 'assets/drmn.svg', DOORMAN_AI_FILE ) );
		$base = admin_url();
		foreach ( self::shortcuts() as $items ) {
			foreach ( $items as [ $label, $href ] ) {
				if ( str_starts_with( $href, $base ) ) {
					add_submenu_page( 'drmn-ai', $label, esc_html( $label ), 'manage_options', substr( $href, strlen( $base ) ) );
				}
			}
		}
		remove_submenu_page( 'drmn-ai', 'drmn-ai' ); // Overview replaces the automatic parent link.
	}

	/** @return array<string,array<string,array{string,string}>> Local links shared by the toolbar and sidebar. */
	private static function shortcuts(): array {
		$url    = admin_url( 'options-general.php?page=' . self::PAGE );
		$groups = array(
			'daily'    => array( 'overview', 'inbox' ),
			'settings' => array( 'assistant', 'voice', 'requests', 'rules', 'integrations', 'knowledge', 'chat' ),
			'tools'    => array( 'alerts', 'playground' ),
			'admin'    => array( 'privacy' ),
		);
		if ( current_user_can( 'activate_plugins' ) ) {
			$groups['admin'][] = 'installation';
		}
		$links = array();
		foreach ( $groups as $group => $items ) {
			foreach ( $items as $id ) {
				$href = match ( $id ) {
					'overview'     => $url . '&tab=overview#doorman-ai-tabs',
					'inbox'        => Inbox::url(),
					'voice'        => $url . '&tab=voice#doorman-voice-calls',
					'playground'   => $url . '&tab=playground#doorman-ai-tabs',
					'privacy'      => Privacy::url(),
					'installation' => admin_url( 'plugins.php?s=drmn.ai' ),
					default        => $url . '&tab=' . $id . '#doorman-ai-tabs',
				};
				$links[ $group ][ $id ] = array( self::tabLabel( $id ), $href );
			}
		}
		return $links;
	}

	/** Site-local shortcuts only. No provider requests, analytics or Inbox queries on page views. */
	public static function toolbar( \WP_Admin_Bar $bar ): void {
		if ( is_network_admin() || is_user_admin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$url = admin_url( 'options-general.php?page=' . self::PAGE );
		$bar->add_node(
			array(
				'id'    => 'drmn-ai',
				'title' => '<span class="ab-icon" aria-hidden="true"><img alt="" src="' . esc_url( plugins_url( 'assets/drmn.svg', DOORMAN_AI_FILE ) ) . '" width="22" height="22" style="display:block;width:22px;height:22px;margin:1px 0"></span><span class="ab-label">drmn.ai</span>',
				'href'  => $url,
				'meta'  => array( 'menu_title' => esc_attr__( 'drmn.ai shortcuts', 'drmn-ai' ) ),
			)
		);
		foreach ( self::shortcuts() as $group => $items ) {
			$parent = 'drmn-ai-' . $group;
			$bar->add_group(
				array(
					'id'     => $parent,
					'parent' => 'drmn-ai',
					'meta'   => array( 'class' => 'tools' === $group ? 'ab-sub-secondary' : '' ),
				)
			);
			foreach ( $items as $id => [ $label, $href ] ) {
				$bar->add_node(
					array(
						'id'     => 'drmn-ai-' . $id,
						'parent' => $parent,
						'title'  => esc_html( $label ),
						'href'   => $href,
					)
				);
			}
		}
	}

	/** @param array<int,string> $links */
	public function links( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=' . self::PAGE ) ) . '">' . esc_html__( 'Settings', 'drmn-ai' ) . '</a>' );
		return $links;
	}

	public function init(): void {
		register_setting(
			self::PAGE,
			Plugin::OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => array(),
				'capability'        => 'manage_options',
				'show_in_rest'      => false,
			)
		);
		// A follow-up WP-CLI command must run even while the browser's activation redirect is pending.
		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			return;
		}
		// Straight to the settings page after activation, so the key is the next click.
		if ( get_transient( 'doorman_ai_activated' ) && current_user_can( 'manage_options' ) && ! isset( $_GET['activate-multi'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			delete_transient( 'doorman_ai_activated' );
			wp_safe_redirect( admin_url( 'options-general.php?page=' . self::PAGE ) );
			exit;
		}
	}

	/**
	 * @param mixed $input
	 * @return array<string,mixed>
	 */
	public function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$old   = array_merge( Plugin::defaults(), (array) get_option( Plugin::OPTION, array() ) );
		$out   = $old;

		$key = isset( $input['api_key'] ) ? trim( sanitize_text_field( (string) $input['api_key'] ) ) : '';
		if ( '' !== $key && ! str_contains( $key, '•' ) ) {
			$out['api_key'] = $key; // An empty or masked field keeps the saved key.
		}
		if ( ! empty( $input['forget_key'] ) ) {
			$out['api_key'] = '';
		}
		$deepgram = isset( $input['deepgram_api_key'] ) ? trim( sanitize_text_field( (string) $input['deepgram_api_key'] ) ) : '';
		if ( '' !== $deepgram && ! str_contains( $deepgram, '•' ) ) {
			$out['deepgram_api_key'] = $deepgram; // An empty or masked field keeps the saved key.
		}
		if ( ! empty( $input['forget_deepgram_key'] ) ) {
			$out['deepgram_api_key'] = '';
		}
		foreach ( array( 'openai', 'gemini', 'vapi' ) as $voice_key ) {
			$posted = isset( $input[ $voice_key . '_api_key' ] ) ? trim( sanitize_text_field( (string) $input[ $voice_key . '_api_key' ] ) ) : '';
			if ( '' !== $posted && ! str_contains( $posted, '•' ) ) {
				$out[ $voice_key . '_api_key' ] = $posted; // An empty or masked field keeps the saved key.
			}
			if ( ! empty( $input[ 'forget_' . $voice_key . '_key' ] ) ) {
				$out[ $voice_key . '_api_key' ] = '';
			}
		}
		if ( isset( $input['voice_provider'] ) ) {
			$out['voice_provider'] = Voice::provider( sanitize_text_field( (string) $input['voice_provider'] ) );
		}
		$base = isset( $input['base_url'] ) ? esc_url_raw( trim( (string) $input['base_url'] ), array( 'https' ) ) : '';
		$out['base_url'] = '' !== $base ? untrailingslashit( $base ) : Plugin::defaults()['base_url'];
		foreach ( array( 'model', 'voice_model', 'voice_name' ) as $field ) {
			$this->assignChoice( $input, $out, $field, (string) Plugin::defaults()[ $field ], false, false, 0 );
		}
		$this->applyChatProvider( $input, $old, $out );
		// Never forward an existing chat credential to a different provider.
		$host_changed = strtolower( (string) wp_parse_url( (string) $old['base_url'], PHP_URL_HOST ) )
			!== strtolower( (string) wp_parse_url( (string) $out['base_url'], PHP_URL_HOST ) );
		if ( $host_changed ) {
			$constant = null !== Plugin::apiKeyConstant();
			$reused   = '' !== $out['api_key'] && $out['api_key'] === $old['api_key'];
			$new_host = strtolower( (string) wp_parse_url( (string) $out['base_url'], PHP_URL_HOST ) );
			if ( $constant && ! empty( $input['confirm_key_host'] ) ) {
				// WordPress sanitizes a first save twice (update_option, then add_option), and the
				// second pass no longer has the checkbox. Remember the host confirmed in this request.
				self::$confirmedHost = $new_host;
			}
			$confirmed = $constant && ( ! empty( $input['confirm_key_host'] ) || self::$confirmedHost === $new_host );
			if ( $constant ? ! $confirmed : $reused ) {
				if ( function_exists( 'add_settings_error' ) ) {
					add_settings_error( Plugin::OPTION, 'provider_key', __( 'Settings unchanged. Enter a new API key or confirm your wp-config.php key for the new chat provider.', 'drmn-ai' ) );
				}
				return $old;
			}
			if ( $constant ) {
				$out['api_key'] = '';
			}
		}
		$this->assignChoice( $input, $out, 'assistant_name', '', false, true, 0 );
		// A new or changed name keeps the 100-character limit that Admin and Draft mode use.
		// An unchanged saved name stays as it is, so saving never shortens it.
		if ( $out['assistant_name'] !== (string) $old['assistant_name'] ) {
			$out['assistant_name'] = mb_substr( (string) $out['assistant_name'], 0, 100 );
		}
		foreach ( array( 'deepgram_listen_model', 'deepgram_think_model', 'deepgram_speak_model', 'openai_voice_model', 'openai_voice_name', 'gemini_voice_model', 'gemini_voice_name' ) as $field ) {
			$this->assignChoice( $input, $out, $field, (string) Plugin::defaults()[ $field ], true, false, 120 );
		}
		// Vapi offers fixed lists. Anything else keeps the saved choice, or the default on a first save.
		if ( isset( $input['vapi_voice_model'] ) ) {
			$model                   = sanitize_text_field( (string) $input['vapi_voice_model'] );
			$out['vapi_voice_model'] = isset( Voice::VAPI_MODELS[ $model ] ) ? $model : (string) ( $old['vapi_voice_model'] ?? Voice::DEFAULT_VAPI_MODEL );
		}
		if ( isset( $input['vapi_voice_name'] ) ) {
			$voice                  = sanitize_text_field( (string) $input['vapi_voice_name'] );
			$out['vapi_voice_name'] = in_array( $voice, Voice::VAPI_VOICES, true ) ? $voice : (string) ( $old['vapi_voice_name'] ?? Voice::DEFAULT_VAPI_VOICE );
		}
		if ( isset( $input['deepgram_think_provider'] ) ) {
			$out['deepgram_think_provider'] = Voice::thinkProvider( sanitize_text_field( (string) $input['deepgram_think_provider'] ) );
		}
		if ( isset( $input['deepgram_region'] ) ) {
			$out['deepgram_region'] = Voice::region( sanitize_text_field( (string) $input['deepgram_region'] ) );
		}
		if ( isset( $input['deepgram_think_endpoint'] ) ) {
			$endpoint = esc_url_raw( trim( (string) $input['deepgram_think_endpoint'] ), array( 'https' ) );
			$out['deepgram_think_endpoint'] = Voice::httpsUrl( is_string( $endpoint ) ? $endpoint : '' );
		}
		$out['requests_email'] = sanitize_email( (string) ( $input['requests_email'] ?? '' ) );
		$out['booking_url']    = VisitorRequest::bookingUrl( esc_url_raw( trim( (string) ( $input['booking_url'] ?? '' ) ), array( 'https' ) ) );
		$out['booking_label']  = mb_substr( sanitize_text_field( (string) ( $input['booking_label'] ?? '' ) ), 0, 40 );
		$out['alerts_email']   = sanitize_email( (string) ( $input['alerts_email'] ?? '' ) );
		foreach ( array( 'greeting', 'instructions', 'description', 'no_person', 'unavailable', 'blocked_agents', 'requests_ask' ) as $field ) {
			$out[ $field ] = isset( $input[ $field ] ) ? mb_substr( sanitize_textarea_field( (string) $input[ $field ] ), 0, 4000 ) : '';
		}
		$out['business']    = isset( $input['business'] ) ? mb_substr( sanitize_textarea_field( (string) $input['business'] ), 0, KnowledgeRules::MAX_FACTS ) : '';
		$out['skip_pages']  = isset( $input['skip_pages'] ) ? mb_substr( sanitize_textarea_field( (string) $input['skip_pages'] ), 0, 8000 ) : '';
		$out['pages_scope'] = KnowledgeRules::scope( (string) ( $input['pages_scope'] ?? $old['pages_scope'] ?? 'all' ) );
		$out['invite_text']  = Plugin::inviteText( sanitize_text_field( (string) ( $input['invite_text'] ?? '' ) ) );
		$out['invite_delay'] = Plugin::inviteDelay( $input['invite_delay'] ?? Plugin::defaults()['invite_delay'] );
		foreach ( array( 'agents_enabled', 'signin_enabled', 'chat_enabled', 'voice_enabled', 'ask_link_text', 'invite_enabled', 'requests_enabled', 'alerts_enabled', 'alerts_all_admins' ) as $field ) {
			$out[ $field ] = empty( $input[ $field ] ) ? 0 : 1;
		}
		$out['color']         = sanitize_hex_color( (string) ( $input['color'] ?? '' ) ) ?: Plugin::defaults()['color'];
		$position               = isset( $input['widget_position'] ) ? (string) $input['widget_position'] : (string) ( $old['widget_position'] ?? '' );
		$out['widget_position'] = Plugin::widgetPosition( sanitize_text_field( $position ) );
		$out['daily_replies'] = max( 0, min( 100000, (int) ( $input['daily_replies'] ?? 500 ) ) );
		$out['daily_voice']   = max( 0, min( 10000, (int) ( $input['daily_voice'] ?? 40 ) ) );
		$out['voice_minutes'] = max( 1, min( 25, (int) ( $input['voice_minutes'] ?? 5 ) ) );
		$out['max_reply_tokens'] = max( 0, min( 16000, (int) ( $input['max_reply_tokens'] ?? 1500 ) ) );
		$previous                 = is_array( $old['capabilities'] ?? null ) ? $old['capabilities'] : array();
		$posted                   = is_array( $input['capabilities'] ?? null ) ? $input['capabilities'] : null;
		$out['capabilities']      = null === $posted ? $previous : $this->plugin->capabilities()->sanitize( $posted, $previous );

		delete_transient( 'dai_overview' );
		delete_transient( 'doorman_ai_provider_check' );
		delete_transient( 'doorman_ai_voice_check' );
		return $out;
	}

	/**
	 * Keeps the open tab in the URL after Save Changes. options.php has already checked the nonce.
	 */
	public function preserveTab( string $location ): string {
		if ( ! str_contains( $location, 'page=' . self::PAGE ) ) {
			return $location;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- options.php checked the settings nonce before redirecting; this only picks the tab to return to.
		$raw = isset( $_POST['doorman_ai_tab'] ) && is_string( $_POST['doorman_ai_tab'] ) ? sanitize_key( wp_unslash( $_POST['doorman_ai_tab'] ) ) : '';
		if ( ! in_array( $raw, self::TAB_IDS, true ) ) {
			return $location;
		}
		return add_query_arg( 'tab', $raw, $location );
	}

	/**
	 * Applies a Chat provider choice when the browser did not rewrite the address and model.
	 * xAI and OpenAI fill their preset address and default model. A custom address typed in the
	 * same save, and a model typed under Custom…, are left as entered. The choice is not stored.
	 *
	 * @param array<string,mixed> $input
	 * @param array<string,mixed> $old
	 * @param array<string,mixed> $out
	 */
	private function applyChatProvider( array $input, array $old, array &$out ): void {
		if ( ! isset( $input['chat_provider'] ) ) {
			return;
		}
		$chosen = sanitize_key( (string) $input['chat_provider'] );
		if ( ProviderCatalog::CHAT_CUSTOM === $chosen || ! isset( ProviderCatalog::chatProviders()[ $chosen ] ) ) {
			return;
		}
		$spec        = ProviderCatalog::chatProviders()[ $chosen ];
		$posted_base = ProviderCatalog::normalizeBaseUrl( (string) $out['base_url'] );
		$old_base    = ProviderCatalog::normalizeBaseUrl( (string) ( $old['base_url'] ?? '' ) );
		$typed_address = '' !== $posted_base
			&& $posted_base !== $old_base
			&& ProviderCatalog::CHAT_CUSTOM === ProviderCatalog::chatProviderId( (string) $out['base_url'] );
		if ( $typed_address ) {
			return;
		}
		$out['base_url'] = $spec['base_url'];
		$typed_model     = isset( $input['model_choice'] )
			&& ProviderCatalog::CUSTOM === $this->cleanSetting( (string) $input['model_choice'], 0 )
			&& '' !== (string) $out['model'];
		// The default replaces the model only when the provider changes. On the same provider a
		// model can drop out of the list after a refresh while the form is open, and the posted
		// one is what the site owner chose, so it is kept.
		$switching = ProviderCatalog::chatProviderId( (string) ( $old['base_url'] ?? '' ) ) !== $chosen;
		if ( $switching && ! $typed_model && ! array_key_exists( (string) $out['model'], $spec['models'] ) ) {
			$out['model'] = $spec['default_model'];
		}
	}

	/**
	 * A posted preset, its Custom text, or the legacy plain field.
	 * Missing deepgram fields keep the saved value. Other missing fields use the default,
	 * and an empty assistant name stays empty, matching the previous text inputs.
	 *
	 * @param array<string,mixed> $input
	 * @param array<string,mixed> $out
	 */
	private function assignChoice( array $input, array &$out, string $field, string $fallback, bool $keepWhenMissing, bool $allowEmpty, int $max ): void {
		$resolved = ProviderCatalog::resolvePosted(
			$this->postedString( $input, $field . '_choice', $max ),
			$this->postedString( $input, $field . '_custom', $max ),
			$this->postedString( $input, $field, $max ),
			$fallback,
			$allowEmpty
		);
		if ( null === $resolved ) {
			if ( ! $keepWhenMissing ) {
				$out[ $field ] = $allowEmpty ? '' : $fallback;
			}
			return;
		}
		$out[ $field ] = $resolved;
	}

	/** @param array<string,mixed> $input */
	private function postedString( array $input, string $key, int $max ): ?string {
		if ( ! array_key_exists( $key, $input ) ) {
			return null;
		}
		$value = $input[ $key ];
		return $this->cleanSetting( is_scalar( $value ) ? (string) $value : '', $max );
	}

	private function cleanSetting( string $value, int $max ): string {
		$value = sanitize_text_field( $value );
		return $max > 0 ? mb_substr( $value, 0, $max ) : $value;
	}

	private function requestedTab(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab selection.
		$tab = isset( $_GET['tab'] ) && is_string( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		return in_array( $tab, self::TAB_IDS, true ) ? $tab : 'overview';
	}

	private static function tabLabel( string $id ): string {
		return match ( $id ) {
			'overview'     => __( 'Overview', 'drmn-ai' ),
			'inbox'        => __( 'Inbox', 'drmn-ai' ),
			'assistant'    => __( 'Chat widget', 'drmn-ai' ),
			'voice'        => __( 'Voice', 'drmn-ai' ),
			'requests'     => __( 'Personal agents', 'drmn-ai' ),
			'rules'        => __( 'House rules', 'drmn-ai' ),
			'integrations' => __( 'Integrations', 'drmn-ai' ),
			'knowledge'    => __( 'Knowledge', 'drmn-ai' ),
			'chat'         => __( 'Models', 'drmn-ai' ),
			'alerts'       => __( 'Usage & limits', 'drmn-ai' ),
			'playground'   => __( 'Playground', 'drmn-ai' ),
			'shopper'      => __( 'Mystery shopper', 'drmn-ai' ),
			'privacy'      => __( 'Data & privacy', 'drmn-ai' ),
			'installation' => __( 'Installation', 'drmn-ai' ),
			default        => $id,
		};
	}

	/** @return array{before:string,after:string} */
	private function keyCopy( string $provider ): array {
		if ( ProviderCatalog::CHAT_OPENAI === $provider ) {
			return array(
				'before' => __( 'An OpenAI key from ', 'drmn-ai' ),
				'after'  => __( '. It powers chat. When Voice provider is OpenAI, it powers voice too.', 'drmn-ai' ),
			);
		}
		if ( ProviderCatalog::CHAT_ANTHROPIC === $provider ) {
			return array(
				'before' => __( 'An Anthropic API key from ', 'drmn-ai' ),
				'after'  => __( '. Claude handles chat and personal agents. For voice, choose OpenAI, Gemini or Deepgram with its own key.', 'drmn-ai' ),
			);
		}
		if ( ProviderCatalog::CHAT_META === $provider ) {
			return array(
				'before' => __( 'A Meta Model API key from ', 'drmn-ai' ),
				'after'  => __( '. Muse powers text chat and personal agents. For voice, choose OpenAI, Gemini or Deepgram with its own key.', 'drmn-ai' ),
			);
		}
		if ( ProviderCatalog::CHAT_GEMINI === $provider ) {
			return array(
				'before' => __( 'A Gemini key from ', 'drmn-ai' ),
				'after'  => __( '. It powers chat. When Voice provider is Gemini, it powers voice too.', 'drmn-ai' ),
			);
		}
		if ( ProviderCatalog::CHAT_CUSTOM === $provider ) {
			return array(
				'before' => __( 'A key for the OpenAI-compatible API at the address under Advanced.', 'drmn-ai' ),
				'after'  => '',
			);
		}
		return array(
			'before' => __( 'An xAI key from ', 'drmn-ai' ),
			'after'  => __( '. It powers chat. When Voice provider is xAI, it powers voice too.', 'drmn-ai' ),
		);
	}

	/** @return array<string,mixed> */
	private function scriptCatalog(): array {
		$catalog = ProviderCatalog::clientCatalog();
		foreach ( array_keys( $catalog['chat'] ) as $id ) {
			$copy                                  = $this->keyCopy( (string) $id );
			$catalog['chat'][ $id ]['keyBefore']   = $copy['before'];
			$catalog['chat'][ $id ]['keyAfter']    = $copy['after'];
		}
		$catalog['customLabel'] = __( 'Custom…', 'drmn-ai' );
		$catalog['preview']     = array(
			'url'     => admin_url( 'admin-ajax.php' ),
			'action'  => ProviderLists::PREVIEW,
			'nonce'   => wp_create_nonce( ProviderLists::PREVIEW ),
			'loading' => __( 'Getting a sample…', 'drmn-ai' ),
			'playing' => __( 'Playing', 'drmn-ai' ),
			'stop'    => __( 'Stop', 'drmn-ai' ),
			'play'    => __( 'Play', 'drmn-ai' ),
			'failed'  => __( 'Couldn\'t play this voice.', 'drmn-ai' ),
			'blocked' => __( 'The browser blocked playback. Click Play again.', 'drmn-ai' ),
		);
		$catalog['storedNote']  = __( 'It is stored in this site\'s database.', 'drmn-ai' );
		return $catalog;
	}

	private function settingsNav(): void {
		$view = $this->requestedView();
		$tab = $view ?: $this->requestedTab();
		if ( in_array( $tab, array( 'play-voice', 'shopper', 'compare' ), true ) ) {
			$tab = 'playground';
		}
		$headings = array(
			'daily'    => __( 'Daily operations', 'drmn-ai' ),
			'settings' => __( 'Your doorman', 'drmn-ai' ),
			'tools'    => __( 'Insights & tools', 'drmn-ai' ),
			'admin'    => __( 'Administration', 'drmn-ai' ),
		);
		$inbox = new Inbox( $this->plugin );
		echo '<nav class="nav-tab-wrapper" id="doorman-ai-tabs" aria-label="' . esc_attr__( 'drmn.ai settings', 'drmn-ai' ) . '">';
		echo '<button type="button" class="drmn-nav-toggle" aria-expanded="false" aria-controls="drmn-sections">';
		echo '<span>' . esc_html__( 'Menu', 'drmn-ai' ) . '</span><strong>' . esc_html( self::tabLabel( $tab ) ) . '</strong></button>';
		echo '<div id="drmn-sections">';
		foreach ( self::shortcuts() as $group => $items ) {
			echo '<div class="drmn-nav-group"><h3>' . esc_html( $headings[ $group ] ) . '</h3>';
			foreach ( $items as $id => [ $label, $href ] ) {
				if ( ! $view && in_array( $id, self::TAB_IDS, true ) ) {
					$class = 'nav-tab' . ( $id === $tab ? ' nav-tab-active' : '' );
					echo '<a href="#' . esc_attr( $id ) . '" class="' . esc_attr( $class ) . '" data-tab="' . esc_attr( $id ) . '">';
				} else {
					$class = ( 'overview' === $id ? 'drmn-nav-overview' : 'drmn-' . $id ) . ( $id === $view ? ' nav-tab-active' : '' );
					echo '<a href="' . esc_url( $href ) . '" class="' . esc_attr( $class ) . '"' . ( $id === $view ? ' aria-current="page"' : '' ) . '>';
				}
				self::navIcon( $id );
				echo '<span class="drmn-nav-label">' . esc_html( $label ) . '</span>';
				if ( 'inbox' === $id ) {
					$inbox->navigationBadge();
				}
				echo '</a>';
			}
			echo '</div>';
		}
		echo '</div></nav>';
	}

	private static function navIcon( string $id ): void {
		$path = match ( $id ) {
			'overview'     => 'M5 20v-6m7 6V4m7 16V9',
			'inbox'        => 'M2 13l4-9h12l4 9v7H2zM2 13h6l2 3h4l2-3h6',
			'assistant'    => 'M3.8 16a9 9 0 1 1 4.2 4.2L2 22z',
			'voice'        => 'M9 5a3 3 0 0 1 6 0v7a3 3 0 0 1-6 0zM5 10v2a7 7 0 0 0 14 0v-2m-7 9v3',
			'requests'     => 'M12 8V4H8M4 8h16v12H4zM1 14h3m16 0h3M9 13v2m6-2v2',
			'rules'        => 'M3 6l2 2 4-4M3 16l2 2 4-4M13 6h8m-8 6h8m-8 6h8',
			'integrations' => 'M2 5h6v5H2zM3 5V2m4 3V2m-2 8v7a3.5 3.5 0 0 0 7 0V7a3.5 3.5 0 0 1 7 0v7m-3 0h6v5h-6zm1 5v3m4-3v3',
			'knowledge'    => 'M12 6Q8 3 2 4v15q6-1 10 2 4-3 10-2V4q-6-1-10 2v15',
			'chat'         => 'M5 5h14v14H5zM9 9h6v6H9zM9 2v3m6-3v3M9 19v3m6-3v3M2 9h3m-3 6h3m14-6h3m-3 6h3',
			'alerts'       => 'M2 5h5m4 0h11M2 12h12m4 0h4M2 19h5m4 0h11M8 3v4m8 3v4m-8 3v4',
			'compare'      => 'M6 3a3 3 0 1 1 0 6 3 3 0 1 1 0-6M6 9v8a2 2 0 0 0 2 2h3m-3-3 3 3-3 3M18 21a3 3 0 1 1 0-6 3 3 0 1 1 0 6M18 15V7a2 2 0 0 0-2-2h-3m3 3-3-3 3-3',
			'playground'   => 'M6 3l15 9-15 9z',
			'shopper'      => 'M17 10a7 7 0 1 1-14 0 7 7 0 1 1 14 0zm-2 5 6 6',
			'privacy'      => 'M12 2q4 3 8 3v7q0 6-8 10-8-4-8-10V5q4 0 8-3zM9 12l2 2 4-4',
			'installation' => 'M6 7l-5 5 5 5M18 7l5 5-5 5M15 3l-6 18',
		};
		echo '<svg aria-hidden="true" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="' . esc_attr( $path ) . '"/></svg>';
	}

	private function settingsForm(): void {
		$p          = $this->plugin;
		$base       = (string) $p->setting( 'base_url' );
		$chat_id    = ProviderCatalog::chatProviderId( $base );
		$chat_on    = (bool) $p->setting( 'chat_enabled' );
		$voice_on   = (bool) $p->setting( 'voice_enabled' );
		$voice_id   = $p->voiceProvider();
		$think_id   = Voice::thinkProvider( (string) $p->setting( 'deepgram_think_provider' ) );
		$tab        = $this->requestedTab();
		$chat_class = 'doorman-chat' . ( $chat_on ? '' : ' is-off' );
		$voice_class = 'doorman-voice' . ( $voice_on ? '' : ' is-off' ) . ' is-' . $voice_id;
		$name       = Plugin::OPTION;
		echo '<form method="post" action="options.php">';
		settings_fields( self::PAGE );
		echo '<input type="hidden" name="doorman_ai_tab" id="doorman-ai-tab-input" value="' . esc_attr( $tab ) . '">';
		echo '<div class="doorman-ai-panel doorman-ai-panel-assistant" id="doorman-panel-assistant">';
		echo '<h2>' . esc_html( self::tabLabel( 'assistant' ) ) . '</h2>';
		echo '<table class="form-table" role="presentation">';
		$this->text( 'greeting', __( 'First message', 'drmn-ai' ), __( 'The widget shows this message first. Supported voice providers can also speak it at the start of a call.', 'drmn-ai' ) );
		echo '<tr><th scope="row"><label for="fd-color">' . esc_html__( 'Color', 'drmn-ai' ) . '</label></th><td><input id="fd-color" type="color" name="' . esc_attr( $name ) . '[color]" value="' . esc_attr( (string) $p->setting( 'color' ) ) . '"></td></tr>';
		$this->select(
			'widget_position',
			__( 'Widget position', 'drmn-ai' ),
			array(
				'bottom-right'  => __( 'Bottom right', 'drmn-ai' ),
				'bottom-left'   => __( 'Bottom left', 'drmn-ai' ),
				'bottom-center' => __( 'Bottom center', 'drmn-ai' ),
				'middle-right'  => __( 'Middle right', 'drmn-ai' ),
				'middle-left'   => __( 'Middle left', 'drmn-ai' ),
			),
			__( 'Move it away from other chat bubbles, such as WhatsApp or live chat.', 'drmn-ai' )
		);
		$this->checkbox( 'invite_enabled', __( 'Invite', 'drmn-ai' ), __( 'Show a short invite next to the chat button a few seconds after a visitor arrives, once per visit', 'drmn-ai' ) );
		$this->text( 'invite_text', __( 'Invite text', 'drmn-ai' ), __( 'One short line, up to 160 characters. Empty uses "Hi! Questions about your site name? I can help." A tap on it opens the chat.', 'drmn-ai' ) );
		$this->number( 'invite_delay', __( 'Invite delay', 'drmn-ai' ), __( 'Seconds after the page opens, from 0 to 120.', 'drmn-ai' ) );
		$this->checkbox( 'ask_link_text', __( 'Chat links', 'drmn-ai' ), __( 'When a #doorman-chat link has no question of its own, send its text as the visitor\'s first question. To give a link its own question, end it with #doorman-chat= and the question.', 'drmn-ai' ) );
		echo '</table></div>';

		echo '<div class="doorman-ai-panel doorman-ai-panel-rules" id="doorman-panel-rules">';
		echo '<h2>' . esc_html( self::tabLabel( 'rules' ) ) . '</h2>';
		$this->ruleControls();
		echo '<h3>' . esc_html__( 'How to answer', 'drmn-ai' ) . '</h3>';
		echo '<table class="form-table" role="presentation">';
		$this->textarea( 'instructions', __( 'Instructions', 'drmn-ai' ), __( 'Optional. Tone, opening hours, what to recommend, what never to say. The assistant already answers from your pages, posts, and products.', 'drmn-ai' ) );
		$this->textarea( 'unavailable', __( 'When chat can’t answer', 'drmn-ai' ), __( 'Leave blank to use the automatic fallback message.', 'drmn-ai' ), 2 );
		$this->textarea( 'no_person', __( 'When an agent asks for a person', 'drmn-ai' ), __( 'Optional. No live handoff yet, so the assistant says this instead. Add how to reach you and when.', 'drmn-ai' ), 2 );
		echo '</table></div>';

		echo '<div class="doorman-ai-panel doorman-ai-panel-knowledge" id="doorman-panel-knowledge">';
		echo '<h2>' . esc_html( self::tabLabel( 'knowledge' ) ) . '</h2>';
		echo '<h3>' . esc_html__( 'Your doorman', 'drmn-ai' ) . '</h3>';
		echo '<table class="form-table" role="presentation">';
		$this->text( 'assistant_name', __( 'Doorman name', 'drmn-ai' ), __( 'Optional. Shown in the widget and to personal agents.', 'drmn-ai' ) );
		// Mirror the one submitted instructions field so edits survive either path.
		echo '<tr><th scope="row"><label for="drmn-knowledge-instructions">' . esc_html__( 'Instructions', 'drmn-ai' ) . '</label></th><td><textarea id="drmn-knowledge-instructions" data-text-mirror="instructions" class="large-text" rows="4" readonly>' . esc_textarea( (string) $p->setting( 'instructions' ) ) . '</textarea>';
		echo '<p class="description">' . esc_html__( 'Tone, languages and boundaries. Also editable in House rules.', 'drmn-ai' ) . '</p></td></tr>';
		$this->textarea( 'business', __( 'About your business', 'drmn-ai' ), __( 'Optional. What the assistant should know that your pages don\'t say, in plain sentences: your services and what each costs, how long they take, where you work, in person or online, how to book, and common questions. The assistant reads this before your pages and answers from it.', 'drmn-ai' ), 8 );
		$this->select(
			'pages_scope',
			__( 'Pages the assistant reads', 'drmn-ai' ),
			array(
				'all'   => __( 'All published pages', 'drmn-ai' ),
				'menus' => __( 'Only pages in your menus', 'drmn-ai' ),
			),
			__( 'Choose "Only pages in your menus" when the site still has pages nobody visits, such as the demo pages a theme installed. The home page, the blog page, posts, and products are always read. Pages with placeholder text such as "lorem ipsum" and empty pages are always skipped.', 'drmn-ai' )
		);
		$this->textarea( 'skip_pages', __( 'Pages to skip', 'drmn-ai' ), __( 'Optional. One per line: a page or post address on this site, a path such as /pricing-page/, or an id. The assistant never reads or links to these.', 'drmn-ai' ), 3 );
		echo '</table>';
		?>
		<h3><?php esc_html_e( 'Website knowledge', 'drmn-ai' ); ?></h3>
		<p><?php esc_html_e( 'WordPress reads published content directly. Preview the context from saved settings without making an AI request.', 'drmn-ai' ); ?></p>
		<button type="button" class="button" data-inspect><?php esc_html_e( 'Preview website knowledge', 'drmn-ai' ); ?></button>
		<pre class="drmn-context" role="status"></pre>
		<?php
		echo '</div>';

		echo '<div class="doorman-ai-panel doorman-ai-panel-chat" id="doorman-panel-chat">';
		echo '<h2>' . esc_html( self::tabLabel( 'chat' ) ) . '</h2>';
		echo '<p class="description">' . esc_html__( 'Saving a key lets WordPress contact that provider for chat or voice, connection checks, and supported model and voice lists. Status can send a test question and retry hourly during outages. Lists refresh daily. Provider fees may apply.', 'drmn-ai' ) . ' <a href="https://drmn.ai/docs/data" target="_blank" rel="noopener noreferrer">' . esc_html__( 'What data is shared?', 'drmn-ai' ) . '</a></p>';
		$this->listsLine();
		echo '<p><a data-section="compare" href="#compare">' . esc_html__( 'Compare models', 'drmn-ai' ) . '</a> · <a href="#doorman-voice-calls" data-voice-jump>' . esc_html__( 'Voice models', 'drmn-ai' ) . '</a></p>';
		echo '<h3>' . esc_html__( 'Chat & personal agents', 'drmn-ai' ) . '</h3>';
		echo '<div class="' . esc_attr( $chat_class ) . '">';
		echo '<table class="form-table" role="presentation"><tbody>';
		$this->checkbox( 'chat_enabled', __( 'Enable chat', 'drmn-ai' ), __( 'Show the chat assistant to visitors', 'drmn-ai' ) );
		echo '</tbody><tbody class="doorman-chat-config">';
		echo '<tr><th scope="row"><label for="fd-chat_provider">' . esc_html__( 'Chat provider', 'drmn-ai' ) . '</label></th><td>';
		echo '<select id="fd-chat_provider" name="' . esc_attr( $name ) . '[chat_provider]">';
		foreach ( ProviderCatalog::chatProviders() as $id => $provider ) {
			echo '<option value="' . esc_attr( $id ) . '"' . selected( $chat_id, $id, false ) . '>' . esc_html( $this->chatProviderLabel( $id ) ) . '</option>';
		}
		echo '</select>';
		echo '<p class="description">' . esc_html__( 'Fills the chat model and the API address. xAI defaults to grok-4.7 at https://api.x.ai/v1. OpenAI defaults to gpt-6.2-sol at https://api.openai.com/v1. Google Gemini defaults to gemini-3.8-flash at Google\'s OpenAI-compatible address. Meta Muse defaults to muse-spark-1.3. Anthropic defaults to Claude Haiku 5.5. Custom keeps any OpenAI-compatible address. When changing hosts, supply a key for the new provider.', 'drmn-ai' ) . '</p>';
		echo '</td></tr>';
		$this->chatKey( $chat_id );
		$this->preset(
			'model',
			__( 'Chat model', 'drmn-ai' ),
			ProviderCatalog::chatModels( $chat_id ),
			__( 'The selected provider\'s models: the documented ones first, then any new ones it lists, refreshed daily. Custom keeps any other model id.', 'drmn-ai' )
		);
		echo '</tbody></table>';
		echo '<details id="fd-chat-advanced" class="doorman-advanced doorman-chat-config"' . ( ProviderCatalog::CHAT_CUSTOM === $chat_id ? ' open' : '' ) . '>';
		echo '<summary>' . esc_html__( 'Advanced', 'drmn-ai' ) . '</summary>';
		echo '<table class="form-table" role="presentation">';
		$this->text( 'base_url', __( 'API address', 'drmn-ai' ), __( 'Filled in for xAI, OpenAI, Gemini, Meta Muse and Anthropic Claude. For a custom provider, paste the OpenAI-style base URL. xAI voice needs https://api.x.ai/v1. HTTPS only. An empty address is saved as the xAI default.', 'drmn-ai' ) );
		echo '</table></details></div>';

		echo '</div>';

		echo '<div class="doorman-ai-panel doorman-ai-panel-voice" id="doorman-panel-voice">';
		echo '<h2 id="doorman-voice-calls" tabindex="-1">' . esc_html( self::tabLabel( 'voice' ) ) . '</h2>';
		echo '<p><a data-section="play-voice" href="#play-voice">' . esc_html__( 'Test voice', 'drmn-ai' ) . '</a> · <a data-section="alerts" href="#alerts">' . esc_html__( 'Usage & limits', 'drmn-ai' ) . '</a></p>';
		echo '<p><a data-section="play-voice" href="#play-voice">' . esc_html__( 'Test voice in Playground', 'drmn-ai' ) . '</a></p>';
		echo '<div class="' . esc_attr( $voice_class ) . '">';
		echo '<table class="form-table" role="presentation"><tbody>';
		$this->checkbox( 'voice_enabled', __( 'Enable voice', 'drmn-ai' ), __( 'Let visitors talk to the assistant', 'drmn-ai' ) );
		echo '</tbody><tbody class="doorman-voice-config">';
		$this->select(
			'voice_provider',
			__( 'Voice provider', 'drmn-ai' ),
			Integrations::voiceProviders(),
			__( 'xAI, OpenAI and Gemini voice models hear and speak in one model, and visitors can type during a call. xAI uses the API key and address from Text Chat. OpenAI and Gemini use the Text Chat key when chat is on the same provider, or a key of their own. Deepgram and Vapi use their own key. A Vapi call answers from the site overview and instructions, with no live search or actions. Chat stays on the provider above either way, and a call picks up what was typed before it.', 'drmn-ai' )
		);
		$xai_base_ok = ProviderCatalog::CHAT_XAI === ProviderCatalog::chatProviderId( $base );
		echo '<tr' . ' data-voice-for="' . esc_attr( 'xai' ) . '"' . '><th scope="row">' . esc_html__( 'xAI voice', 'drmn-ai' ) . '</th><td>';
		echo '<p class="description">' . esc_html__( 'Uses the xAI API key and address saved in Models.', 'drmn-ai' ) . '</p>';
		echo '<p id="fd-xai-base-warning" class="doorman-xai-warning"' . ( $xai_base_ok ? ' hidden' : '' ) . '>' . esc_html__( 'xAI voice calls need the Text Chat API address to be https://api.x.ai/v1. The address in Models is different, so voice will not connect until Text Chat points at xAI.', 'drmn-ai' ) . '</p>';
		echo '</td></tr>';
		$this->preset(
			'voice_name',
			__( 'Voice', 'drmn-ai' ),
			ProviderCatalog::xaiVoices(),
			__( 'xAI\'s voices, refreshed daily. eve is the default. Play reads a short sentence in the chosen voice with your xAI key.', 'drmn-ai' ),
			'xai',
			'xai'
		);
		$this->preset(
			'voice_model',
			__( 'Voice model', 'drmn-ai' ),
			ProviderCatalog::xaiVoiceModels(),
			__( 'grok-voice-latest is the default and tracks the current voice model. New voice models xAI lists show up here.', 'drmn-ai' ),
			'xai'
		);
		foreach ( array( Voice::PROVIDER_OPENAI, Voice::PROVIDER_GEMINI ) as $voice_provider ) {
			$this->voiceKeyRow( $voice_provider, $chat_id );
			$this->preset(
				$voice_provider . '_voice_name',
				__( 'Voice', 'drmn-ai' ),
				Voice::PROVIDER_OPENAI === $voice_provider ? ProviderCatalog::openaiVoices() : ProviderCatalog::geminiVoices(),
				Voice::PROVIDER_OPENAI === $voice_provider ? __( 'Documented OpenAI Realtime voices. marin is the default. OpenAI publishes no voice list, so this one comes with the plugin. Play reads a short sentence in the chosen voice via OpenAI Realtime without using your microphone.', 'drmn-ai' ) : __( 'Gemini\'s 30 prebuilt voices, and any new ones Gemini lists, refreshed daily. Kore is the default. Play reads a short sentence in the chosen voice with your Gemini key. Any other voice name can be entered as Custom.', 'drmn-ai' ),
				$voice_provider,
				$voice_provider
			);
			$this->preset(
				$voice_provider . '_voice_model',
				__( 'Voice model', 'drmn-ai' ),
				Voice::PROVIDER_OPENAI === $voice_provider ? ProviderCatalog::openaiVoiceModels() : ProviderCatalog::geminiVoiceModels(),
				Voice::PROVIDER_OPENAI === $voice_provider ? __( 'gpt-realtime-2.1 is the default. New Realtime models OpenAI lists show up here. The call connects over WebRTC.', 'drmn-ai' ) : __( 'gemini-3.8-live is the default. New Live models Gemini lists show up here. Gemini ends a call after 15 minutes at most.', 'drmn-ai' ),
				$voice_provider
			);
		}
		$this->voiceKeyRow( Voice::PROVIDER_VAPI, $chat_id );
		$this->select(
			'vapi_voice_model',
			__( 'Voice model', 'drmn-ai' ),
			array_combine( array_keys( Voice::VAPI_MODELS ), array_keys( Voice::VAPI_MODELS ) ),
			__( 'The language model that answers during a Vapi call. gpt-5.4-mini is the default. Vapi retires gpt-4.1-mini and gpt-4o-mini on January 14, 2027, and calls then use gpt-5.4-mini. Provider fees apply.', 'drmn-ai' ),
			'vapi'
		);
		$this->select(
			'vapi_voice_name',
			__( 'Voice', 'drmn-ai' ),
			array_combine( Voice::VAPI_VOICES, Voice::VAPI_VOICES ),
			__( 'Vapi\'s voices. Clara is the default. Play is not available for Vapi.', 'drmn-ai' ),
			'vapi'
		);
		$this->deepgramKey();
		$this->preset(
			'deepgram_listen_model',
			__( 'Speech model', 'drmn-ai' ),
			ProviderCatalog::listenModels(),
			__( 'Deepgram speech-to-text, refreshed daily. nova-3 is the default. flux-general-en uses the v2 API.', 'drmn-ai' ),
			'deepgram'
		);
		$this->select(
			'deepgram_think_provider',
			__( 'Think provider', 'drmn-ai' ),
			array(
				'open_ai'   => __( 'OpenAI (Deepgram-managed)', 'drmn-ai' ),
				'anthropic' => __( 'Anthropic (Deepgram-managed)', 'drmn-ai' ),
				'google'    => __( 'Google (Deepgram-managed)', 'drmn-ai' ),
				'groq'      => __( 'Groq (Deepgram-managed)', 'drmn-ai' ),
				'nvidia'    => __( 'NVIDIA (Deepgram-managed)', 'drmn-ai' ),
				'deepgram'  => __( 'Deepgram', 'drmn-ai' ),
			),
			__( 'Who answers during the call. Changing this selects that provider\'s recommended model. Managed providers are billed to your Deepgram account.', 'drmn-ai' ),
			'deepgram'
		);
		$this->preset(
			'deepgram_think_model',
			__( 'Think model', 'drmn-ai' ),
			ProviderCatalog::thinkModels( $think_id ),
			__( 'Models Deepgram manages for the think provider, refreshed daily. The default for OpenAI is gpt-6-luna. Custom keeps any other model id. Deepgram\'s think-fast model requires the Model Improvement Program.', 'drmn-ai' ),
			'deepgram'
		);
		$this->preset(
			'deepgram_speak_model',
			__( 'Speak voice', 'drmn-ai' ),
			ProviderCatalog::speakVoices(),
			__( 'Aura-2 voices, then Deepgram\'s English Flux voices, and any new ones Deepgram lists, refreshed daily. aura-2-thalia-en is the default. The featured American Flux voices come first after Aura-2: Jordan, Cole and Cliff (male), then Sienna, Jess, Heather and Hannah (female). A Flux voice uses the v2 API. Play plays a sample of the chosen voice. Any other Deepgram voice id can be entered as Custom.', 'drmn-ai' ),
			'deepgram',
			'deepgram'
		);
		$this->select(
			'deepgram_region',
			__( 'Voice region', 'drmn-ai' ),
			array(
				''   => __( 'Global', 'drmn-ai' ),
				'us' => __( 'United States', 'drmn-ai' ),
				'eu' => __( 'European Union', 'drmn-ai' ),
				'au' => __( 'Australia', 'drmn-ai' ),
				'in' => __( 'India', 'drmn-ai' ),
			),
			__( 'Where the voice call is processed. Global is wss://agent.deepgram.com.', 'drmn-ai' ),
			'deepgram'
		);
		echo '</tbody></table>';
		echo '<details id="fd-deepgram-advanced" class="doorman-advanced doorman-voice-config doorman-voice-only doorman-voice-only-deepgram"' . ( '' !== trim( (string) $p->setting( 'deepgram_think_endpoint' ) ) ? ' open' : '' ) . '>';
		echo '<summary>' . esc_html__( 'Advanced', 'drmn-ai' ) . '</summary>';
		echo '<table class="form-table" role="presentation">';
		$this->text( 'deepgram_think_endpoint', __( 'Custom model address', 'drmn-ai' ), __( 'Optional. Leave empty to use the managed model above. If you paste an address, Deepgram calls it without your chat API key. Use a managed model when the address needs that key. A Deepgram think provider ignores this address.', 'drmn-ai' ) );
		echo '</table></details></div></div>';

		echo '<div class="doorman-ai-panel doorman-ai-panel-requests" id="doorman-panel-requests">';
		echo '<h2>' . esc_html( self::tabLabel( 'requests' ) ) . '</h2>';
		echo '<h3>' . esc_html__( 'Requests from visitors', 'drmn-ai' ) . '</h3>';
		echo '<table class="form-table" role="presentation">';
		$this->text( 'booking_url', __( 'Booking calendar', 'drmn-ai' ), __( 'Optional. The https address of your booking page, such as a Google Calendar appointment schedule, Calendly, or Cal.com. When a visitor wants to book, the assistant shows a button that opens it, and they pick an open time there. The assistant never books or holds a time itself.', 'drmn-ai' ) );
		$this->text( 'booking_label', __( 'Booking button', 'drmn-ai' ), __( 'Optional. The button\'s words. Leave empty for "Pick a time".', 'drmn-ai' ) );
		$this->checkbox( 'requests_enabled', __( 'Take requests', 'drmn-ai' ), __( 'In the chat, the assistant can take a visitor\'s request, such as a question for you or a time your calendar doesn\'t show, and email it to you. It opens a short form in the chat, filled in with what the visitor already said, and the visitor checks it and taps Send. It never books or promises anything.', 'drmn-ai' ) );
		/* translators: %s: the site's admin email address */
		$this->text( 'requests_email', __( 'Send requests to', 'drmn-ai' ), sprintf( __( 'Optional. Leave empty to use the admin email, %s. Choose Inbox to follow up on requests, including any that could not be emailed. Use Data & privacy for export and deletion.', 'drmn-ai' ), (string) get_option( 'admin_email' ) ) );
		$this->textarea( 'requests_ask', __( 'What to ask for', 'drmn-ai' ), __( 'Optional. Besides a name and an email or phone, which the form always asks for. For example: what the consultation is for, in person or online, and preferred days and times. The assistant fills these in from the chat, and the form\'s "What it\'s about" box shows this as a hint.', 'drmn-ai' ), 2 );
		echo '</table>';
		echo '<h3>' . esc_html__( 'For personal AI agents', 'drmn-ai' ) . '</h3>';
		echo '<table class="form-table" role="presentation">';
		$this->checkbox( 'agents_enabled', __( 'Personal Agent Protocol', 'drmn-ai' ), __( 'Let people\'s AI agents find this site and ask its assistant questions', 'drmn-ai' ) );
		$this->checkbox( 'signin_enabled', __( 'Account sign-in', 'drmn-ai' ), \DoormanAi\WordPress\WpAccounts::shop()
			? __( 'Let visitors connect their AI agent to their account, so the assistant can look up their own orders. Read-only: agents can\'t change or place orders.', 'drmn-ai' )
			: __( 'Let visitors connect their AI agent to their account, so the assistant can answer questions about it. Read-only.', 'drmn-ai' ) );
		$this->textarea( 'description', __( 'What the assistant can help with', 'drmn-ai' ), __( 'Optional. Personal agents read this to decide whether to ask. Published in poppy.json.', 'drmn-ai' ), 2 );
		echo '<tr><th>' . esc_html__( 'Handoff', 'drmn-ai' ) . '</th><td><a data-section="rules" href="#rules">' . esc_html__( 'Edit the reply when an agent asks for a person', 'drmn-ai' ) . '</a></td></tr>';
		$this->textarea( 'blocked_agents', __( 'Blocked agents', 'drmn-ai' ), __( 'One host per line, such as agent.example, with a port when it is not 443, such as agent.example:8443. Requests from these personal agents are refused.', 'drmn-ai' ), 2 );
		echo '</table>';
		echo '</div>';
		echo '<div class="doorman-ai-panel doorman-ai-panel-integrations" id="doorman-panel-integrations">';
		Integrations::panel( $p );
		$this->capabilities();
		echo '</div>';

		echo '<div class="doorman-ai-panel doorman-ai-panel-alerts" id="doorman-panel-alerts">';
		echo '<h2>' . esc_html( self::tabLabel( 'alerts' ) ) . '</h2>';
		$this->usageSummary();
		?>
		<div class="drmn-card-title">
			<h3><?php esc_html_e( 'Provider usage', 'drmn-ai' ); ?></h3>
			<label class="hide-if-no-js">
				<span class="screen-reader-text"><?php esc_html_e( 'Usage period', 'drmn-ai' ); ?></span>
				<select id="drmn-period">
					<option value="1"><?php esc_html_e( 'Today', 'drmn-ai' ); ?></option>
					<option value="7" selected><?php esc_html_e( 'Last 7 days', 'drmn-ai' ); ?></option>
					<option value="30"><?php esc_html_e( 'Last 30 days', 'drmn-ai' ); ?></option>
				</select>
			</label>
		</div>
		<div aria-live="polite">
			<?php foreach ( array( 1, 7, 30 ) as $period ) : ?>
				<div class="drmn-choices" data-days="<?php echo esc_attr( $period ); ?>" <?php echo 7 === $period ? '' : 'hidden'; ?>>
					<?php
					$totals = Usage::total( $period );
					foreach ( array(
						'requests' => __( 'Provider requests', 'drmn-ai' ),
						'prompt' => __( 'Input tokens', 'drmn-ai' ),
						'reply' => __( 'Output tokens', 'drmn-ai' ),
						'cached' => __( 'Cached input tokens', 'drmn-ai' ),
					) as $key => $title ) {
						echo '<div>' . esc_html( $title ) . '<strong>' . esc_html( number_format_i18n( $totals[ $key ] ) ) . '</strong></div>';
					}
					?>
				</div>
			<?php endforeach; ?>
		</div>
		<p class="description"><?php esc_html_e( 'Based on usage reported by your chat provider. Check provider invoices for actual costs.', 'drmn-ai' ); ?></p>
		<?php
		echo '<h3>' . esc_html__( 'Alerts', 'drmn-ai' ) . '</h3>';
		echo '<table class="form-table" role="presentation">';
		$this->checkbox( 'alerts_enabled', __( 'Email alerts', 'drmn-ai' ), __( 'Email me when an AI provider stops responding and when it recovers. Send at most one reminder per problem every 6 hours. A notice appears in wp-admin while the problem lasts. Find past alerts under Status → Provider alerts.', 'drmn-ai' ) );
		/* translators: %s: the site's admin email address */
		$this->text( 'alerts_email', __( 'Send alerts to', 'drmn-ai' ), sprintf( __( 'Optional. Leave empty to use the admin email, %s.', 'drmn-ai' ), (string) get_option( 'admin_email' ) ) );
		$this->checkbox( 'alerts_all_admins', __( 'All administrators', 'drmn-ai' ), __( 'Also email every administrator of this site', 'drmn-ai' ) );
		echo '</table>';
		echo '<h3>' . esc_html__( 'Spending limits', 'drmn-ai' ) . '</h3>';
		echo '<table class="form-table" role="presentation">';
		$this->number( 'daily_replies', __( 'Replies per day', 'drmn-ai' ), __( 'Chat and agent replies combined. After this, the assistant says it is done for the day.', 'drmn-ai' ) );
		$this->number( 'max_reply_tokens', __( 'Longest reply (tokens)', 'drmn-ai' ), __( 'Caps what one chat or agent reply can cost. About 750 words per 1,000 tokens. 0 means no cap. With xAI, the assistant also reasons at low effort, since reasoning is billed too.', 'drmn-ai' ) );
		$this->number( 'daily_voice', __( 'Voice calls per day', 'drmn-ai' ) );
		$this->number( 'voice_minutes', __( 'Minutes per voice call', 'drmn-ai' ), __( 'The widget ends the call after this long.', 'drmn-ai' ) );
		echo '</table></div>';
		submit_button();
		echo '</form>';

	}

	private function chatProviderLabel( string $id ): string {
		return match ( $id ) {
			ProviderCatalog::CHAT_XAI    => __( 'xAI (Grok)', 'drmn-ai' ),
			ProviderCatalog::CHAT_OPENAI => __( 'OpenAI', 'drmn-ai' ),
			ProviderCatalog::CHAT_ANTHROPIC => __( 'Anthropic Claude', 'drmn-ai' ),
			ProviderCatalog::CHAT_META   => __( 'Meta Muse', 'drmn-ai' ),
			ProviderCatalog::CHAT_GEMINI => __( 'Google Gemini', 'drmn-ai' ),
			ProviderCatalog::CHAT_CUSTOM => __( 'Custom OpenAI-compatible', 'drmn-ai' ),
			default                      => $id,
		};
	}

	/**
	 * Picks the open tab before the panels show, so the page doesn't flash every panel first.
	 * Printed in the page head by enqueue(); the CSS that hides the other panels is assets/admin.css.
	 */
	private function tabBootScript(): string {
		$ids = wp_json_encode( self::TAB_IDS );
		if ( ! is_string( $ids ) ) {
			$ids = '["assistant"]';
		}
		return 'document.documentElement.classList.add("doorman-ai-js");'
			. '(function(){var tabs=' . $ids . ';var hash=(location.hash||"").replace(/^#/,"");var query=new URLSearchParams(location.search).get("tab")||"";if(hash==="doorman-voice-calls")hash="voice";if(hash==="doorman-connected")hash="overview";var pick=tabs.indexOf(hash)!==-1?hash:(tabs.indexOf(query)!==-1?query:"overview");document.documentElement.setAttribute("data-doorman-tab",pick);})();';
	}

	/** When the model and voice lists were last refreshed, with a link to refresh them now. */
	private function listsLine(): void {
		$url = wp_nonce_url( admin_url( 'admin-post.php?action=' . ProviderLists::REFRESH ), ProviderLists::REFRESH );
		echo '<p class="description doorman-lists">' . esc_html( $this->plugin->lists()->summary() );
		if ( array() !== $this->plugin->lists()->keys() ) {
			echo ' <a href="' . esc_url( $url ) . '">' . esc_html__( 'Refresh now', 'drmn-ai' ) . '</a>';
		}
		echo '</p>';
		if ( isset( $_GET['lists'] ) && 'refreshed' === $_GET['lists'] ) { // phpcs:ignore WordPress.Security.NonceVerification
			echo '<div class="notice notice-success inline"><p>' . esc_html__( 'Model and voice lists refreshed.', 'drmn-ai' ) . '</p></div>';
		}
	}

	/** @param array<string,string> $options */
	private function preset( string $key, string $label, array $options, string $help = '', string $provider = '', string $preview = '' ): void {
		$current = (string) $this->plugin->setting( $key );
		$match   = ProviderCatalog::match( $current, $options );
		$name    = Plugin::OPTION;
		$class   = 'doorman-preset' . ( ProviderCatalog::CUSTOM === $match['choice'] ? ' is-custom' : '' );
		echo '<tr class="' . esc_attr( $class ) . '"' . ( '' !== $provider ? ' data-voice-for="' . esc_attr( $provider ) . '"' : '' ) . '>';
		echo '<th scope="row"><label for="fd-' . esc_attr( $key ) . '-choice">' . esc_html( $label ) . '</label></th><td>';
		echo '<select id="fd-' . esc_attr( $key ) . '-choice" name="' . esc_attr( $name . '[' . $key . '_choice]' ) . '">';
		foreach ( $options as $value => $text ) {
			$value = (string) $value;
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $match['choice'], $value, false ) . '>' . esc_html( $text ) . '</option>';
		}
		echo '<option value="' . esc_attr( ProviderCatalog::CUSTOM ) . '"' . selected( $match['choice'], ProviderCatalog::CUSTOM, false ) . '>' . esc_html__( 'Custom…', 'drmn-ai' ) . '</option>';
		echo '</select>';
		echo '<input type="hidden" class="doorman-preset-value" name="' . esc_attr( $name . '[' . $key . ']' ) . '" value="' . esc_attr( $current ) . '">';
		echo '<input id="fd-' . esc_attr( $key ) . '-custom" type="text" class="regular-text doorman-custom" autocomplete="off" name="' . esc_attr( $name . '[' . $key . '_custom]' ) . '" value="' . esc_attr( $match['custom'] ) . '" placeholder="' . esc_attr__( 'Custom value', 'drmn-ai' ) . '">';
		if ( '' !== $preview ) {
			echo ' <button type="button" class="button doorman-play" data-provider="' . esc_attr( $preview ) . '" aria-describedby="fd-' . esc_attr( $key ) . '-play-status">' . esc_html__( 'Play', 'drmn-ai' ) . '</button>';
			echo ' <span class="doorman-play-status" id="fd-' . esc_attr( $key ) . '-play-status" role="status" aria-live="polite"></span>';
		}
		if ( '' !== $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}

	private function chatKey( string $provider ): void {
		$p    = $this->plugin;
		$name = Plugin::OPTION;
		$key  = (string) $p->setting( 'api_key' );
		$copy = $this->keyCopy( $provider );
		$chat = ProviderCatalog::chatProviders()[ $provider ] ?? ProviderCatalog::chatProviders()[ ProviderCatalog::CHAT_XAI ];
		echo '<tr class="doorman-chat-config"><th scope="row"><label for="fd-key">' . esc_html__( 'API key', 'drmn-ai' ) . '</label></th><td>';
		if ( null !== Plugin::apiKeyConstant() ) {
			/* translators: %s: constant name */
			echo '<p>' . esc_html( sprintf( __( 'Set in wp-config.php with %s.', 'drmn-ai' ), Plugin::apiKeyConstant() ) ) . '</p>';
			echo '<label><input type="checkbox" name="' . esc_attr( $name ) . '[confirm_key_host]" value="1"> ' . esc_html__( 'When the chat API host changes, I confirm the wp-config.php key belongs to the new host. Any key saved on this screen is then cleared, so it can never reach the new host.', 'drmn-ai' ) . '</label>';
		} else {
			echo '<input id="fd-key" type="password" class="regular-text" autocomplete="off" name="' . esc_attr( $name ) . '[api_key]" value="' . esc_attr( '' !== $key ? str_repeat( '•', 12 ) . substr( $key, -4 ) : '' ) . '">';
			echo '<p class="description" id="fd-key-note"><span id="fd-key-before">' . esc_html( $copy['before'] ) . '</span>';
			echo '<a id="fd-key-console" href="' . esc_url( '' !== $chat['console'] ? $chat['console'] : 'https://console.x.ai/' ) . '" target="_blank"' . ( '' === $chat['console'] ? ' hidden' : '' ) . '>' . esc_html( $chat['console_label'] ) . '</a>';
			echo '<span id="fd-key-after">' . esc_html( $copy['after'] ) . '</span> ';
			echo '<span id="fd-key-stored">' . esc_html__( 'It is stored in this site\'s database.', 'drmn-ai' ) . '</span></p>';
			if ( '' !== $key ) {
				echo '<label><input type="checkbox" name="' . esc_attr( $name ) . '[forget_key]" value="1"> ' . esc_html__( 'Remove the saved key', 'drmn-ai' ) . '</label>';
			}
		}
		echo '</td></tr>';
	}

	// ---------------------------------------------------------------- page

	private function usageSummary(): void {
		$limits = $this->plugin->limits();
		$day = gmdate( 'Ymd' );
		?>
		<div class="drmn-meters">
		<?php foreach ( array( 'replies' => __( 'Replies', 'drmn-ai' ), 'voice' => __( 'Voice sessions', 'drmn-ai' ) ) as $type => $label ) :
			$used = $limits->used( $type . '_' . $day );
			$limit = (int) $this->plugin->setting( 'daily_' . $type );
			?>
			<label><span><?php echo esc_html( $label ); ?></span><strong><?php echo esc_html( number_format_i18n( $used ) . ' / ' . number_format_i18n( $limit ) ); ?></strong>
			<progress max="<?php echo esc_attr( max( 1, $limit ) ); ?>" value="<?php echo esc_attr( min( $used, $limit ) ); ?>"></progress></label>
		<?php endforeach; ?>
		</div>
		<p class="description"><?php esc_html_e( 'Daily counters reset at midnight UTC.', 'drmn-ai' ); ?></p>
		<?php
	}

	private function ruleControls(): void {
		echo '<div class="drmn-choices">';
		foreach ( array(
			'chat_enabled' => __( 'Answer visitor questions', 'drmn-ai' ),
			'voice_enabled' => __( 'Talk by voice', 'drmn-ai' ),
			'agents_enabled' => __( 'Reply to personal agents', 'drmn-ai' ),
			'requests_enabled' => __( 'Take visitor requests', 'drmn-ai' ),
		) as $id => $title ) {
			// Disabled until admin.js links it to the named control, so a no-JS save never ignores a change.
			echo '<label><input type="checkbox" data-sync="' . esc_attr( $id ) . '" ' . checked( $this->plugin->setting( $id ), 1, false ) . ' disabled> ' . esc_html( $title ) . '</label>';
		}
		echo '</div><p><a data-section="playground" href="#playground">' . esc_html__( 'Test a reply in Playground', 'drmn-ai' ) . '</a></p>';
	}

	public function page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$view = $this->requestedView();
		if ( ! $view ) {
			$this->plugin->lists()->maybeRefreshSoon();
		}
		?>
		<div class="wrap doorman-ai-settings">
			<div class="drmn-heading">
				<h1 id="drmn-settings" tabindex="-1"><img src="<?php echo esc_url( plugins_url( 'assets/drmn.svg', DOORMAN_AI_FILE ) ); ?>" alt="" width="38" height="38"><span>drmn<em>.ai</em></span></h1>
			</div>
			<hr class="wp-header-end">
			<div class="drmn-editor">
				<?php $this->settingsNav(); ?>
				<div class="drmn-content">
					<?php if ( $view ) : ?>
						<section class="drmn-card drmn-records">
							<?php
							if ( 'inbox' === $view ) {
								( new Inbox( $this->plugin ) )->page();
							} else {
								( new Privacy( $this->plugin ) )->page();
							}
							?>
						</section>
					<?php else : ?>
						<?php require __DIR__ . '/overview-panel.php'; ?>
						<?php $this->settingsForm(); ?>
						<?php require __DIR__ . '/playground-panel.php'; ?>
					<?php endif; ?>
				</div>
			</div>
			<?php
			if ( ! $view ) {
				foreach ( $this->plugin->capabilities()->all() as $capability ) {
					$capability->adminAfter();
				}
			}
			?>
		</div>
		<?php
	}

	/** Keep failures visible even when the full checklist is collapsed. */
	private function statusPanel(): void {
		$checks = $this->status();
		$failed = array_filter( $checks, static fn( $row ) => ! $row[0] );
		$used   = $this->plugin->limits()->used( 'replies_' . gmdate( 'Ymd' ) );
		$limit  = (int) $this->plugin->setting( 'daily_replies' );
		?>
		<section class="drmn-health" aria-labelledby="drmn-status-heading">
			<div class="drmn-card-title">
				<h2 id="drmn-status-heading"><?php esc_html_e( 'Status', 'drmn-ai' ); ?></h2>
				<?php if ( $failed ) : ?>
					<span class="drmn-badge is-warning"><span class="dashicons dashicons-warning" aria-hidden="true"></span><?php esc_html_e( 'Needs attention', 'drmn-ai' ); ?></span>
				<?php else : ?>
					<span class="drmn-badge"><span class="dashicons dashicons-yes-alt" aria-hidden="true"></span><?php esc_html_e( 'All checks passed', 'drmn-ai' ); ?></span>
				<?php endif; ?>
			</div>
			<?php if ( $failed ) : ?>
				<p class="drmn-issues"><?php echo esc_html( implode( ' · ', array_column( $failed, 1 ) ) ); ?></p>
			<?php endif; ?>
			<p><?php
				/* translators: 1: replies used, 2: daily limit */
				echo esc_html( sprintf( __( '%1$s of %2$s replies used today.', 'drmn-ai' ), number_format_i18n( $used ), number_format_i18n( $limit ) ) );
			?></p>
			<details>
				<summary><?php esc_html_e( 'Checks and usage', 'drmn-ai' ); ?></summary>
				<table class="widefat striped drmn-status">
					<tbody>
					<?php foreach ( array_merge( $checks, array( $this->usageRow() ) ) as $row ) : ?>
						<tr>
							<th scope="row">
								<span class="dashicons <?php echo $row[0] ? 'dashicons-yes-alt' : 'dashicons-warning'; ?>" aria-hidden="true"></span>
								<?php if ( ! $row[0] ) : ?><span class="screen-reader-text"><?php esc_html_e( 'Needs attention', 'drmn-ai' ); ?></span><?php endif; ?>
								<?php echo esc_html( $row[1] ); ?>
							</th>
							<td><?php echo wp_kses( $row[2], array( 'a' => array( 'href' => array(), 'target' => array() ), 'code' => array() ) ); ?></td>
						</tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			</details>
			<?php $this->alerts(); ?>
		</section>
		<?php
	}

	/** @return array<int,array{0:bool,1:string,2:string}> */
	private function status(): array {
		$p    = $this->plugin;
		$rows = array();

		$https  = 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME );
		$rows[] = array( $https, 'HTTPS', $https ? __( 'Your site address uses HTTPS.', 'drmn-ai' ) : __( 'Personal agents and voice need HTTPS. Change your site address to https:// in Settings → General.', 'drmn-ai' ) );

		$pretty = '' !== (string) get_option( 'permalink_structure' );
		$rows[] = array( $pretty, __( 'Permalinks', 'drmn-ai' ), $pretty ? __( 'Pretty permalinks are on.', 'drmn-ai' ) : __( 'Choose any structure other than "Plain" in Settings → Permalinks.', 'drmn-ai' ) );

		if ( $p->setting( 'agents_enabled' ) && ! function_exists( 'openssl_verify' ) ) {
			$rows[] = array( false, 'OpenSSL', __( 'Personal agents sign their requests, and checking those signatures needs PHP\'s OpenSSL extension. Ask your host to turn it on.', 'drmn-ai' ) );
		}
		if ( $p->setting( 'agents_enabled' ) ) {
			$url   = set_url_scheme( home_url( '/.well-known/poppy.json' ), 'https' );
			$root  = 'https://' . $p->domain() . '/.well-known/poppy.json';
			$link  = '<a href="' . esc_url( $root ) . '" target="_blank"><code>' . esc_html( $root ) . '</code></a>';
			$found = false;
			if ( $p->agentsReady() ) {
				$response = wp_remote_get( $root, array( 'timeout' => 5 ) );
				$document = is_wp_error( $response ) ? null : json_decode( (string) wp_remote_retrieve_body( $response ), true );
				$found    = is_array( $document ) && ( $document['organization']['domain'] ?? '' ) === $p->domain();
			}
			$note = $found
				? __( 'Personal agents can find your site at', 'drmn-ai' ) . ' ' . $link
				: ( $url !== $root
					? __( 'WordPress is installed in a subfolder, so it can\'t serve the file at the top of your domain. Add a rewrite from this address to WordPress:', 'drmn-ai' ) . ' ' . $link
					: __( 'This address did not return the discovery file. If your server handles /.well-known/ itself, send it to WordPress:', 'drmn-ai' ) . ' ' . $link );
			$rows[] = array( $found, __( 'Discovery file', 'drmn-ai' ), $note );
		}

		$key = '' !== (string) $p->setting( 'api_key' );
		if ( ! $key ) {
			$note = __( 'Enter your API key in Models to turn the assistant on.', 'drmn-ai' );
			if ( Voice::PROVIDER_DEEPGRAM === $p->voiceProvider() && '' !== (string) $p->setting( 'deepgram_api_key' ) ) {
				$note = __( 'Enter a chat key in Models. Voice uses the Deepgram key.', 'drmn-ai' );
			}
			$rows[] = array( false, __( 'AI provider', 'drmn-ai' ), $note );
		} else {
			$health = $p->health();
			$check  = get_transient( 'doorman_ai_provider_check' );
			if ( ! is_array( $check ) ) {
				$check = $health->check( 'test' );
			}
			$state = $health->state();
			if ( $state['broken'] ) {
				$check = array(
					false,
					/* translators: 1: time since, 2: what went wrong, 3: what to do */
					sprintf( __( 'Not answering visitors since %1$s ago. %2$s %3$s', 'drmn-ai' ), human_time_diff( $state['since'] ), ProviderHealth::describe( $state['kind'], $state['status'], $state['channel'], $state['host'] ), ProviderHealth::todo( $state['kind'], (string) $p->setting( 'model' ), $state['host'] ) ),
				);
			}
			$rows[] = array( (bool) $check[0], __( 'AI provider', 'drmn-ai' ), esc_html( (string) $check[1] ) );
		}

		if ( $p->setting( 'voice_enabled' ) && Voice::PROVIDER_DEEPGRAM === $p->voiceProvider() ) {
			$rows[] = $this->deepgramVoiceRow();
		} elseif ( $p->setting( 'voice_enabled' ) && in_array( $p->voiceProvider(), array( Voice::PROVIDER_OPENAI, Voice::PROVIDER_GEMINI ), true ) && ! $p->voiceReady() ) {
			$rows[] = array(
				false,
				__( 'Voice', 'drmn-ai' ),
				Voice::PROVIDER_OPENAI === $p->voiceProvider()
					? __( 'OpenAI voice needs an OpenAI key: paste one under Voice, or put Text Chat on OpenAI. Otherwise turn voice off.', 'drmn-ai' )
					: __( 'Gemini voice needs a Gemini key: paste one under Voice, or put Text Chat on Google Gemini. Otherwise turn voice off.', 'drmn-ai' ),
			);
		} elseif ( $p->setting( 'voice_enabled' ) && $key && ! $p->voiceReady() ) {
			$rows[] = array( false, __( 'Voice', 'drmn-ai' ), __( 'xAI voice works only when Text Chat is on xAI at https://api.x.ai/v1. Choose OpenAI, Gemini or Deepgram as the voice provider, or turn voice off.', 'drmn-ai' ) );
		}
		$rows[] = $this->tablesRow();

		return $rows;
	}

	/**
	 * How many prompt tokens the AI provider read from its cache over the last 7 days. Cached tokens
	 * are billed at a lower rate, so a higher share means cheaper replies.
	 *
	 * @return array{0:bool,1:string,2:string}
	 */
	private function usageRow(): array {
		$label = __( 'Prompt cache', 'drmn-ai' );
		$week  = Usage::total( 7 );
		if ( ! $week['requests'] ) {
			return array( true, $label, esc_html__( 'No AI requests counted in the last 7 days. Counting started with version 0.3.7.', 'drmn-ai' ) );
		}
		$share = $week['prompt'] > 0 ? (int) round( 100 * $week['cached'] / $week['prompt'] ) : 0;
		$note  = sprintf(
			/* translators: 1: requests, 2: prompt tokens, 3: cached tokens, 4: percent cached, 5: reply tokens */
			_n(
				'Last 7 days: %1$s request, %2$s prompt tokens, of which %3$s (%4$d%%) came from the provider\'s cache and are billed at its lower cached rate. %5$s reply tokens.',
				'Last 7 days: %1$s requests, %2$s prompt tokens, of which %3$s (%4$d%%) came from the provider\'s cache and are billed at its lower cached rate. %5$s reply tokens.',
				$week['requests'],
				'drmn-ai'
			),
			number_format_i18n( $week['requests'] ),
			number_format_i18n( $week['prompt'] ),
			number_format_i18n( $week['cached'] ),
			$share,
			number_format_i18n( $week['reply'] )
		);
		if ( $week['reasoning'] ) {
			/* translators: %s: reasoning tokens */
			$note .= ' ' . sprintf( __( 'Reasoning tokens: %s.', 'drmn-ai' ), number_format_i18n( $week['reasoning'] ) );
		}
		return array( true, $label, esc_html( $note ) );
	}

	/** @return array{0:bool,1:string,2:string} */
	private function tablesRow(): array {
		$problems = Tables::problems();
		if ( $problems ) {
			$this->plugin->repairTables(); // Repairs now, while the owner is looking.
			$problems = Tables::problems();
		}
		$label = __( 'Database', 'drmn-ai' );
		if ( $problems ) {
			$names = array();
			foreach ( $problems as $table => $missing ) {
				$names[] = null === $missing ? $table : $table . ' (' . implode( ', ', $missing ) . ')';
			}
			/* translators: %s: table names */
			$note  = sprintf( __( 'These tables are missing or out of date and could not be repaired: %s.', 'drmn-ai' ), implode( '; ', $names ) );
			$error = get_option( Tables::ERROR_OPTION );
			if ( is_array( $error ) && '' !== (string) ( $error['error'] ?? '' ) ) {
				/* translators: %s: the database's own error message */
				$note .= ' ' . sprintf( __( 'The database said: %s', 'drmn-ai' ), trim( (string) strtok( (string) $error['error'], '|' ) ) );
				if ( false !== stripos( (string) $error['error'], 'command denied' ) ) {
					$note .= ' ' . __( 'The database user is not allowed to create or change tables. Give it full rights on this database, then reload this page: on OVH Web Cloud DB, set the user to Admin for this database under Users & grants. On shared hosting, a database over its size quota can also refuse this until space is freed.', 'drmn-ai' );
				}
			} elseif ( ! $this->plugin->lastRepairRan() ) {
				$note .= ' ' . __( 'The repair did not start because another page load was changing the tables. Reload this page in two minutes.', 'drmn-ai' );
			}
			return array( false, $label, esc_html( $note ) );
		}
		$note   = __( 'All tables are in place.', 'drmn-ai' );
		$report = get_option( Tables::REPORT_OPTION );
		if ( is_array( $report ) && isset( $report['time'], $report['notes'] ) && time() - (int) $report['time'] < 30 * DAY_IN_SECONDS ) {
			/* translators: 1: time difference, 2: what was repaired */
			$note .= ' ' . sprintf( __( 'Repaired %1$s ago: %2$s', 'drmn-ai' ), human_time_diff( (int) $report['time'] ), implode( ' ', (array) $report['notes'] ) );
		}
		return array( true, $label, esc_html( $note ) );
	}

	// ---------------------------------------------------------------- capabilities

	private function capabilities(): void {
		$registry = $this->plugin->capabilities();
		if ( ! $registry->all() ) {
			return;
		}
		echo '<h2>' . esc_html__( 'Capabilities', 'drmn-ai' ) . '</h2>';
		echo '<p>' . esc_html__( 'Each capability is its own module. Turn off any you do not want. An add-on plugin can add its own here, using the same interface, without changing drmn.ai.', 'drmn-ai' ) . '</p>';
		$stored = $this->plugin->setting( 'capabilities' );
		$stored = is_array( $stored ) ? $stored : array();
		foreach ( $registry->all() as $capability ) {
			$id  = $capability->id();
			$row = isset( $stored[ $id ] ) && is_array( $stored[ $id ] ) ? $stored[ $id ] : array();
			echo '<h3 style="margin-bottom:0">' . esc_html( $capability->title() ) . '</h3>';
			echo '<p class="description" style="margin-top:2px">' . esc_html( $this->capabilityMeta( $capability ) ) . '</p>';
			echo '<p style="max-width:900px">' . esc_html( $capability->description() ) . '</p>';
			if ( ! $capability->available() && '' !== $capability->requirement() ) {
				echo '<p class="description">' . esc_html( $capability->requirement() ) . '</p>';
			}
			echo '<table class="form-table" role="presentation">';
			$this->capabilityEnabled( $capability );
			if ( $capability->available() ) {
				foreach ( $capability->fields() as $field ) {
					$this->capabilityField( $id, $field, $row );
				}
			}
			echo '</table>';
		}
	}

	private function capabilityMeta( Capability $capability ): string {
		$meta       = $capability->meta();
		$source     = 'addon' === ( $meta['source'] ?? '' ) ? __( 'Add-on', 'drmn-ai' ) : __( 'Bundled', 'drmn-ai' );
		$tier       = (string) ( $meta['tier'] ?? '' );
		$tier_label = match ( $tier ) {
			'core'  => __( 'Core', 'drmn-ai' ),
			'pro'   => __( 'Pro', 'drmn-ai' ),
			default => $tier,
		};
		$bits = array( $source );
		if ( '' !== $tier_label ) {
			$bits[] = $tier_label;
		}
		return implode( ' · ', $bits );
	}

	private function capabilityEnabled( Capability $capability ): void {
		$id   = $capability->id();
		$name = Plugin::OPTION . '[capabilities][' . $id . '][enabled]';
		$on   = $capability->wantsEnabled();
		echo '<tr><th scope="row">' . esc_html__( 'Enabled', 'drmn-ai' ) . '</th><td>';
		if ( ! $capability->available() ) {
			echo '<input type="hidden" name="' . esc_attr( $name ) . '" value="' . esc_attr( $on ? '1' : '0' ) . '">';
			echo '<label><input type="checkbox" disabled ' . checked( $on, true, false ) . '> ' . esc_html__( 'On', 'drmn-ai' ) . '</label>';
		} else {
			echo '<label><input type="checkbox" name="' . esc_attr( $name ) . '" value="1" ' . checked( $on, true, false ) . '> ' . esc_html__( 'On', 'drmn-ai' ) . '</label>';
		}
		echo '</td></tr>';
	}

	/**
	 * @param array{key?:string,type?:string,label?:string,help?:string,placeholder?:string,width?:int,blank_zero?:bool} $field
	 * @param array<string,mixed>                                                                                       $row
	 */
	private function capabilityField( string $id, array $field, array $row ): void {
		$key  = isset( $field['key'] ) ? (string) $field['key'] : '';
		$type = isset( $field['type'] ) ? (string) $field['type'] : 'text';
		if ( 1 !== preg_match( '/^[a-z0-9_]{1,40}$/', $key ) || ! in_array( $type, array( 'text', 'email', 'url', 'number', 'textarea', 'secret' ), true ) ) {
			return;
		}
		$label       = isset( $field['label'] ) ? (string) $field['label'] : $key;
		$help        = isset( $field['help'] ) ? (string) $field['help'] : '';
		$placeholder = isset( $field['placeholder'] ) ? (string) $field['placeholder'] : '';
		$width       = isset( $field['width'] ) ? (int) $field['width'] : 0;
		$name        = Plugin::OPTION . '[capabilities][' . $id . '][' . $key . ']';
		$value       = isset( $row[ $key ] ) && is_scalar( $row[ $key ] ) ? (string) $row[ $key ] : '';
		if ( ! empty( $field['blank_zero'] ) && '0' === $value ) {
			$value = '';
		}
		echo '<tr><th scope="row"><label for="fd-cap-' . esc_attr( $id . '-' . $key ) . '">' . esc_html( $label ) . '</label></th><td>';
		if ( 'textarea' === $type ) {
			echo '<textarea id="fd-cap-' . esc_attr( $id . '-' . $key ) . '" class="large-text" rows="3" name="' . esc_attr( $name ) . '"' . ( '' !== $placeholder ? ' placeholder="' . esc_attr( $placeholder ) . '"' : '' ) . '>' . esc_textarea( $value ) . '</textarea>';
		} elseif ( 'secret' === $type ) {
			// Shown masked, like the API keys. The capability keeps the stored value when the mask comes back.
			$shown = '' !== $value ? str_repeat( '•', 12 ) . mb_substr( $value, -4 ) : '';
			echo '<input id="fd-cap-' . esc_attr( $id . '-' . $key ) . '" type="password" class="regular-text" autocomplete="off" name="' . esc_attr( $name ) . '" value="' . esc_attr( $shown ) . '">';
		} elseif ( 'number' === $type ) {
			$shown = (int) $value > 0 ? (string) (int) $value : '';
			echo '<input id="fd-cap-' . esc_attr( $id . '-' . $key ) . '" type="number" min="0" class="small-text" name="' . esc_attr( $name ) . '" value="' . esc_attr( $shown ) . '">';
		} else {
			$input = 'email' === $type || 'url' === $type ? $type : 'text';
			echo '<input id="fd-cap-' . esc_attr( $id . '-' . $key ) . '" type="' . esc_attr( $input ) . '" class="regular-text" name="' . esc_attr( $name ) . '" value="' . esc_attr( $value ) . '"'
				. ( '' !== $placeholder ? ' placeholder="' . esc_attr( $placeholder ) . '"' : '' )
				. ( $width >= 4 && $width <= 24 ? ' style="width:' . absint( $width ) . 'em"' : '' ) . '>';
		}
		if ( '' !== $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}

	// ---------------------------------------------------------------- fields

	/**
	 * The OpenAI or Gemini key for voice. Not needed when Text Chat is on the same provider:
	 * voice then uses the chat key.
	 */
	private function voiceKeyRow( string $provider, string $chatId ): void {
		// $chatId is the Text Chat provider as saved, for the note that the key isn't needed.
		$p        = $this->plugin;
		$name     = Plugin::OPTION;
		$key      = (string) $p->setting( $provider . '_api_key' );
		$constant = match ( $provider ) {
			Voice::PROVIDER_OPENAI => Voice::OPENAI_KEY_CONSTANT,
			Voice::PROVIDER_VAPI   => Voice::VAPI_KEY_CONSTANT,
			default                => Voice::GEMINI_KEY_CONSTANT,
		};
		$label    = match ( $provider ) {
			Voice::PROVIDER_OPENAI => __( 'OpenAI API key', 'drmn-ai' ),
			Voice::PROVIDER_VAPI   => __( 'Vapi private key', 'drmn-ai' ),
			default                => __( 'Gemini API key', 'drmn-ai' ),
		};
		$console  = match ( $provider ) {
			Voice::PROVIDER_OPENAI => ProviderCatalog::OPENAI_CONSOLE,
			Voice::PROVIDER_VAPI   => 'https://dashboard.vapi.ai/',
			default                => ProviderCatalog::GEMINI_CONSOLE,
		};
		echo '<tr' . ' data-voice-for="' . esc_attr( $provider ) . '"' . '><th scope="row"><label for="fd-' . esc_attr( $provider ) . '-key">' . esc_html( $label ) . '</label></th><td>';
		if ( defined( $constant ) ) {
			/* translators: %s: constant name */
			echo '<p>' . esc_html( sprintf( __( 'Set in wp-config.php with %s.', 'drmn-ai' ), $constant ) ) . '</p>';
		} else {
			echo '<input id="fd-' . esc_attr( $provider ) . '-key" type="password" class="regular-text" autocomplete="off" name="' . esc_attr( $name . '[' . $provider . '_api_key]' ) . '" value="' . esc_attr( '' !== $key ? str_repeat( '•', 12 ) . substr( $key, -4 ) : '' ) . '">';
			if ( $chatId === $provider ) {
				echo '<p class="description">' . esc_html__( 'Not needed now: Text Chat is on the same provider, so voice uses that key.', 'drmn-ai' ) . '</p>';
			}
			/* translators: %s: link to the provider's key page */
			echo '<p class="description">' . wp_kses( sprintf( __( 'A key from %s, for voice calls while chat uses another provider. The server uses it to mint a short-lived token for each call. The key is not sent to the browser. It is stored in this site\'s database.', 'drmn-ai' ), '<a href="' . esc_url( $console ) . '" target="_blank">' . esc_html( (string) wp_parse_url( $console, PHP_URL_HOST ) ) . '</a>' ), array( 'a' => array( 'href' => array(), 'target' => array() ) ) ) . '</p>';
			if ( '' !== $key ) {
				echo '<label><input type="checkbox" name="' . esc_attr( $name . '[forget_' . $provider . '_key]' ) . '" value="1"> ' . esc_html__( 'Remove the saved key', 'drmn-ai' ) . '</label>';
			}
		}
		echo '</td></tr>';
	}

	/** The Deepgram key, masked like the chat key, or a note when wp-config.php defines it. */
	private function deepgramKey(): void {
		$p    = $this->plugin;
		$name = Plugin::OPTION;
		$key  = (string) $p->setting( 'deepgram_api_key' );
		echo '<tr data-voice-for="deepgram"><th scope="row"><label for="fd-deepgram-key">' . esc_html__( 'Deepgram API key', 'drmn-ai' ) . '</label></th><td>';
		if ( null !== Voice::constantName() ) {
			/* translators: %s: constant name */
			echo '<p>' . esc_html( sprintf( __( 'Set in wp-config.php with %s.', 'drmn-ai' ), Voice::KEY_CONSTANT ) ) . '</p>';
		} else {
			echo '<input id="fd-deepgram-key" type="password" class="regular-text" autocomplete="off" name="' . esc_attr( $name ) . '[deepgram_api_key]" value="' . esc_attr( '' !== $key ? str_repeat( '•', 12 ) . substr( $key, -4 ) : '' ) . '">';
			echo '<p class="description">' . wp_kses( __( 'A Deepgram key from <a href="https://console.deepgram.com/" target="_blank">console.deepgram.com</a>. The server uses it to mint a short-lived voice token. The key is not sent to the browser. It is stored in this site\'s database.', 'drmn-ai' ), array( 'a' => array( 'href' => array(), 'target' => array() ) ) ) . '</p>';
			if ( '' !== $key ) {
				echo '<label><input type="checkbox" name="' . esc_attr( $name ) . '[forget_deepgram_key]" value="1"> ' . esc_html__( 'Remove the saved key', 'drmn-ai' ) . '</label>';
			}
		}
		echo '</td></tr>';
	}

	/**
	 * Voice readiness when Deepgram is selected. Mints a token at most once every 10 minutes,
	 * and only reuses a verdict for the key that was tested.
	 *
	 * @return array{0:bool,1:string,2:string}
	 */
	private function deepgramVoiceRow(): array {
		$p     = $this->plugin;
		$label = __( 'Voice', 'drmn-ai' );
		if ( ! $p->voiceReady() ) {
			/* translators: %s: constant name */
			return array( false, $label, esc_html( sprintf( __( 'Paste a Deepgram API key below, or define %s in wp-config.php.', 'drmn-ai' ), Voice::KEY_CONSTANT ) ) );
		}
		$mark  = $p->health()->voiceKeyMark();
		$check = get_transient( 'doorman_ai_voice_check' );
		if ( ! is_array( $check ) || ( $check['key'] ?? '' ) !== $mark ) {
			$p->health()->voiceToken();
			$check = get_transient( 'doorman_ai_voice_check' );
		}
		if ( ! is_array( $check ) || ( $check['key'] ?? '' ) !== $mark || empty( $check['ok'] ) ) {
			$note = is_array( $check ) && ( $check['key'] ?? '' ) === $mark ? (string) ( $check['message'] ?? '' ) : '';
			if ( '' === $note ) {
				$note = __( 'Deepgram did not grant a voice token.', 'drmn-ai' );
			}
			return array( false, $label, esc_html( $note ) );
		}
		$https = 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME );
		if ( ! $https ) {
			return array( false, $label, esc_html__( 'Deepgram accepted the key, but voice needs HTTPS before visitors can use it. Change your site address to https:// in Settings → General.', 'drmn-ai' ) );
		}
		$endpoint = Voice::effectiveEndpoint( (string) $p->setting( 'deepgram_think_provider' ), (string) $p->setting( 'deepgram_think_endpoint' ) );
		if ( '' !== $endpoint ) {
			return array( true, $label, esc_html__( 'Deepgram granted a voice token and the site uses HTTPS. The custom model address is not tested, and Deepgram calls it without your chat API key. Use a managed model when that address needs the key.', 'drmn-ai' ) );
		}
		return array( true, $label, esc_html( (string) $check['message'] ) );
	}

	/** Marks a settings row so the voice-provider script can show it. No-JS leaves every row visible. */

	private function text( string $key, string $label, string $help = '', string $provider = '' ): void {
		printf(
			'<tr%6$s><th scope="row"><label for="fd-%1$s">%2$s</label></th><td><input id="fd-%1$s" type="text" class="regular-text" name="%3$s[%1$s]" value="%4$s">%5$s</td></tr>',
			esc_attr( $key ),
			esc_html( $label ),
			esc_attr( Plugin::OPTION ),
			esc_attr( (string) $this->plugin->setting( $key ) ),
			$help ? '<p class="description">' . esc_html( $help ) . '</p>' : '',
			'' !== $provider ? ' data-voice-for="' . esc_attr( $provider ) . '"' : ''
		);
	}

	/** The latest times the AI provider stopped and started answering. */
	private function alerts(): void {
		$rows = $this->plugin->health()->recent();
		if ( ! $rows ) {
			return;
		}
		// History can outlast a provider change. Only current health can indicate an active outage.
		$state  = $this->plugin->health()->state();
		$latest = $rows[0];
		$date   = strtotime( (string) ( $latest['at'] ?? '' ) );
		$note   = '';
		if ( $state['broken'] ) {
			$note = __( 'Active issue', 'drmn-ai' );
		} elseif ( $date ) {
			$day  = wp_date( get_option( 'date_format' ), $date );
			$note = 'up' === ( $latest['type'] ?? '' )
				/* translators: %s: date when the provider started responding again */
				? sprintf( __( 'Recovered %s', 'drmn-ai' ), $day )
				/* translators: %s: date of the latest provider alert */
				: sprintf( __( 'Last alert %s', 'drmn-ai' ), $day );
		}
		?>
		<details class="drmn-alerts">
			<summary><?php esc_html_e( 'Provider alerts', 'drmn-ai' ); ?> <span><?php echo esc_html( $note ); ?></span></summary>
			<ol tabindex="0" aria-label="<?php esc_attr_e( 'Recent AI provider alerts', 'drmn-ai' ); ?>">
			<?php
			foreach ( $rows as $r ) {
				$at     = strtotime( (string) ( $r['at'] ?? '' ) );
				$status = '' !== (string) ( $r['status'] ?? '' ) ? (int) $r['status'] : null;
				if ( 'up' === ( $r['type'] ?? '' ) ) {
					$since = (int) ( $r['since'] ?? 0 );
					/* translators: %s: how long it was down */
					$what = __( 'Answering again.', 'drmn-ai' ) . ( $since && $at ? ' ' . sprintf( __( 'It was down for %s.', 'drmn-ai' ), human_time_diff( $since, $at ) ) : '' );
				} else {
					$what = ProviderHealth::describe( (string) ( $r['kind'] ?? '' ), $status, (string) ( $r['channel'] ?? '' ), (string) ( $r['host'] ?? '' ) );
					if ( '' !== (string) ( $r['detail'] ?? '' ) ) {
						$what .= ' ' . __( 'The provider said:', 'drmn-ai' ) . ' ' . $r['detail'];
					}
				}
				$mailed = (string) ( $r['mailed'] ?? '' );
				$email  = '1' === $mailed ? __( 'Email sent', 'drmn-ai' ) : ( '0' === $mailed ? __( 'Email failed. Check your site’s email settings.', 'drmn-ai' ) : __( 'No email sent', 'drmn-ai' ) );
				?>
				<li>
					<div class="drmn-alert-meta">
						<strong><?php echo esc_html( $at ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $at ) : '' ); ?></strong>
						<span><?php echo esc_html( $email ); ?></span>
					</div>
					<?php echo esc_html( $what ); ?>
				</li>
				<?php
			}
			?>
			</ol>
		</details>
		<?php
	}

	private function number( string $key, string $label, string $help = '' ): void {
		printf(
			'<tr><th scope="row"><label for="fd-%1$s">%2$s</label></th><td><input id="fd-%1$s" type="number" min="0" class="small-text" name="%3$s[%1$s]" value="%4$d">%5$s</td></tr>',
			esc_attr( $key ),
			esc_html( $label ),
			esc_attr( Plugin::OPTION ),
			(int) $this->plugin->setting( $key ),
			$help ? '<p class="description">' . esc_html( $help ) . '</p>' : ''
		);
	}

	private function textarea( string $key, string $label, string $help = '', int $rows = 4 ): void {
		printf(
			'<tr><th scope="row"><label for="fd-%1$s">%2$s</label></th><td><textarea id="fd-%1$s" class="large-text" rows="%6$d" name="%3$s[%1$s]">%4$s</textarea>%5$s</td></tr>',
			esc_attr( $key ),
			esc_html( $label ),
			esc_attr( Plugin::OPTION ),
			esc_textarea( (string) $this->plugin->setting( $key ) ),
			$help ? '<p class="description">' . esc_html( $help ) . '</p>' : '',
			(int) $rows
		);
	}

	/**
	 * @param array<string,string> $choices Value => label.
	 */
	private function select( string $key, string $label, array $choices, string $help = '', string $provider = '' ): void {
		$current = (string) $this->plugin->setting( $key );
		echo '<tr' . ( '' !== $provider ? ' data-voice-for="' . esc_attr( $provider ) . '"' : '' ) . '><th scope="row"><label for="fd-' . esc_attr( $key ) . '">' . esc_html( $label ) . '</label></th><td>';
		echo '<select id="fd-' . esc_attr( $key ) . '" name="' . esc_attr( Plugin::OPTION . '[' . $key . ']' ) . '">';
		foreach ( $choices as $value => $text ) {
			$value = (string) $value;
			echo '<option value="' . esc_attr( $value ) . '"' . selected( $current, $value, false ) . '>' . esc_html( $text ) . '</option>';
		}
		echo '</select>';
		if ( '' !== $help ) {
			echo '<p class="description">' . esc_html( $help ) . '</p>';
		}
		echo '</td></tr>';
	}

	private function checkbox( string $key, string $label, string $text ): void {
		printf(
			'<tr><th scope="row">%2$s</th><td><label><input id="fd-%1$s" type="checkbox" name="%3$s[%1$s]" value="1" %4$s> %5$s</label></td></tr>',
			esc_attr( $key ),
			esc_html( $label ),
			esc_attr( Plugin::OPTION ),
			checked( (bool) $this->plugin->setting( $key ), true, false ),
			esc_html( $text )
		);
	}
}
