<?php
/** Local tests live outside the settings form and never submit it. */
namespace DoormanAi\WordPress;
defined( 'ABSPATH' ) || exit;
$site = $this->plugin;
$models = ( new ConnectedAdmin( $site ) )->models();
$tabs = array(
	'playground' => __( 'Conversations', 'drmn-ai' ),
	'play-voice' => __( 'Voice', 'drmn-ai' ),
	'shopper'    => __( 'Mystery shopper', 'drmn-ai' ),
	'compare'    => __( 'Compare models', 'drmn-ai' ),
);
?>
<div class="drmn-play" data-nonce="<?php echo esc_attr( wp_create_nonce( 'drmn_local_test' ) ); ?>" data-provider="<?php echo esc_attr( $site->voiceProvider() ); ?>" data-worklet="<?php echo esc_url( plugins_url( 'assets/mic-worklet.js', DOORMAN_AI_FILE ) ); ?>">
	<h2><?php esc_html_e( 'Playground', 'drmn-ai' ); ?></h2>
	<nav class="drmn-play-tabs" aria-label="<?php esc_attr_e( 'Playground', 'drmn-ai' ); ?>">
		<?php foreach ( $tabs as $id => $label ) : ?>
			<a href="#<?php echo esc_attr( $id ); ?>" data-tab="<?php echo esc_attr( $id ); ?>"><?php self::navIcon( array( 'playground' => 'assistant', 'play-voice' => 'voice' )[ $id ] ?? $id ); ?><?php echo esc_html( $label ); ?></a>
		<?php endforeach; ?>
	</nav>
	<div class="drmn-test-mode">
		<label><input type="radio" name="drmn-mode" value="published" checked> <?php esc_html_e( 'Published', 'drmn-ai' ); ?></label>
		<label><input type="radio" name="drmn-mode" value="draft"> <?php esc_html_e( 'Draft', 'drmn-ai' ); ?></label>
		<p><?php esc_html_e( 'Draft uses unsaved Doorman name, instructions and business facts. Tests use saved providers. Use fictional details. Provider charges may apply.', 'drmn-ai' ); ?></p>
	</div>
	<section class="drmn-card doorman-ai-panel doorman-ai-panel-playground">
		<div class="drmn-card-title">
			<h3><?php esc_html_e( 'Conversations', 'drmn-ai' ); ?></h3>
			<button type="button" class="button" data-reset><?php esc_html_e( 'New conversation', 'drmn-ai' ); ?></button>
		</div>
		<label><?php esc_html_e( 'Test as', 'drmn-ai' ); ?>
			<select data-channel>
				<option value="web"><?php esc_html_e( 'Website visitor', 'drmn-ai' ); ?></option>
				<option value="agent"><?php esc_html_e( 'Personal agent', 'drmn-ai' ); ?></option>
			</select>
		</label>
		<p><?php esc_html_e( 'Try a question and a follow-up. No emails, bookings or Inbox requests are sent.', 'drmn-ai' ); ?></p>
		<div role="log" data-thread></div>
		<form data-chat>
			<label><?php esc_html_e( 'Your message', 'drmn-ai' ); ?><textarea rows="3" required maxlength="1000"></textarea></label>
			<button class="button button-primary"><?php esc_html_e( 'Send message', 'drmn-ai' ); ?></button>
			<span role="status"></span>
		</form>
	</section>
	<section class="drmn-card doorman-ai-panel doorman-ai-panel-play-voice">
		<h3><?php esc_html_e( 'Test voice', 'drmn-ai' ); ?></h3>
		<p><?php echo esc_html( $site->voiceProvider() . ' · ' . $site->voiceModel() ); ?> · <a href="#voice" data-section="voice"><?php esc_html_e( 'Voice settings', 'drmn-ai' ); ?></a></p>
		<?php if ( $site->voiceReady() ) : ?>
			<p><?php esc_html_e( 'Listen to spoken replies for up to two minutes. Microphone access is requested only when you choose Speak.', 'drmn-ai' ); ?></p>
			<div data-call-start>
				<button type="button" class="button button-primary" data-speak><?php esc_html_e( 'Speak', 'drmn-ai' ); ?></button>
				<button type="button" class="button" data-type><?php esc_html_e( 'Type', 'drmn-ai' ); ?></button>
			</div>
			<div role="log" data-transcript></div>
			<form data-call hidden>
				<label><?php esc_html_e( 'Your message', 'drmn-ai' ); ?><input type="text" required maxlength="1000"></label>
				<button class="button button-primary"><?php esc_html_e( 'Send', 'drmn-ai' ); ?></button>
				<button type="button" class="button" data-mute aria-pressed="false"><?php esc_html_e( 'Mute', 'drmn-ai' ); ?></button>
			</form>
			<button type="button" class="button" data-stop hidden><?php esc_html_e( 'End call', 'drmn-ai' ); ?></button>
		<?php else : ?>
			<p><?php esc_html_e( 'Enable voice and save your provider details before starting a test call.', 'drmn-ai' ); ?></p>
		<?php endif; ?>
		<p role="status" data-call-status></p>
	</section>
	<?php ( new Shopper( $site ) )->panel(); ?>
	<section class="drmn-card doorman-ai-panel doorman-ai-panel-compare">
		<h3><?php esc_html_e( 'Compare models', 'drmn-ai' ); ?></h3>
		<p><?php esc_html_e( 'Ask two chat models from your saved provider the same question. This uses two requests and leaves the live model unchanged.', 'drmn-ai' ); ?> <a href="#chat" data-section="chat"><?php esc_html_e( 'Models', 'drmn-ai' ); ?></a></p>
		<datalist id="drmn-model-options">
			<?php foreach ( $models as $value => $name ) : ?>
				<option value="<?php echo esc_attr( $value ); ?>"><?php echo esc_html( $name ); ?></option>
			<?php endforeach; ?>
		</datalist>
		<p><?php esc_html_e( 'Choose an available model or type its exact ID from the same provider.', 'drmn-ai' ); ?></p>
		<form data-compare>
			<label><?php esc_html_e( 'Your question', 'drmn-ai' ); ?><textarea required rows="3" maxlength="1000"></textarea></label>
			<div class="drmn-choices">
				<?php foreach ( array( __( 'Model A', 'drmn-ai' ), __( 'Model B', 'drmn-ai' ) ) as $index => $label ) : ?>
					<label><?php echo esc_html( $label ); ?>
						<input type="text" list="drmn-model-options" required maxlength="160" value="<?php echo esc_attr( array_keys( $models )[ $index ] ?? '' ); ?>">
					</label>
				<?php endforeach; ?>
			</div>
			<button class="button button-primary"><?php esc_html_e( 'Compare models', 'drmn-ai' ); ?></button>
			<span role="status"></span>
			<div class="drmn-choices" aria-live="polite" data-results></div>
		</form>
	</section>
</div>
