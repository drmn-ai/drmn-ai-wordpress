<?php
/**
 * Observe the disappearance of one exact, previously advertised chat model.
 *
 * Catalog absence is not an outage, a retirement notice, or a recommendation
 * to switch. Only complete raw lists are evidence; a filtered UI list is not.
 *
 * @package DoormanAi
 */

declare(strict_types=1);

namespace DoormanAi\Core;

defined( 'ABSPATH' ) || exit;

final class CatalogModelHealth {

	/** Match only the official chat endpoints whose catalogs are read by this plugin. */
	public static function provider( string $base ): string {
		return match ( rtrim( $base, '/' ) ) {
			ProviderCatalog::XAI_BASE    => 'xai',
			ProviderCatalog::OPENAI_BASE => 'openai',
			ProviderCatalog::GEMINI_BASE => 'gemini',
			default => '',
		};
	}

	/**
	 * True/false only when the entire catalog could be inspected. Null means
	 * no new evidence (custom, malformed, empty, paginated, or unsuccessful).
	 *
	 * @param array<string,mixed> $answer Raw successful model response or an empty array on error.
	 */
	public static function sees( string $provider, string $model, array $answer ): ?bool {
		if ( '' === $model || ! in_array( $provider, array( 'openai', 'xai', 'gemini' ), true ) ) {
			return null;
		}
		foreach ( array( 'has_more', 'nextPageToken', 'next_page_token', 'next_cursor', 'next' ) as $cursor ) {
			if ( ! empty( $answer[ $cursor ] ) ) {
				return null;
			}
		}
		if ( isset( $answer['error'] ) ) {
			return null;
		}
		$gemini = 'gemini' === $provider;
		$rows   = $answer[ $gemini ? 'models' : 'data' ] ?? null;
		if ( ! is_array( $rows ) || ! $rows || ! array_is_list( $rows ) ) {
			return null;
		}
		$found = false;
		foreach ( $rows as $row ) {
			$id = is_array( $row ) ? ( $row[ $gemini ? 'name' : 'id' ] ?? '' ) : '';
			if ( ! is_string( $id ) || '' === $id || ( $gemini && ! str_starts_with( $id, 'models/' ) ) ) {
				return null;
			}
			$normalized = $gemini ? substr( $id, strlen( 'models/' ) ) : $id;
			// A saved alias that the list gives beside a versioned id is still advertised.
			$aliases = ! $gemini && is_array( $row['aliases'] ?? null ) ? $row['aliases'] : array();
			if ( $model === $normalized || ( $gemini && $model === $id ) || in_array( $model, $aliases, true ) ) {
				$found = true;
			}
		}
		return $found;
	}

	/** Preserve the last known observation if this refresh provided no evidence. */
	public static function next( string $previous, ?bool $observed ): string {
		$previous = in_array( $previous, array( 'unseen', 'present', 'missing' ), true ) ? $previous : 'unseen';
		if ( null === $observed ) {
			return $previous;
		}
		if ( $observed ) {
			return 'present';
		}
		return 'unseen' === $previous ? 'unseen' : 'missing';
	}
}
