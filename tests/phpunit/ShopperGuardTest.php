<?php
/**
 * Mystery shopper guards: one step at a time per administrator, a lock that only its owner releases,
 * and a site-wide daily allowance that admits exactly one step at the last place.
 */

declare(strict_types=1);

namespace DoormanAi\Tests;

use DoormanAi\WordPress\ShopperGuard;
use PHPUnit\Framework\TestCase;

final class ShopperGuardTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['wpdb']->rows = array();
	}

	public function testASecondStepWaitsWhileTheFirstHoldsTheLock(): void {
		$owner = ShopperGuard::lock( 7 );
		$this->assertNotNull( $owner );
		$this->assertNull( ShopperGuard::lock( 7 ), 'a live lock is not deleted or taken over' );
		$this->assertNotNull( ShopperGuard::lock( 8 ), 'another administrator has their own lock' );

		ShopperGuard::unlock( 7, $owner );
		$this->assertNotNull( ShopperGuard::lock( 7 ) );
	}

	public function testOnlyTheOwnerReleasesTheLock(): void {
		$GLOBALS['wpdb']->rows[ ShopperGuard::LOCK . '7' ] = ( time() - 1 ) . ':stale';
		$fresh = ShopperGuard::lock( 7 );
		$this->assertNotNull( $fresh, 'an expired lock is taken over' );

		// The request that left the expired lock finishes late: it must not free the new one.
		ShopperGuard::unlock( 7, ( time() - 1 ) . ':stale' );
		$this->assertNull( ShopperGuard::lock( 7 ) );
		$this->assertSame( $fresh, $GLOBALS['wpdb']->rows[ ShopperGuard::LOCK . '7' ] );
	}

	public function testALockFromTheFirstVersionStillExpires(): void {
		$GLOBALS['wpdb']->rows[ ShopperGuard::LOCK . '7' ] = (string) ( time() + 60 );
		$this->assertNull( ShopperGuard::lock( 7 ) );
		$GLOBALS['wpdb']->rows[ ShopperGuard::LOCK . '7' ] = (string) ( time() - 60 );
		$this->assertNotNull( ShopperGuard::lock( 7 ) );
	}

	public function testAtNinetyNineStepsOnlyOneMoreIsAdmitted(): void {
		$today = ShopperGuard::STEPS . gmdate( 'Ymd' );
		$GLOBALS['wpdb']->rows[ $today ] = '99';
		// Two administrators reach the allowance at the same time.
		$admitted = array( ShopperGuard::reserveStep(), ShopperGuard::reserveStep() );
		$this->assertSame( array( true, false ), $admitted );
		$this->assertSame( '100', $GLOBALS['wpdb']->rows[ $today ] );
	}

	public function testANewDayStartsAtZeroAndDropsOldCounters(): void {
		$GLOBALS['wpdb']->rows[ ShopperGuard::STEPS . '20000101' ] = '100';
		$GLOBALS['wpdb']->rows['doorman_ai_settings']                = 'kept';
		$this->assertTrue( ShopperGuard::reserveStep() );
		$this->assertSame(
			array( 'doorman_ai_settings' => 'kept', ShopperGuard::STEPS . gmdate( 'Ymd' ) => '1' ),
			$GLOBALS['wpdb']->rows
		);
	}
}
