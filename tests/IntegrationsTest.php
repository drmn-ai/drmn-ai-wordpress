<?php
declare(strict_types=1);

use DoormanAi\WordPress\Integrations;

foreach ( array( false, true ) as $flag ) {
	$missing = Integrations::commerce( false, $flag, $flag, true, true );
	check( array( 'missing', 'missing', 'missing' ) === array_values( $missing ), 'Saved switches cannot substitute for WooCommerce' );
}
check( 'signin' === Integrations::commerce( true, true, true, false, true )['orders'], 'Personal agent endpoint required' );
check( 'signin' === Integrations::commerce( true, true, true, true, false )['orders'], 'Account sign-in required' );
check( 'off' === Integrations::commerce( true, true, false, true, true )['orders'], 'Agent order switch is independent' );
check( 'enabled' === Integrations::commerce( true, false, true, true, true )['orders'], 'Signed-in orders can work without guest access' );
check( 'off' === Integrations::commerce( true, false, true, true, true )['cart'], 'Cart follows the shop capability' );
check( 'enabled' === Integrations::commerce( true, true, false, false, false )['cart'], 'Guest tools remain independent of account sign-in' );
