<?php
/**
 * Plugin Name: drmn.ai test brain
 * Description: For disposable sign-in and directory tests only. Replaces the AI with a script: it repeats the
 * account information it was given, or asks for sign-in when a question needs an account it can't see.
 * Copy to wp-content/mu-plugins on a throwaway site. Never on a real site.
 */

add_filter(
	'doorman_ai_brain',
	static function () {
		return new class() implements \DoormanAi\Core\Brain {
			public function reply( array $messages, array $context ): string {
				$last = (string) end( $messages )['content'];
				if ( ! empty( $context['account'] ) ) {
					return "ACCOUNT FACTS\n" . $context['account'];
				}
				if ( preg_match( '/order/i', $last ) && isset( $context['scopes']['orders:read'] ) ) {
					return "I need to see your orders for that.\n[[sign-in: orders:read]]";
				}
				if ( 'Do you offer gift wrapping?' === $last ) {
					return 'Yes, we can wrap your gift for store pickup.';
				}
				if ( 'When can I pick it up?' === $last ) {
					return 'You can pick it up Monday to Friday, from 9 am to 6 pm.';
				}
				return 'General answer.';
			}
		};
	}
);
