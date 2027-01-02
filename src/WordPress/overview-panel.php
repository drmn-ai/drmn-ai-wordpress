<?php
/** Read-only summary of published settings and local counters. */
namespace DoormanAi\WordPress;
defined( 'ABSPATH' ) || exit;
$site = $this->plugin;
$counts = ( new Inbox( $site ) )->counts();
?>
<section class="doorman-ai-panel doorman-ai-panel-overview" aria-labelledby="drmn-overview-heading">
	<h2 id="drmn-overview-heading"><?php esc_html_e( 'Overview', 'drmn-ai' ); ?></h2>
	<div class="drmn-overview">
		<div class="drmn-summary">
			<div>
				<h2><?php echo esc_html( $site->siteName() ); ?></h2>
				<p><?php
				echo esc_html( isset( $counts['open'] )
					/* translators: %s: number of open visitor requests. */
					? sprintf( _n( '%s open request', '%s open requests', $counts['open'], 'drmn-ai' ), number_format_i18n( $counts['open'] ) )
					: __( 'Inbox count unavailable', 'drmn-ai' ) );
				?></p>
			</div>
			<a class="button button-primary" href="<?php echo esc_url( Inbox::url() ); ?>"><?php esc_html_e( 'Open inbox', 'drmn-ai' ); ?> →</a>
		</div>
		<div>
			<h2><?php esc_html_e( 'At the door', 'drmn-ai' ); ?></h2>
			<?php foreach ( array(
				'assistant' => (bool) $site->setting( 'chat_enabled' ),
				'voice' => (bool) $site->setting( 'voice_enabled' ),
				'requests' => (bool) $site->setting( 'agents_enabled' ),
				'chat' => (string) $site->setting( 'model' ),
			) as $section => $value ) : ?>
				<a class="drmn-stat" href="#<?php echo esc_attr( $section ); ?>" data-section="<?php echo esc_attr( $section ); ?>">
					<span><?php echo esc_html( self::tabLabel( $section ) ); ?></span>
					<strong><?php echo esc_html( is_string( $value ) ? $value : ( $value ? __( 'On', 'drmn-ai' ) : __( 'Off', 'drmn-ai' ) ) ); ?> ›</strong>
				</a>
			<?php endforeach; ?>
		</div>
		<div>
			<div class="drmn-card-title"><h2><?php esc_html_e( 'Today’s usage', 'drmn-ai' ); ?></h2>
			<a href="#alerts" data-section="alerts"><?php esc_html_e( 'Usage & limits', 'drmn-ai' ); ?> →</a></div>
			<?php $this->usageSummary(); ?>
		</div>
		<?php $this->statusPanel(); ?>
		<?php ( new ConnectedAdmin( $site ) )->panel(); ?>
	</div>
</section>
