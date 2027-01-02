<?php
/**
 * Optional tab outside the settings form. All controls belong to the current administrator.
 *
 * @package DoormanAi
 */
defined( 'ABSPATH' ) || exit;
$doorman_ai_profiles = array(
	'skeptic' => array( __( 'Skeptical buyer', 'drmn-ai' ), __( 'Trust and privacy', 'drmn-ai' ), __( 'Before I share my details, find out how this business will use them and how I can request deletion.', 'drmn-ai' ) ),
	'budget' => array( __( 'Price-sensitive customer', 'drmn-ai' ), __( 'Cost and commitment', 'drmn-ai' ), __( 'Find the least expensive way to start. Check what is free, what I need to pay for and any recurring charges.', 'drmn-ai' ) ),
	'returning' => array( __( 'Returning customer', 'drmn-ai' ), __( 'Help after sign-up', 'drmn-ai' ), __( 'I have used this business before. Find the quickest way to update my information or get help without starting over.', 'drmn-ai' ) ),
	'comparing' => array( __( 'Personal agent', 'drmn-ai' ), __( 'Comparing alternatives', 'drmn-ai' ), __( 'Help me compare this business with an alternative. Find one concrete difference, any limitations and a way to try it.', 'drmn-ai' ) ),
);
?>
<div id="dai-shop" class="doorman-ai-panel doorman-ai-panel-shopper" data-nonce="<?php echo esc_attr( $nonce ); ?>" data-connected="<?php echo $connected ? '1' : '0'; ?>">
	<div class="dai-card">
		<span class="dai-tag"><?php esc_html_e( 'Optional · Free drmn.ai account', 'drmn-ai' ); ?></span>
		<h2><?php esc_html_e( 'Mystery shopper', 'drmn-ai' ); ?></h2>
		<p><?php esc_html_e( 'Watch a test visitor ask two questions. Get a report on the answers, what the visitor still needs and what to improve.', 'drmn-ai' ); ?></p>
		<div id="dai-off" <?php echo $connected ? 'hidden' : ''; ?>>
			<p><?php esc_html_e( 'Connect your drmn.ai account to get the visitor profiles from drmn.ai. Your site runs the visit through its own AI provider. Your provider may charge for each visit. Chat, voice and local settings work without a drmn.ai account.', 'drmn-ai' ); ?></p>
			<button type="button" class="button button-primary" id="dai-connect"><?php esc_html_e( 'Connect a free drmn.ai account', 'drmn-ai' ); ?></button>
			<div hidden id="dai-pair">
				<p><?php esc_html_e( 'Match this code in the new tab, approve the connection and come back here within ten minutes.', 'drmn-ai' ); ?> <code></code></p>
				<a class="button button-primary" id="dai-open" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Continue to drmn.ai ↗', 'drmn-ai' ); ?></a>
				<button type="button" class="button" id="dai-check"><?php esc_html_e( 'Check connection', 'drmn-ai' ); ?></button>
			</div>
		</div>
		<div id="dai-on" <?php echo ! $connected ? 'hidden' : ''; ?>>
			<p><strong><?php esc_html_e( 'Connected', 'drmn-ai' ); ?></strong> · <a href="https://app.drmn.ai/wordpress" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'Manage account', 'drmn-ai' ); ?></a> · <button type="button" class="button-link" id="dai-disconnect"><?php esc_html_e( 'Disconnect', 'drmn-ai' ); ?></button></p>
			<fieldset id="dai-controls">
				<legend><?php esc_html_e( 'Choose a visitor', 'drmn-ai' ); ?></legend>
				<div class="dai-profiles">
					<?php foreach ( $doorman_ai_profiles as $doorman_ai_id => $doorman_ai_profile ) : ?>
						<button type="button" data-profile="<?php echo esc_attr( $doorman_ai_id ); ?>" data-goal="<?php echo esc_attr( $doorman_ai_profile[2] ); ?>" aria-pressed="<?php echo 'skeptic' === $doorman_ai_id ? 'true' : 'false'; ?>"><strong><?php echo esc_html( $doorman_ai_profile[0] ); ?></strong><span><?php echo esc_html( $doorman_ai_profile[1] ); ?></span></button>
					<?php endforeach; ?>
				</div>
				<label for="dai-goal"><?php esc_html_e( 'Visitor goal', 'drmn-ai' ); ?></label>
				<textarea id="dai-goal" maxlength="600" rows="2"><?php echo esc_textarea( $doorman_ai_profiles['skeptic'][2] ); ?></textarea>
				<p><?php esc_html_e( 'Use fictional details. Tests use your saved chat model and the selected version of your instructions.', 'drmn-ai' ); ?> <code><?php echo esc_html( $model ); ?></code></p>
				<button type="button" class="button button-primary" id="dai-start"><?php esc_html_e( 'Start visit', 'drmn-ai' ); ?></button>
			</fieldset>
			<button type="button" class="button" hidden id="dai-stop"><?php esc_html_e( 'Stop after this step', 'drmn-ai' ); ?></button>
			<p class="description"><?php esc_html_e( 'Five AI steps per visit. Your provider may charge for them. These text simulations use public content without customer tools, live agent sessions or changes to your site.', 'drmn-ai' ); ?></p>
		</div>
		<p id="dai-status" role="status"></p>
	</div>
	<div id="dai-results" hidden>
		<div class="dai-columns">
			<div class="dai-card">
				<h3><?php esc_html_e( 'Test conversation', 'drmn-ai' ); ?></h3>
				<p id="dai-caption"></p>
				<div id="dai-turns" role="log"></div>
			</div>
			<div class="dai-card">
				<h3><?php esc_html_e( 'Visit report', 'drmn-ai' ); ?></h3>
				<div id="dai-review"></div>
				<button hidden type="button" class="button" id="dai-retry"></button>
				<button hidden type="button" class="button" id="dai-save"><?php esc_html_e( 'Save report', 'drmn-ai' ); ?></button>
			</div>
		</div>
		<p><?php esc_html_e( 'This visit is available locally for up to 15 minutes. Starting another visit replaces it. Check facts before editing.', 'drmn-ai' ); ?> <button type="button" class="button-link" id="dai-clear"><?php esc_html_e( 'Clear visit', 'drmn-ai' ); ?></button></p>
	</div>
	<div class="dai-card">
		<h3><?php esc_html_e( 'Where does the data go?', 'drmn-ai' ); ?></h3>
		<p><strong><?php esc_html_e( 'Your WordPress site', 'drmn-ai' ); ?></strong> — <?php esc_html_e( 'Stores the connection credential and temporarily caches your test and report. Visitor chat can be restored from the same browser tab for 30 minutes. Personal agent conversations are stored in the site database. Daily cleanup closes idle conversations after one day and removes closed ones after 90 days.', 'drmn-ai' ); ?></p>
		<p><strong><?php esc_html_e( 'Your providers', 'drmn-ai' ); ?></strong> — <?php esc_html_e( 'Your AI provider receives prompts, relevant site content and the conversation. Voice uses your voice provider. Team requests are emailed and the latest 50 are kept in WordPress. Removing local data does not erase email, provider logs or backups.', 'drmn-ai' ); ?></p>
		<p><strong>drmn.ai</strong> — <?php esc_html_e( 'Mystery shopper uses drmn.ai to connect your account and fetch profiles. We save your sign-in identity, profile, verified email when shared, connection fingerprint, confirmation status and dates of sign-in, connection and profile access. Network requests expose routine connection data such as IP addresses. The plugin sends no visitor messages, AI keys, settings, shopper goals or reports to this service. Disconnect before uninstalling to revoke the link.', 'drmn-ai' ); ?></p>
		<a href="https://drmn.ai/docs/data" rel="noopener noreferrer" target="_blank"><?php esc_html_e( 'Read the data guide', 'drmn-ai' ); ?></a>
	</div>
	<noscript><?php esc_html_e( 'Enable JavaScript to use Mystery shopper.', 'drmn-ai' ); ?></noscript>
</div>
