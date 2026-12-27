<?php
/** Saved setup only. No customer records, credentials, provider calls or store mutations. */
declare(strict_types=1);

namespace DoormanAi\WordPress;

defined( 'ABSPATH' ) || exit;

use DoormanAi\Core\ProviderCatalog;

final class Integrations {
	/** @return array<string,string> */
	public static function voiceProviders(): array {
		return array(
			'xai'      => __( 'xAI (Grok Voice)', 'doorman-ai' ),
			'openai'   => __( 'OpenAI (Realtime)', 'doorman-ai' ),
			'gemini'   => __( 'Google Gemini (Live)', 'doorman-ai' ),
			'deepgram' => __( 'Deepgram', 'doorman-ai' ),
			'vapi'     => __( 'Vapi', 'doorman-ai' ),
		);
	}

	/** @return array<string,string> */
	public static function commerce( bool $shop, bool $guest, bool $orders, bool $agents, bool $signin ): array {
		return array(
			'store' => $shop ? 'detected' : 'missing',
			'cart' => ! $shop ? 'missing' : ( $guest ? 'enabled' : 'off' ),
			'orders' => ! $shop ? 'missing' : ( ! $orders ? 'off' : ( $agents && $signin ? 'enabled' : 'signin' ) ),
		);
	}

	/** @return array<string,array<string,string>> */
	public static function groups( Plugin $plugin ): array {
		$caps = $plugin->capabilities();
		$woo = self::commerce(
			WpAccounts::shop(),
			(bool) $caps->get( 'woocommerce' )?->enabled(),
			(bool) $caps->get( 'woocommerce-orders' )?->enabled(),
			$plugin->agentsReady(),
			(bool) $plugin->setting( 'signin_enabled' )
		);
		$provider = ProviderCatalog::chatProviderId( (string) $plugin->setting( 'base_url' ) );
		$label = ProviderCatalog::chatProviders()[ $provider ]['label'] ?? __( 'Custom chat provider', 'doorman-ai' );
		$voice = $plugin->voiceProvider();
		$voiceLabel = self::voiceProviders()[ $voice ] ?? $voice;
		$calendar = $caps->get( 'calendar-booking' );
		return array(
			__( 'Website & commerce', 'doorman-ai' ) => array(
				'WooCommerce' => $woo['store'],
				__( 'Products, stock, cart and guest orders', 'doorman-ai' ) => $woo['cart'],
				__( 'Personal agent orders', 'doorman-ai' ) => $woo['orders'],
				'Shopify' => 'separate',
			),
			__( 'Bookings', 'doorman-ai' ) => array(
				'Google Calendar' => ! $calendar?->enabled() ? 'off' : ( $plugin->liveBooking() ? 'configured' : 'setup' ),
				__( 'Booking link', 'doorman-ai' ) => $plugin->setting( 'booking_url' ) ? 'configured' : 'off',
				'Calendly' => 'planned',
				'Amelia' => 'planned',
			),
			__( 'CRM & leads', 'doorman-ai' ) => array(
				__( 'Take requests', 'doorman-ai' ) => $plugin->setting( 'requests_enabled' ) ? 'enabled' : 'off',
				__( 'Lead capture', 'doorman-ai' ) => $caps->get( 'lead-capture' )?->enabled() ? 'enabled' : 'off',
				'HubSpot' => 'planned',
			),
			__( 'Customer support', 'doorman-ai' ) => array( 'Zendesk' => 'planned', 'Intercom' => 'planned' ),
			__( 'Payments', 'doorman-ai' ) => array( 'Stripe' => 'planned' ),
			__( 'AI providers', 'doorman-ai' ) => array( $label => trim( (string) $plugin->setting( 'api_key' ) ) ? 'configured' : 'setup' ),
			__( 'Voice providers', 'doorman-ai' ) => array(
				$voiceLabel => ! $plugin->setting( 'voice_enabled' ) ? 'off' : ( $plugin->voiceReady() ? 'configured' : 'setup' ),
				'ElevenLabs' => 'planned',
			),
			__( 'Personal agents', 'doorman-ai' ) => array(
				'Personal Agent Protocol' => ! $plugin->setting( 'agents_enabled' ) ? 'off' : ( $plugin->agentsReady() ? 'enabled' : 'setup' ),
				'Custom MCP' => 'planned',
			),
		);
	}

	public static function panel( Plugin $plugin ): void {
		$states = array(
			'detected' => __( 'Detected', 'doorman-ai' ),
			'missing' => __( 'Needs WooCommerce', 'doorman-ai' ),
			'signin' => __( 'Needs personal agents and account sign-in', 'doorman-ai' ),
			'enabled' => __( 'Enabled', 'doorman-ai' ),
			'off' => __( 'Off', 'doorman-ai' ),
			'planned' => __( 'Planned', 'doorman-ai' ),
			'setup' => __( 'Needs setup', 'doorman-ai' ),
			'configured' => __( 'Configured', 'doorman-ai' ),
		);
		?>
		<h2><?php esc_html_e( 'Integrations', 'doorman-ai' ); ?></h2>
		<p><?php esc_html_e( 'These checks use saved settings and active plugins. They never send a test request. Save to recheck changes. Choose capabilities below, or open Chat & Voice to change providers.', 'doorman-ai' ); ?></p>
		<div class="doorman-inventory">
			<?php foreach ( self::groups( $plugin ) as $group => $rows ) : ?>
				<table class="widefat striped">
					<caption><strong><?php echo esc_html( $group ); ?></strong></caption>
					<tbody>
					<?php foreach ( $rows as $name => $state ) : ?>
						<tr><th scope="row"><?php echo esc_html( $name ); ?></th><td>
							<?php if ( 'separate' === $state ) : ?>
								<a href="https://drmn.ai/docs/shopify" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Separate install', 'doorman-ai' ); ?></a>
							<?php else : ?>
								<?php echo esc_html( $states[ $state ] ); ?>
							<?php endif; ?>
						</td></tr>
					<?php endforeach; ?>
					</tbody>
				</table>
			<?php endforeach; ?>
		</div>
		<?php
	}
}
