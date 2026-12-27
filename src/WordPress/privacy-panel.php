<?php
/** Data & privacy in Settings → Doorman.ai. */
namespace DoormanAi\WordPress;
defined( 'ABSPATH' ) || exit;
?>
<div class="wrap doorman-privacy" style="max-width:900px;overflow-wrap:anywhere">
	<h1><?php esc_html_e( 'Data & privacy', 'doorman-ai' ); ?></h1>
	<p><a href="<?php echo esc_url( admin_url( 'options-general.php?page=' . Admin::PAGE ) ); ?>"><?php esc_html_e( 'Back to Doorman.ai settings', 'doorman-ai' ); ?></a>
		· <a href="<?php echo esc_url( Inbox::url() ); ?>"><?php esc_html_e( 'Open inbox', 'doorman-ai' ); ?></a></p>
	<?php if ( 'settings' === $saved || 'deleted' === $saved ) : ?>
		<div class="notice notice-success"><p><?php echo esc_html( 'deleted' === $saved ? __( 'Record deleted from this site.', 'doorman-ai' ) : __( 'Privacy settings saved.', 'doorman-ai' ) ); ?></p></div>
	<?php endif; ?>
	<h2><?php esc_html_e( 'Visitor data', 'doorman-ai' ); ?></h2>
	<?php if ( $legacy ) : ?>
		<p role="alert"><?php esc_html_e( 'The lead table needs repair. Check the database status in Doorman.ai settings before changing follow-up status.', 'doorman-ai' ); ?></p>
	<?php endif; ?>
	<p><?php esc_html_e( 'Export or permanently delete records on this WordPress site. Deleting a request removes it from the Inbox. Email, backups and connected services can keep separate copies.', 'doorman-ai' ); ?></p>
	<?php if ( $linked ) : ?>
		<a href="<?php echo esc_url( self::url() ); ?>"><?php esc_html_e( 'All visitor data', 'doorman-ai' ); ?></a>
	<?php else : ?>
		<nav class="nav-tab-wrapper">
			<?php foreach ( $tabs as $id => $title ) : ?>
				<a href="<?php echo esc_url( self::url( '', $id ) ); ?>" class="nav-tab<?php echo $id === $kind ? ' nav-tab-active' : ''; ?>"><?php echo esc_html( $title ); ?></a>
			<?php endforeach; ?>
		</nav>
		<?php if ( in_array( $kind, array( 'forms', 'leads' ), true ) ) : ?>
			<form method="post" action="<?php echo esc_url( self::url( '', $kind ) ); ?>" style="margin-top:12px">
				<?php wp_nonce_field( self::nonce( 'search' ), '_wpnonce', false ); ?>
				<label><?php echo esc_html( 'leads' === $kind ? __( 'Exact email', 'doorman-ai' ) : __( 'Exact email or phone', 'doorman-ai' ) ); ?>
					<input name="find" type="search" autocomplete="off" value="<?php echo esc_attr( $term ); ?>" maxlength="254"></label>
				<button class="button"><?php esc_html_e( 'Search', 'doorman-ai' ); ?></button>
			</form>
		<?php elseif ( 'agents' === $kind ) : ?>
			<p><?php esc_html_e( 'Only closed conversations can be deleted. Export a conversation to review its messages.', 'doorman-ai' ); ?></p>
		<?php elseif ( ! $kind ) : ?>
			<p><?php esc_html_e( 'Choose a record type to load a masked list.', 'doorman-ai' ); ?></p>
		<?php endif; ?>
	<?php endif; ?>
	<?php if ( ! $rows && ( $linked || $kind ) ) : ?>
		<p><?php echo esc_html( $linked ? __( 'This request changed or was removed. Return to the Inbox to check.', 'doorman-ai' ) : __( 'No matching records.', 'doorman-ai' ) ); ?></p>
	<?php endif; ?>
	<?php foreach ( array_slice( $rows, 0, self::SIZE ) as $doorman_ai_row ) : ?>
		<div class="card visitor-data" style="max-width:none;padding:16px;display:flex;gap:12px;align-items:center;flex-wrap:wrap">
			<div style="flex:1 1 200px">
				<strong><?php echo esc_html( $doorman_ai_row['title'] . ' · ' . $doorman_ai_row['hint'] ); ?></strong><br>
				<?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $doorman_ai_row['at'] ) ); ?>
			</div>
			<?php if ( ! isset( $doorman_ai_row['closed'] ) ) : ?>
				<a href="<?php echo esc_url( add_query_arg( 'record', $doorman_ai_row['key'], Inbox::url() ) ); ?>"><?php esc_html_e( 'View in inbox', 'doorman-ai' ); ?></a>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="doorman_privacy">
				<input type="hidden" name="record" value="<?php echo esc_attr( $doorman_ai_row['key'] ); ?>">
				<?php wp_nonce_field( self::nonce( $doorman_ai_row['key'] ), '_wpnonce', false ); ?>
				<button class="button" type="submit" name="operation" value="export"><?php esc_html_e( 'Export JSON', 'doorman-ai' ); ?></button>
				<?php if ( $doorman_ai_row['closed'] ?? true ) : ?>
					<details style="margin-top:6px">
						<summary style="cursor:pointer;color:#b32d2e"><?php esc_html_e( 'Delete permanently', 'doorman-ai' ); ?></summary>
						<p><label><input type="checkbox" name="confirmed" value="yes"> <?php esc_html_e( 'I understand this cannot be undone.', 'doorman-ai' ); ?></label></p>
						<button class="button-link-delete" type="submit" name="operation" value="delete"><?php esc_html_e( 'Confirm deletion', 'doorman-ai' ); ?></button>
					</details>
				<?php endif; ?>
			</form>
		</div>
	<?php endforeach; ?>
	<?php foreach ( array( -1, 1 ) as $doorman_ai_step ) : ?>
		<?php if ( ! $linked && ( $doorman_ai_step < 0 ? $page > 1 : $more ) ) : ?>
			<form style="display:inline-block;margin-top:10px" method="post" action="<?php echo esc_url( self::url( '', $kind, $page + $doorman_ai_step ) ); ?>">
				<?php wp_nonce_field( self::nonce( 'search' ), '_wpnonce', false ); ?>
				<input type="hidden" name="find" value="<?php echo esc_attr( $term ); ?>">
				<button class="button"><?php echo esc_html( $doorman_ai_step < 0 ? __( 'Previous', 'doorman-ai' ) : __( 'Next', 'doorman-ai' ) ); ?></button>
			</form>
		<?php endif; ?>
	<?php endforeach; ?>
	<?php if ( ! $linked && 'leads' === $kind && '' === $term && $rows ) : ?>
		<p><a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=doorman_ai_leads_export' ), 'doorman_ai_leads_export' ) ); ?>"><?php esc_html_e( 'Export latest 5,000 leads as CSV', 'doorman-ai' ); ?></a></p>
	<?php endif; ?>
	<form class="privacy-controls" method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="doorman_privacy">
		<input type="hidden" name="record" value="settings">
		<input type="hidden" name="operation" value="save">
		<?php wp_nonce_field( self::nonce( 'settings' ), '_wpnonce', false ); ?>
		<h2><?php esc_html_e( 'Data retention', 'doorman-ai' ); ?></h2>
		<label><?php esc_html_e( 'Resolved requests', 'doorman-ai' ); ?>
			<select name="days">
				<?php foreach ( self::DAYS as $doorman_ai_days ) : ?>
					<option value="<?php echo esc_attr( $doorman_ai_days ); ?>" <?php selected( $doorman_ai_days, $settings['days'] ); ?>><?php /* translators: %d: number of days */ echo esc_html( $doorman_ai_days ? sprintf( __( 'Delete after %d days', 'doorman-ai' ), $doorman_ai_days ) : __( 'Keep until manually deleted', 'doorman-ai' ) ); ?></option>
				<?php endforeach; ?>
			</select>
		</label>
		<p><?php esc_html_e( 'Daily cleanup permanently removes existing and future requests based on the date resolved, even if email delivery failed. Export any records you need first. Reopening stops the countdown. Only the latest 50 chat forms are retained regardless of status. Inactive agent conversations close after a day and are removed after 90 days.', 'doorman-ai' ); ?></p>
		<h2><?php esc_html_e( 'AI providers', 'doorman-ai' ); ?></h2>
		<p><strong><?php echo esc_html( $chat ); ?></strong> · <?php esc_html_e( 'Chat and agents send messages, instructions and relevant site content to the configured provider.', 'doorman-ai' ); ?></p>
		<p><strong><?php echo esc_html( $voice ); ?></strong> · <?php esc_html_e( 'Voice calls share audio, transcripts and site context with the voice provider. Providers may keep their own copies.', 'doorman-ai' ); ?></p>
		<h2><?php esc_html_e( 'Privacy & consent', 'doorman-ai' ); ?></h2>
		<label for="doorman-privacy-notice"><?php esc_html_e( 'Visitor notice', 'doorman-ai' ); ?></label>
		<textarea id="doorman-privacy-notice" name="notice" rows="3" class="large-text" maxlength="300" style="display:block;width:100%;margin:8px 0"><?php echo esc_textarea( $settings['notice'] ); ?></textarea>
		<label><input type="checkbox" name="agree" value="yes" <?php checked( $settings['agree'] ); ?>> <?php esc_html_e( 'Require agreement before chat or voice', 'doorman-ai' ); ?></label>
		<p><?php esc_html_e( 'The widget asks once per page load. This does not store a consent record or replace the confirmation before sharing contact details.', 'doorman-ai' ); ?></p>
		<button class="button button-primary" type="submit"><?php esc_html_e( 'Save privacy settings', 'doorman-ai' ); ?></button>
	</form>
</div>
