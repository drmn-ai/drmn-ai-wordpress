<?php
/**
 * The GitHub and directory packages share one database, including API keys and visitor data.
 *
 * @package DoormanAi
 */

declare(strict_types=1);

namespace DoormanAi\WordPress;

defined( 'ABSPATH' ) || exit;

final class SharedInstall {
	private const GITHUB    = 'doorman-ai/doorman-ai.php';
	private const DIRECTORY = 'drmn-ai/drmn-ai.php';

	/** Older packages run their own destructive uninstall.php even when this copy is active. */
	public static function register( string $current ): void {
		$other = match ( $current ) {
			self::DIRECTORY => self::GITHUB,
			self::GITHUB    => self::DIRECTORY,
			default         => null,
		};
		if ( null === $other ) {
			return;
		}

		$links = static function ( array $actions ): array {
			if ( isset( $actions['delete'] ) ) {
				unset( $actions['delete'] );
				$actions['drmn-shared'] = esc_html( self::warning() );
			}
			return $actions;
		};
		add_filter( 'plugin_action_links_' . $other, $links );
		add_filter( 'network_admin_plugin_action_links_' . $other, $links );

		// The core hook is an action, so returning false would still run the old uninstaller.
		add_action(
			'pre_uninstall_plugin',
			static function ( string $plugin ) use ( $other ): void {
				if ( plugin_basename( $plugin ) !== $other ) {
					return;
				}
				if ( wp_doing_ajax() ) {
					wp_send_json_error(
						array(
							'delete'       => 'plugin',
							'slug'         => dirname( $other ),
							'plugin'       => $other,
							'errorMessage' => self::warning(),
						)
					);
				}
				wp_die( esc_html( self::warning() ), '', array( 'response' => 409, 'back_link' => true ) );
			}
		);
	}

	private static function warning(): string {
		return __( 'This copy shares settings, API keys and Inbox data with the active drmn.ai plugin. Keep it inactive. To remove it, back up the database and ask your host to remove only the inactive plugin files.', 'drmn-ai' );
	}
}
