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
		// Connected Admin receives only display names and saved statuses.
		$groups = array();
		foreach ( self::inventory( $plugin ) as $group => $rows ) {
			foreach ( $rows as $name => $row ) {
				$groups[ $group ][ $name ] = $row[0];
			}
		}
		return $groups;
	}

	/** Each row declares its state and optional capability or control, independent of translation. */
	private static function inventory( Plugin $plugin ): array {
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
				'WooCommerce' => array( $woo['store'] ),
				__( 'Products, stock, cart and guest orders', 'drmn-ai' ) => array( $woo['cart'], 'woocommerce' ),
				__( 'Personal agent orders', 'drmn-ai' ) => array( $woo['orders'], 'woocommerce-orders' ),
				'Shopify' => array( 'separate' ),
			),
			__( 'Bookings', 'drmn-ai' ) => array(
				'Google Calendar' => array( ! $calendar?->enabled() ? 'off' : ( $plugin->liveBooking() ? 'configured' : 'setup' ), 'calendar-booking' ),
				__( 'Booking link', 'drmn-ai' ) => array( $plugin->setting( 'booking_url' ) ? 'configured' : 'off', 'booking_url' ),
				'Calendly' => array( 'planned' ),
				'Amelia' => array( 'planned' ),
			),
			__( 'CRM & leads', 'drmn-ai' ) => array(
				__( 'Take requests', 'drmn-ai' ) => array( $plugin->setting( 'requests_enabled' ) ? 'enabled' : 'off', 'requests_enabled' ),
				__( 'Lead capture', 'drmn-ai' ) => array( $caps->get( 'lead-capture' )?->enabled() ? 'enabled' : 'off', 'lead-capture' ),
				'HubSpot' => array( 'planned' ),
			),
			__( 'Customer support', 'drmn-ai' ) => array( 'Zendesk' => array( 'planned' ), 'Intercom' => array( 'planned' ) ),
			__( 'Payments', 'drmn-ai' ) => array( 'Stripe' => array( 'planned' ) ),
			__( 'AI providers', 'drmn-ai' ) => array( $label => array( trim( (string) $plugin->setting( 'api_key' ) ) ? 'configured' : 'setup', 'chat_provider' ) ),
			__( 'Voice providers', 'drmn-ai' ) => array(
				$voiceLabel => array( ! $plugin->setting( 'voice_enabled' ) ? 'off' : ( $plugin->voiceReady() ? 'configured' : 'setup' ), 'voice_provider' ),
				'ElevenLabs' => array( 'planned' ),
			),
			__( 'Personal agents', 'drmn-ai' ) => array(
				'Personal Agent Protocol' => array( ! $plugin->setting( 'agents_enabled' ) ? 'off' : ( $plugin->agentsReady() ? 'enabled' : 'setup' ), 'agents_enabled' ),
				'Custom MCP' => array( 'planned' ),
			),
		);
	}

	public static function panel( Plugin $plugin, callable $render ): void {
		$groups = self::inventory( $plugin );
		$capabilities = $plugin->capabilities()->all();
		$links = array(
			'chat_provider' => array( 'chat', __( 'Edit chat provider', 'drmn-ai' ) ),
			'voice_provider' => array( 'voice', __( 'Edit voice provider', 'drmn-ai' ) ),
			'agents_enabled' => array( 'requests', __( 'Edit agent access', 'drmn-ai' ) ),
			'requests_enabled' => array( 'requests', __( 'Edit visitor requests', 'drmn-ai' ) ),
			'booking_url' => array( 'requests', __( 'Edit booking link', 'drmn-ai' ) ),
		);
		// Include add-ons exactly once, even if two add-ons have the same title.
		$extra = $capabilities;
		foreach ( $groups as $rows ) {
			foreach ( $rows as $row ) {
				unset( $extra[ $row[1] ?? '' ] );
			}
		}
		foreach ( $extra as $id => $capability ) {
			$groups[ __( 'Other integrations', 'drmn-ai' ) ][] = array( $capability->enabled() ? 'enabled' : 'off', $id, $capability->title() );
		}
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
		<p><?php esc_html_e( 'Expand an integration to change what it can do. Links open the exact setting in another section. Status reflects your last save.', 'drmn-ai' ); ?></p>
		<label for="drmn-filter"><?php esc_html_e( 'Show integrations', 'drmn-ai' ); ?></label>
		<select id="drmn-filter">
			<option value="all"><?php esc_html_e( 'All', 'drmn-ai' ); ?></option>
			<option value="configured"><?php esc_html_e( 'Configured', 'drmn-ai' ); ?></option>
			<option value="setup"><?php esc_html_e( 'Needs setup', 'drmn-ai' ); ?></option>
			<option value="planned"><?php esc_html_e( 'Planned', 'drmn-ai' ); ?></option>
		</select>
		<div class="doorman-inventory">
			<?php foreach ( $groups as $group => $rows ) : ?>
				<section class="drmn-integration-group">
					<h3><?php echo esc_html( $group ); ?></h3>
					<?php foreach ( $rows as $name => $row ) :
						$state = $row[0];
						$id = $row[1] ?? '';
						$cap = $capabilities[ $id ] ?? null;
						?>
						<div class="drmn-integration" data-state="<?php echo esc_attr( $state ); ?>">
							<?php if ( $cap ) : ?>
								<details id="drmn-cap-<?php echo esc_attr( $id ); ?>">
								<summary>
							<?php endif; ?>
							<span class="drmn-integration-line">
								<span><?php echo esc_html( $row[2] ?? $name ); ?></span>
								<?php if ( 'separate' === $state ) : ?>
									<a href="https://drmn.ai/docs/shopify" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Separate install', 'drmn-ai' ); ?></a>
								<?php else : ?>
									<span class="drmn-integration-status"><?php echo esc_html( $states[ $state ] ); ?></span>
								<?php endif; ?>
							</span>
							<?php if ( $cap ) : ?>
								<span class="drmn-expand"><?php echo $cap->available() ? esc_html__( 'Configure', 'drmn-ai' ) : esc_html__( 'Requirements', 'drmn-ai' ); ?></span>
								</summary>
								<div class="drmn-integration-fields"><?php $render( $cap ); ?></div>
								</details>
							<?php elseif ( isset( $links[ $id ] ) ) :
								list( $tab, $label ) = $links[ $id ];
								$url = admin_url( 'options-general.php?page=doorman-ai&tab=' . $tab . '#fd-' . $id );
								?>
								<a class="drmn-configure" data-section="<?php echo esc_attr( $tab ); ?>" data-field="<?php echo esc_attr( $id ); ?>" href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $label ); ?> <span aria-hidden="true">→</span></a>
							<?php endif; ?>
						</div>
					<?php endforeach; ?>
				</section>
			<?php endforeach; ?>
		</div>
		<?php
	}
}
