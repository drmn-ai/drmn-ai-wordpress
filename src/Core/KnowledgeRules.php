<?php
/**
 * Which pages the assistant reads, and the site owner's own facts.
 *
 * Copyright (C) 2026 Arnaud Budkiewicz
 *
 * @package DoormanAi
 */

declare(strict_types=1);

namespace DoormanAi\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Which of a site's pages the assistant reads, and the facts the site owner writes for it.
 *
 * Many sites still carry the demo pages their theme installed: lorem ipsum, "Welcome to …",
 * sample pricing tables. Read as site information, those crowd out the real pages and the
 * assistant answers from them, or links to them. These rules keep them out.
 */
final class KnowledgeRules {

	/** The longest list of pages to skip that is read, in lines. */
	private const MAX_SKIP_LINES = 300;

	/** The longest owner's text kept, in characters. */
	public const MAX_FACTS = 8000;

	/** Words that only placeholder text uses. */
	private const PLACEHOLDER = '/\blorem\s+ipsum\b|\bdolor\s+sit\s+amet\b/i';

	/** Less of the site's own words than this, once placeholder sentences are gone, makes a placeholder page. */
	private const MIN_REAL_TEXT = 200;

	/**
	 * True when the text is mostly theme or builder placeholder copy rather than the site's own words.
	 * A real page that still carries one demo section keeps its real part, so it is not a placeholder.
	 */
	public static function placeholder( string $text ): bool {
		if ( 1 !== preg_match( self::PLACEHOLDER, $text ) ) {
			return false;
		}
		return mb_strlen( self::withoutPlaceholder( $text ) ) < self::MIN_REAL_TEXT;
	}

	/** The text with every sentence or line of placeholder copy taken out, spaces collapsed. */
	public static function withoutPlaceholder( string $text ): string {
		$parts = preg_split( '/(?<=[.!?])\s+|\R/u', $text ) ?: array();
		$keep  = array();
		foreach ( $parts as $part ) {
			if ( 1 !== preg_match( self::PLACEHOLDER, $part ) ) {
				$keep[] = $part;
			}
		}
		return trim( (string) preg_replace( '/\s+/u', ' ', implode( ' ', $keep ) ) );
	}

	/**
	 * The pages the owner listed to skip, one per line: a page or post id, an address on the site,
	 * or a path such as /home-classic/. Blank lines and lines starting with # are ignored.
	 *
	 * @return array{ids:array<int,int>,paths:array<int,string>}
	 */
	public static function skipList( string $raw ): array {
		$ids   = array();
		$paths = array();
		$lines = array_slice( preg_split( '/\R/u', $raw ) ?: array(), 0, self::MAX_SKIP_LINES );
		foreach ( $lines as $line ) {
			$line = trim( $line );
			if ( '' === $line || str_starts_with( $line, '#' ) ) {
				continue;
			}
			if ( 1 === preg_match( '/^\d{1,19}$/', $line ) ) {
				$ids[ (int) $line ] = (int) $line;
				continue;
			}
			$path = self::path( $line );
			if ( '' !== $path ) {
				$paths[ $path ] = $path;
			}
		}
		return array(
			'ids'   => array_values( $ids ),
			'paths' => array_values( $paths ),
		);
	}

	/**
	 * The path of an address or a bare path, lower case, decoded, with one slash at each end,
	 * so /about/, about and https://example.org/about compare equal. Empty for the home page.
	 */
	public static function path( string $address ): string {
		$address = trim( $address );
		if ( preg_match( '#^[a-z][a-z0-9+.-]*://#i', $address ) ) {
			$address = (string) wp_parse_url( $address, PHP_URL_PATH );
		} else {
			$address = (string) preg_replace( '/[?#].*$/s', '', $address );
		}
		$address = trim( mb_strtolower( rawurldecode( $address ) ), "/ \t" );
		return '' === $address ? '' : '/' . $address . '/';
	}

	/**
	 * The owner's facts as a block of the site information, or empty when there are none.
	 * They come first, ahead of the pages, because they are the most current.
	 */
	public static function factsBlock( string $facts ): string {
		$facts = trim( $facts );
		if ( '' === $facts ) {
			return '';
		}
		return "About the business, written by the site owner (most current; prefer it over the pages):\n" . mb_substr( $facts, 0, self::MAX_FACTS );
	}

	/** `all` or `menus`; anything else is `all`. */
	public static function scope( string $value ): string {
		return 'menus' === strtolower( trim( $value ) ) ? 'menus' : 'all';
	}
}
