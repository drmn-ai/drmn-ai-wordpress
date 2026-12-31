<?php
/**
 * The chat and voice widget on the public site.
 *
 * @package DoormanAi
 */

declare(strict_types=1);

namespace DoormanAi\WordPress;

defined( 'ABSPATH' ) || exit;

final class Widget {

	public function __construct( private Plugin $plugin ) {}

	public function register(): void {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	public function enqueue(): void {
		$chat  = (bool) $this->plugin->setting( 'chat_enabled' );
		$voice = $this->plugin->voiceReady() && is_ssl();
		if ( ! $chat && ! $voice ) {
			return;
		}
		if ( ! apply_filters( 'doorman_ai_show_widget', true ) ) {
			return;
		}
		$base = plugin_dir_url( DOORMAN_AI_FILE ) . 'assets/';
		wp_enqueue_script( 'doorman-ai-widget', $base . 'widget.js', array(), DOORMAN_AI_VERSION, array( 'strategy' => 'defer', 'in_footer' => true ) );

		$name     = trim( (string) $this->plugin->setting( 'assistant_name' ) );
		$greeting = trim( (string) $this->plugin->setting( 'greeting' ) );
		// The saved place, unless a theme moves it on this page. Unknown values stay bottom-right.
		$position = Plugin::widgetPosition( (string) $this->plugin->setting( 'widget_position' ) );
		$position = Plugin::widgetPosition( (string) apply_filters( 'doorman_ai_widget_position', $position ) );
		$invite_text = Plugin::inviteText( (string) $this->plugin->setting( 'invite_text' ) );
		$privacy = Privacy::settings();
		$config = array(
					'privacyNotice' => $privacy['notice'],
					'requireAck'    => $privacy['agree'],
					'noticeVersion' => Privacy::noticeVersion( $privacy ),
					'rest'     => esc_url_raw( rest_url( Plugin::NAMESPACE . '/' ) ),
					'worklet'  => $base . 'mic-worklet.js?ver=' . DOORMAN_AI_VERSION,
					'chat'     => $chat,
					'voice'    => $voice,
					'position' => $position,
					'askLinkText' => (bool) $this->plugin->setting( 'ask_link_text' ),
					'color'    => sanitize_hex_color( (string) $this->plugin->setting( 'color' ) ) ?: '#1f2937',
					'nonce'    => wp_create_nonce( 'wp_rest' ),
					'booking'  => \DoormanAi\Core\VisitorRequest::bookingUrl( (string) $this->plugin->setting( 'booking_url' ) ),
					'requestHint' => mb_substr( trim( (string) $this->plugin->setting( 'requests_ask' ) ), 0, 200 ),
					'invite'   => $this->plugin->setting( 'invite_enabled' ) ? array(
						/* translators: %s: site name */
						'text'  => '' !== $invite_text ? $invite_text : Plugin::inviteText( sprintf( __( 'Hi! Questions about %s? I can help.', 'drmn-ai' ), $this->plugin->siteName() ) ),
						'delay' => Plugin::inviteDelay( $this->plugin->setting( 'invite_delay' ) ),
					) : null,
					'text'     => array(
						'restoreDraft' => __( 'Restore other draft', 'drmn-ai' ),
						'agree'      => __( 'I agree', 'drmn-ai' ),
						/* translators: %s: site name */
						'title'      => '' !== $name ? $name : sprintf( __( '%s assistant', 'drmn-ai' ), $this->plugin->siteName() ),
						'subtitle'   => __( 'AI assistant. Answers may contain mistakes.', 'drmn-ai' ),
						/* translators: %s: site name */
						'greeting'   => '' !== $greeting ? $greeting : sprintf( __( 'Hi! Ask me anything about %s.', 'drmn-ai' ), $this->plugin->siteName() ),
						'open'       => __( 'Open the assistant', 'drmn-ai' ),
						'close'      => __( 'Close', 'drmn-ai' ),
						'dismiss'    => __( 'Hide this message', 'drmn-ai' ),
						'input'      => __( 'Type your question', 'drmn-ai' ),
						'send'       => __( 'Send', 'drmn-ai' ),
						'talk'       => __( 'Talk', 'drmn-ai' ),
						'stop'       => __( 'End call', 'drmn-ai' ),
						'connecting' => __( 'Connecting…', 'drmn-ai' ),
						'resume'     => __( 'Continue the call', 'drmn-ai' ),
						'listening'  => __( 'Listening. Go ahead.', 'drmn-ai' ),
						'mic'        => __( 'Allow the microphone to talk with the assistant.', 'drmn-ai' ),
						'mute'       => __( 'Mute', 'drmn-ai' ),
						'unmute'     => __( 'Unmute', 'drmn-ai' ),
						'error'      => __( 'Something went wrong. Please try again.', 'drmn-ai' ),
						'ended'      => __( 'Call ended.', 'drmn-ai' ),
						'sent'       => __( 'Request sent.', 'drmn-ai' ),
						'book'       => '' !== trim( (string) $this->plugin->setting( 'booking_label' ) ) ? trim( (string) $this->plugin->setting( 'booking_label' ) ) : __( 'Pick a time', 'drmn-ai' ),
						'formName'   => __( 'Your name', 'drmn-ai' ),
						'formContact' => __( 'Email or phone', 'drmn-ai' ),
						'formTopic'  => __( 'What it\'s about', 'drmn-ai' ),
						'formWhen'   => __( 'When suits you', 'drmn-ai' ),
						'formNotes'  => __( 'Anything else (optional)', 'drmn-ai' ),
						'formSend'   => __( 'Send request', 'drmn-ai' ),
						'formCancel' => __( 'Not now', 'drmn-ai' ),
						'formMissing' => __( 'Please add your name and an email address or phone number.', 'drmn-ai' ),
						'formDone'   => __( 'Thanks, I\'ve passed your request on. You\'ll hear back directly.', 'drmn-ai' ),
						'lead'       => __( 'Passed on to the team.', 'drmn-ai' ),
						'addToCart'  => __( 'Add to cart', 'drmn-ai' ),
						'added'      => __( 'Added to your cart.', 'drmn-ai' ),
					),
		);
		$config = array_replace_recursive( $config, $this->plugin->capabilities()->widget() );
		wp_add_inline_script(
			'doorman-ai-widget',
			'window.DoormanAi = ' . wp_json_encode( $config ) . ';',
			'before'
		);
	}
}
