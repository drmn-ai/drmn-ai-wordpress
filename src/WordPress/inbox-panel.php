<?php
/** Local request inbox rendered by Inbox::page(). */
namespace DoormanAi\WordPress;

defined( 'ABSPATH' ) || exit;
?>
<div class="wrap" style="max-width:900px">
	<h1><?php esc_html_e( 'drmn.ai inbox', 'drmn-ai' ); ?></h1>
	<p><a href="<?php echo esc_url( admin_url( 'options-general.php?page=' . Admin::PAGE ) ); ?>"><?php esc_html_e( 'Back to drmn.ai settings', 'drmn-ai' ); ?></a> · <a href="<?php echo esc_url( Privacy::url() ); ?>"><?php esc_html_e( 'Data & privacy', 'drmn-ai' ); ?></a></p>
	<?php if ( in_array( $updated, array( 'resolve', 'reopen' ), true ) ) : ?>
		<div class="notice notice-success is-dismissible"><p><?php echo esc_html( 'resolve' === $updated ? __( 'Request marked resolved.', 'drmn-ai' ) : __( 'Request reopened.', 'drmn-ai' ) ); ?></p></div>
	<?php endif; ?>
	<p><?php esc_html_e( 'Review leads and the last 50 chat forms saved on this site. Reply directly to the visitor. Changing the status here won’t send a message.', 'drmn-ai' ); ?></p>
	<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Inbox filters', 'drmn-ai' ); ?>">
		<?php foreach ( $labels as $doorman_ai_id => $doorman_ai_label ) : ?>
			<a class="nav-tab<?php echo $filter === $doorman_ai_id ? ' nav-tab-active' : ''; ?>" <?php if ( $filter === $doorman_ai_id ) echo 'aria-current="page"'; ?> href="<?php echo esc_url( self::url( $doorman_ai_id ) ); ?>">
				<?php echo esc_html( $doorman_ai_label . ' (' . number_format_i18n( $counts[ $doorman_ai_id ] ) . ')' ); ?>
			</a>
		<?php endforeach; ?>
	</nav>
	<?php if ( 'unsent' === $filter ) : ?>
		<p><?php esc_html_e( 'These open requests have no successful email handoff recorded. A connected form or webhook may still have received them.', 'drmn-ai' ); ?></p>
	<?php endif; ?>
	<?php if ( $linked ) : ?>
		<p><a href="<?php echo esc_url( self::url( $filter ) ); ?>"><?php esc_html_e( 'Show all requests in this queue', 'drmn-ai' ); ?></a></p>
	<?php endif; ?>
	<?php if ( $linked && ! $items ) : ?>
		<p role="alert"><?php esc_html_e( 'This request changed or was removed. Open the queue to check its status.', 'drmn-ai' ); ?></p>
	<?php elseif ( ! $items ) : ?>
		<p><?php echo esc_html( $counts[ $filter ] ? __( 'Unable to load these requests. Refresh the inbox.', 'drmn-ai' ) : __( 'No requests in this view.', 'drmn-ai' ) ); ?></p>
	<?php endif; ?>
	<?php foreach ( $items as $doorman_ai_item ) :
		$doorman_ai_resolved = ! empty( $doorman_ai_item['resolved_at'] );
		$doorman_ai_operation = $doorman_ai_resolved ? 'reopen' : 'resolve';
		$doorman_ai_date_format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
		?>
		<details <?php if ( $linked ) echo 'open'; ?> class="card" style="max-width:none;padding:15px 20px;margin-top:12px;overflow-wrap:anywhere">
			<summary style="cursor:pointer">
				<strong><?php echo esc_html( $doorman_ai_item['channel'] ); ?></strong> ·
				<?php echo esc_html( wp_date( $doorman_ai_date_format, $doorman_ai_item['at'] ) ); ?> ·
				<?php echo esc_html( empty( $doorman_ai_item['mailed'] ) ? __( 'No email', 'drmn-ai' ) : __( 'Email sent', 'drmn-ai' ) ); ?>
			</summary>
			<h3><?php echo esc_html( (string) ( $doorman_ai_item['name'] ?? '' ) ); ?></h3>
			<p><?php echo nl2br( esc_html( $doorman_ai_item['summary'] ) ); ?></p>
			<p><strong><?php esc_html_e( 'Contact', 'drmn-ai' ); ?></strong> <?php echo esc_html( $doorman_ai_item['contact'] ); ?></p>
			<?php if ( ! empty( $doorman_ai_item['when'] ) ) : ?>
				<p><strong><?php esc_html_e( 'Preferred time', 'drmn-ai' ); ?></strong> <?php echo esc_html( $doorman_ai_item['when'] ); ?></p>
			<?php endif; ?>
			<?php if ( ! empty( $doorman_ai_item['page'] ) ) : ?>
				<p><strong><?php esc_html_e( 'Page', 'drmn-ai' ); ?></strong> <?php echo esc_html( $doorman_ai_item['page'] ); ?></p>
			<?php endif; ?>
			<?php if ( $doorman_ai_resolved ) : ?>
				<p><strong><?php esc_html_e( 'Resolved', 'drmn-ai' ); ?></strong> <?php echo esc_html( wp_date( $doorman_ai_date_format, (int) $doorman_ai_item['resolved_at'] ) ); ?></p>
			<?php endif; ?>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="doorman_inbox_status">
				<input type="hidden" name="queue" value="<?php echo esc_attr( $filter ); ?>">
				<input type="hidden" name="paged" value="<?php echo esc_attr( (string) $page ); ?>">
				<input type="hidden" name="record" value="<?php echo esc_attr( $doorman_ai_item['key'] ); ?>">
				<input type="hidden" name="operation" value="<?php echo esc_attr( $doorman_ai_operation ); ?>">
				<input type="hidden" name="_wpnonce" value="<?php echo esc_attr( wp_create_nonce( self::nonceAction( $doorman_ai_item['key'], $doorman_ai_operation ) ) ); ?>">
				<button class="button button-primary" type="submit"><?php echo esc_html( $doorman_ai_resolved ? __( 'Reopen', 'drmn-ai' ) : __( 'Mark resolved', 'drmn-ai' ) ); ?></button>
				<a style="margin-left:10px" href="<?php echo esc_url( Privacy::url( $doorman_ai_item['key'] ) ); ?>"><?php esc_html_e( 'Manage visitor data', 'drmn-ai' ); ?></a>
			</form>
		</details>
	<?php endforeach; ?>
	<?php if ( $pages > 1 ) : ?>
		<p>
			<?php if ( $page > 1 ) : ?><a class="button" href="<?php echo esc_url( self::url( $filter, $page - 1 ) ); ?>"><?php esc_html_e( 'Newer requests', 'drmn-ai' ); ?></a><?php endif; ?>
			<?php echo esc_html( $page . ' / ' . $pages ); ?>
			<?php if ( $page < $pages ) : ?><a class="button" href="<?php echo esc_url( self::url( $filter, $page + 1 ) ); ?>"><?php esc_html_e( 'Older requests', 'drmn-ai' ); ?></a><?php endif; ?>
		</p>
	<?php endif; ?>
</div>
