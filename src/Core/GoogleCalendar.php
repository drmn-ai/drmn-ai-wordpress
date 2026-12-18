<?php
/**
 * The few Google Calendar calls booking needs: sign-in, busy times, and adding an event.
 *
 * Copyright (C) 2026 Arnaud Budkiewicz
 *
 * @package DoormanAi
 */

declare(strict_types=1);

namespace DoormanAi\Core;

defined( 'ABSPATH' ) || exit;

/**
 * The site owner connects their own Google account once, with an OAuth client they create in
 * Google Cloud. The plugin keeps only the refresh token, and asks for these scopes:
 * free/busy (never event details), adding events, and the account's email to show who is connected.
 */
final class GoogleCalendar {

	public const SCOPES = 'openid email https://www.googleapis.com/auth/calendar.freebusy https://www.googleapis.com/auth/calendar.events';

	private const AUTH  = 'https://accounts.google.com/o/oauth2/v2/auth';
	private const TOKEN = 'https://oauth2.googleapis.com/token';
	private const API   = 'https://www.googleapis.com/calendar/v3/';

	/**
	 * @param \Closure(string,string,array<string,string>,?string):(array{status:int,body:string}|null) $send
	 *        Makes one HTTPS request: method, address, headers, body.
	 */
	private bool $refused = false;

	public function __construct( private string $clientId, private string $clientSecret, private string $redirect, private \Closure $send ) {}

	public function ready(): bool {
		return '' !== $this->clientId && '' !== $this->clientSecret;
	}

	/** Where to send the site owner to allow access. `$state` comes back on the redirect. */
	public function authUrl( string $state ): string {
		return self::AUTH . '?' . http_build_query(
			array(
				'client_id'              => $this->clientId,
				'redirect_uri'           => $this->redirect,
				'response_type'          => 'code',
				'scope'                  => self::SCOPES,
				'access_type'            => 'offline',
				'prompt'                 => 'consent',
				'include_granted_scopes' => 'true',
				'state'                  => $state,
			),
			'',
			'&',
			PHP_QUERY_RFC3986
		);
	}

	/**
	 * Trades the code from the redirect for tokens.
	 *
	 * @return array{refresh:string,access:string,expires:int,email:string,scopes:string}|null
	 */
	public function exchange( string $code ): ?array {
		$data = $this->token(
			array(
				'code'          => $code,
				'client_id'     => $this->clientId,
				'client_secret' => $this->clientSecret,
				'redirect_uri'  => $this->redirect,
				'grant_type'    => 'authorization_code',
			)
		);
		if ( null === $data || ! is_string( $data['refresh_token'] ?? null ) || '' === $data['refresh_token'] ) {
			return null;
		}
		return array(
			'refresh' => $data['refresh_token'],
			'access'  => (string) ( $data['access_token'] ?? '' ),
			'expires' => (int) ( $data['expires_in'] ?? 0 ),
			'email'   => self::emailFromIdToken( (string) ( $data['id_token'] ?? '' ) ),
			'scopes'  => (string) ( $data['scope'] ?? '' ),
		);
	}

	/**
	 * A fresh access token from the stored refresh token.
	 *
	 * @return array{access:string,expires:int}|null Null when no token came back. refused() then says whether
	 *                                             Google turned the refresh token down for good, or the call only failed.
	 */
	public function refresh( string $refresh ): ?array {
		$this->refused = false;
		$data          = $this->token(
			array(
				'refresh_token' => $refresh,
				'client_id'     => $this->clientId,
				'client_secret' => $this->clientSecret,
				'grant_type'    => 'refresh_token',
			)
		);
		if ( null === $data || ! is_string( $data['access_token'] ?? null ) || '' === $data['access_token'] ) {
			return null;
		}
		return array(
			'access'  => $data['access_token'],
			'expires' => (int) ( $data['expires_in'] ?? 0 ),
		);
	}

	/**
	 * Busy times on the calendar between two timestamps. Only start and end come back, never what the events are.
	 *
	 * @return array<int,array{0:int,1:int}>|null Null when the calendar could not be read.
	 */
	public function busy( string $access, string $calendar, int $from, int $to ): ?array {
		$res = ( $this->send )(
			'POST',
			self::API . 'freeBusy',
			array(
				'Authorization' => 'Bearer ' . $access,
				'Content-Type'  => 'application/json',
			),
			(string) json_encode(
				array(
					'timeMin' => gmdate( 'Y-m-d\TH:i:s\Z', $from ),
					'timeMax' => gmdate( 'Y-m-d\TH:i:s\Z', $to ),
					'items'   => array( array( 'id' => $calendar ) ),
				)
			)
		);
		if ( null === $res || 200 !== $res['status'] ) {
			return null;
		}
		$data = json_decode( $res['body'], true );
		$all  = is_array( $data['calendars'] ?? null ) ? $data['calendars'] : array();
		$cal  = is_array( $all[ $calendar ] ?? null ) ? $all[ $calendar ] : null;
		if ( null === $cal && 1 === count( $all ) && is_array( reset( $all ) ) ) {
			// Asked for one calendar, so a single answer is that calendar, whatever id Google filed it under
			// (for example the account's address in place of "primary").
			$cal = reset( $all );
		}
		if ( null === $cal || ! empty( $cal['errors'] ) ) {
			return null;
		}
		$out = array();
		foreach ( is_array( $cal['busy'] ?? null ) ? $cal['busy'] : array() as $range ) {
			$start = strtotime( (string) ( $range['start'] ?? '' ) );
			$end   = strtotime( (string) ( $range['end'] ?? '' ) );
			if ( false !== $start && false !== $end && $end > $start ) {
				$out[] = array( $start, $end );
			}
		}
		return $out;
	}

	/**
	 * Adds an event and emails the invitation to its guests.
	 *
	 * @param array<string,mixed> $event A Calendar API event resource.
	 * @return array{id:string,link:string}|null
	 */
	public function insert( string $access, string $calendar, array $event ): ?array {
		$res = ( $this->send )(
			'POST',
			self::API . 'calendars/' . rawurlencode( $calendar ) . '/events?sendUpdates=all',
			array(
				'Authorization' => 'Bearer ' . $access,
				'Content-Type'  => 'application/json',
			),
			(string) json_encode( $event, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE )
		);
		if ( null === $res || ( 200 !== $res['status'] && 201 !== $res['status'] ) ) {
			return null;
		}
		$data = json_decode( $res['body'], true );
		if ( ! is_array( $data ) || ! is_string( $data['id'] ?? null ) ) {
			return null;
		}
		return array(
			'id'   => $data['id'],
			'link' => is_string( $data['htmlLink'] ?? null ) ? $data['htmlLink'] : '',
		);
	}

	/** Asks Google to drop the access, when the owner disconnects. */
	public function revoke( string $token ): bool {
		$res = ( $this->send )(
			'POST',
			'https://oauth2.googleapis.com/revoke',
			array( 'Content-Type' => 'application/x-www-form-urlencoded' ),
			http_build_query( array( 'token' => $token ) )
		);
		return null !== $res && 200 === $res['status'];
	}

	/**
	 * The email in an ID token that came straight from Google's token endpoint over HTTPS.
	 * Used only to show which account is connected, so the signature is not checked here.
	 */
	public static function emailFromIdToken( string $jwt ): string {
		$parts = explode( '.', $jwt );
		if ( 3 !== count( $parts ) ) {
			return '';
		}
		$json = base64_decode( strtr( $parts[1], '-_', '+/' ), true );
		$data = is_string( $json ) ? json_decode( $json, true ) : null;
		$mail = is_array( $data ) && is_string( $data['email'] ?? null ) ? $data['email'] : '';
		return filter_var( $mail, FILTER_VALIDATE_EMAIL ) ? $mail : '';
	}

	/**
	 * @param array<string,string> $fields
	 * @return array<string,mixed>|null
	 */
	private function token( array $fields ): ?array {
		$res = ( $this->send )(
			'POST',
			self::TOKEN,
			array( 'Content-Type' => 'application/x-www-form-urlencoded' ),
			http_build_query( $fields )
		);
		if ( null === $res ) {
			return null;
		}
		if ( 200 !== $res['status'] ) {
			$this->refused = self::isRefusal( $res['status'], $res['body'] );
			return null;
		}
		$data = json_decode( $res['body'], true );
		return is_array( $data ) ? $data : null;
	}

	/**
	 * True when the last refresh() was turned down for good: the refresh token was revoked or ran out, or the
	 * client was deleted. A timeout, a 5xx, or a rate limit is not a refusal; the next try may work.
	 */
	public function refused(): bool {
		return $this->refused;
	}

	/** Google's token endpoint answers a dead grant or client with 400 or 401 and an OAuth error code. */
	public static function isRefusal( int $status, string $body ): bool {
		if ( 400 !== $status && 401 !== $status ) {
			return false;
		}
		$data  = json_decode( $body, true );
		$error = is_array( $data ) && is_string( $data['error'] ?? null ) ? $data['error'] : '';
		return in_array( $error, array( 'invalid_grant', 'invalid_client', 'unauthorized_client' ), true );
	}
}
