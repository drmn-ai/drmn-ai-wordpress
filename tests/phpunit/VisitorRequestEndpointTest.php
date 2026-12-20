<?php
/**
 * The widget's request form endpoint: it takes requests only from this site's own pages, checks the fields,
 * emails the site owner, and stops after the daily limits.
 *
 * Copyright (C) 2026 Arnaud Budkiewicz
 */

declare(strict_types=1);

namespace DoormanAi\Tests;

use DoormanAi\WordPress\Plugin;
use DoormanAi\WordPress\Rest;
use DoormanAi\WordPress\VisitorRequests;
use PHPUnit\Framework\TestCase;

final class VisitorRequestEndpointTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['doorman_test_options']    = array(
			Plugin::OPTION => array(
				'chat_enabled'     => 1,
				'requests_enabled' => 1,
				'requests_email'   => 'owner@example.com',
			),
			'admin_email'  => 'admin@example.com',
		);
		$GLOBALS['doorman_test_transients'] = array();
		$GLOBALS['doorman_test_mail']       = array();
		$_SERVER['REMOTE_ADDR']             = '203.0.113.9';
	}

	public function testAGoodRequestIsEmailedToTheOwnerAndKept(): void {
		$response = $this->send( $this->form() );

		$this->assertSame( 200, $response->get_status() );
		$this->assertTrue( $response->get_data()['ok'] );
		$this->assertSame( 'no-store', $response->headers['Cache-Control'] );
		$this->assertCount( 1, $GLOBALS['doorman_test_mail'] );
		$this->assertSame( 'owner@example.com', $GLOBALS['doorman_test_mail'][0]['to'] );
		$this->assertStringContainsString( 'A tune-up', $GLOBALS['doorman_test_mail'][0]['message'] );
		$this->assertSame( 'Ada', ( new VisitorRequests( new Plugin() ) )->recent()[0]['name'] );
	}

	public function testAnotherSitesPageIsTurnedAway(): void {
		$response = $this->send( $this->form(), 'https://elsewhere.example' );
		$this->assertSame( 403, $response->get_status() );
		$this->assertSame( array(), $GLOBALS['doorman_test_mail'] );
	}

	public function testANameAndAWayToReplyAreNeeded(): void {
		$this->assertSame( 400, $this->send( array( 'name' => '', 'contact' => 'ada@example.com' ) )->get_status() );
		$this->assertSame( 400, $this->send( array( 'name' => 'Ada', 'contact' => 'call me' ) )->get_status() );
		$this->assertSame( array(), $GLOBALS['doorman_test_mail'] );
	}

	public function testTurnedOffRequestsAreNotTaken(): void {
		$GLOBALS['doorman_test_options'][ Plugin::OPTION ]['requests_enabled'] = 0;
		$this->assertSame( 404, $this->send( $this->form() )->get_status() );
	}

	public function testOneVisitorSendsAtMostThreeADay(): void {
		for ( $i = 0; $i < 3; $i++ ) {
			$this->assertSame( 200, $this->send( $this->form() )->get_status() );
		}
		$this->assertSame( 429, $this->send( $this->form() )->get_status() );
		$this->assertCount( 3, $GLOBALS['doorman_test_mail'] );
		$this->assertCount( 3, ( new VisitorRequests( new Plugin() ) )->recent(), 'later requests are added to the kept list' );
	}

	/** @param array<string,string> $fields */
	private function send( array $fields, string $origin = 'https://shop.example' ): \WP_REST_Response {
		$request = new \WP_REST_Request( $fields, array( 'origin' => $origin ) );
		return ( new Rest( new Plugin() ) )->visitorRequest( $request );
	}

	/** @return array<string,string> */
	private function form(): array {
		return array(
			'name'    => 'Ada',
			'contact' => 'ada@example.com',
			'topic'   => 'A tune-up',
			'when'    => 'Saturday morning',
			'notes'   => '',
		);
	}
}
