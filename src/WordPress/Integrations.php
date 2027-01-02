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
			'xai'      => __( 'xAI (Grok Voice)', 'drmn-ai' ),
			'openai'   => __( 'OpenAI (Realtime)', 'drmn-ai' ),
			'gemini'   => __( 'Google Gemini (Live)', 'drmn-ai' ),
			'deepgram' => __( 'Deepgram', 'drmn-ai' ),
			'vapi'     => __( 'Vapi', 'drmn-ai' ),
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
		$label = ProviderCatalog::chatProviders()[ $provider ]['label'] ?? __( 'Custom chat provider', 'drmn-ai' );
		$voice = $plugin->voiceProvider();
		$voiceLabel = self::voiceProviders()[ $voice ] ?? $voice;
		$calendar = $caps->get( 'calendar-booking' );
		return array(
			__( 'Website & commerce', 'drmn-ai' ) => array(
				'WooCommerce' => $woo['store'],
				__( 'Products, stock, cart and guest orders', 'drmn-ai' ) => $woo['cart'],
				__( 'Personal agent orders', 'drmn-ai' ) => $woo['orders'],
				'Shopify' => 'separate',
			),
			__( 'Bookings', 'drmn-ai' ) => array(
				'Google Calendar' => ! $calendar?->enabled() ? 'off' : ( $plugin->liveBooking() ? 'configured' : 'setup' ),
				__( 'Booking link', 'drmn-ai' ) => $plugin->setting( 'booking_url' ) ? 'configured' : 'off',
				'Calendly' => 'planned',
				'Amelia' => 'planned',
			),
			__( 'CRM & leads', 'drmn-ai' ) => array(
				__( 'Take requests', 'drmn-ai' ) => $plugin->setting( 'requests_enabled' ) ? 'enabled' : 'off',
				__( 'Lead capture', 'drmn-ai' ) => $caps->get( 'lead-capture' )?->enabled() ? 'enabled' : 'off',
				'HubSpot' => 'planned',
			),
			__( 'Customer support', 'drmn-ai' ) => array( 'Zendesk' => 'planned', 'Intercom' => 'planned' ),
			__( 'Payments', 'drmn-ai' ) => array( 'Stripe' => 'planned' ),
			__( 'AI providers', 'drmn-ai' ) => array( $label => trim( (string) $plugin->setting( 'api_key' ) ) ? 'configured' : 'setup' ),
			__( 'Voice providers', 'drmn-ai' ) => array(
				$voiceLabel => ! $plugin->setting( 'voice_enabled' ) ? 'off' : ( $plugin->voiceReady() ? 'configured' : 'setup' ),
				'ElevenLabs' => 'planned',
			),
			__( 'Personal agents', 'drmn-ai' ) => array(
				'Personal Agent Protocol' => ! $plugin->setting( 'agents_enabled' ) ? 'off' : ( $plugin->agentsReady() ? 'enabled' : 'setup' ),
				'Custom MCP' => 'planned',
			),
		);
	}

	public static function panel( Plugin $plugin ): void {
		$states = array(
			'detected' => __( 'Detected', 'drmn-ai' ),
			'missing' => __( 'Needs WooCommerce', 'drmn-ai' ),
			'signin' => __( 'Needs personal agents and account sign-in', 'drmn-ai' ),
			'enabled' => __( 'Enabled', 'drmn-ai' ),
			'off' => __( 'Off', 'drmn-ai' ),
			'planned' => __( 'Planned', 'drmn-ai' ),
			'setup' => __( 'Needs setup', 'drmn-ai' ),
			'configured' => __( 'Configured', 'drmn-ai' ),
		);
		?>
		<h2><?php esc_html_e( 'Integrations', 'drmn-ai' ); ?></h2>
		<p><?php esc_html_e( 'These checks use saved settings and active plugins. They never send a test request. Save to recheck changes. Choose capabilities below, or open Models or Voice to change providers.', 'drmn-ai' ); ?></p>
		<label for="drmn-filter"><?php esc_html_e( 'Show integrations', 'drmn-ai' ); ?></label>
		<select id="drmn-filter">
			<option value="all"><?php esc_html_e( 'All', 'drmn-ai' ); ?></option>
			<option value="configured"><?php esc_html_e( 'Configured', 'drmn-ai' ); ?></option>
			<option value="setup"><?php esc_html_e( 'Needs setup', 'drmn-ai' ); ?></option>
			<option value="planned"><?php esc_html_e( 'Planned', 'drmn-ai' ); ?></option>
		</select>
		<div class="doorman-inventory">
			<?php foreach ( self::groups( $plugin ) as $group => $rows ) : ?>
				<table class="widefat striped">
					<caption><strong><?php echo esc_html( $group ); ?></strong></caption>
					<tbody>
					<?php foreach ( $rows as $name => $state ) : ?>
						<tr data-state="<?php echo esc_attr( $state ); ?>"><th scope="row"><?php echo esc_html( $name ); ?></th><td>
							<?php if ( 'separate' === $state ) : ?>
								<a href="https://drmn.ai/docs/shopify" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Separate install', 'drmn-ai' ); ?></a>
							<?php else : ?>
								<?php echo esc_html( $states[ $state ] ); ?>
							<?php endif; ?>
							<?php
							$target = match ( $group ) {
								__( 'AI providers', 'drmn-ai' ) => 'chat',
								__( 'Voice providers', 'drmn-ai' ) => 'voice',
								__( 'Personal agents', 'drmn-ai' ) => 'requests',
								default => in_array( $name, array( __( 'Booking link', 'drmn-ai' ), __( 'Take requests', 'drmn-ai' ) ), true ) ? 'requests' : '',
							};
							if ( $target && 'planned' !== $state ) :
								?>
								<a class="drmn-configure" data-section="<?php echo esc_attr( $target ); ?>" href="#<?php echo esc_attr( $target ); ?>"><?php esc_html_e( 'Settings', 'drmn-ai' ); ?> →</a>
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
