<?php
/**
 * WordPress implementations of the core's platform interfaces.
 *
 * @package DoormanAi
 */

declare(strict_types=1);

namespace DoormanAi\WordPress;

defined( 'ABSPATH' ) || exit;

use DoormanAi\Core\Brain;
use DoormanAi\Core\Claude;
use DoormanAi\Core\ProviderCatalog;
use DoormanAi\Core\Cache;
use DoormanAi\Core\Db;
use DoormanAi\Core\Http;
use DoormanAi\Core\Knowledge;
use DoormanAi\Core\KnowledgeRules;

final class WpDb implements Db {

	public function prefix(): string {
		global $wpdb;
		return $wpdb->prefix . 'doormanai_';
	}

	public function run( string $sql, array $params = array() ) {
		global $wpdb;
		$suppress = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		$result = $wpdb->query( $this->prepare( $sql, $params ) );
		$wpdb->suppress_errors( $suppress );
		return $result;
	}

	public function all( string $sql, array $params = array() ): array {
		global $wpdb;
		// A failed read must not print an error into a JSON response.
		$suppress = $wpdb->suppress_errors( true );
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
		$rows = $wpdb->get_results( $this->prepare( $sql, $params ), ARRAY_A );
		$wpdb->suppress_errors( $suppress );
		return is_array( $rows ) ? $rows : array();
	}

	private function prepare( string $sql, array $params ): string {
		global $wpdb;
		if ( ! $params ) {
			return $sql;
		}
		// The core's SQL uses `?` placeholders and never a literal `%` or `?`.
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		return $wpdb->prepare( str_replace( '?', '%s', $sql ), $params );
	}
}

final class WpCache implements Cache {

	public function get( string $key ) {
		$value = get_transient( 'dai_' . $key );
		return false === $value ? null : $value;
	}

	public function set( string $key, $value, int $ttl ): void {
		set_transient( 'dai_' . $key, $value, $ttl );
	}
}

final class WpHttp implements Http {

	public function safeGet( string $url, int $max_bytes = 262144 ): ?array {
		// wp_safe_remote_get refuses loopback and private addresses, and unusual ports.
		$response = wp_safe_remote_get(
			$url,
			array(
				'redirection'         => 0,
				'timeout'             => 5,
				'limit_response_size' => $max_bytes,
				'headers'             => array( 'Accept' => 'application/json' ),
				'user-agent'          => 'DoormanAi/' . DOORMAN_AI_VERSION . '; ' . home_url( '/' ),
			)
		);
		return is_wp_error( $response ) ? null : array(
			'status' => (int) wp_remote_retrieve_response_code( $response ),
			'body'   => (string) wp_remote_retrieve_body( $response ),
		);
	}

	public function postJson( string $url, array $headers, array $json, int $timeout = 40 ): ?array {
		// The same transport handles the chat widget, personal agents and Mystery shopper.
		$claude = ProviderCatalog::ANTHROPIC_BASE . '/chat/completions' === $url;
		if ( $claude ) {
			$url = ProviderCatalog::ANTHROPIC_BASE . '/messages';
			$headers = array(
				'x-api-key'         => (string) preg_replace( '/^Bearer\s+/i', '', (string) ( $headers['Authorization'] ?? '' ) ),
				'anthropic-version' => '2026-10-21',
			);
			$json = Claude::request( $json );
		}
		$response = wp_remote_post(
			$url,
			array(
				'timeout' => $timeout,
				'redirection' => 0,
				'headers' => $headers + array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode( $json ),
			)
		);
		if ( is_wp_error( $response ) ) {
			return null;
		}
		$status = (int) wp_remote_retrieve_response_code( $response );
		$body   = (string) wp_remote_retrieve_body( $response );
		if ( $claude && 200 === $status ) {
			$raw    = json_decode( $body, true );
			$answer = is_array( $raw ) ? Claude::response( $raw, $body ) : null;
			if ( null === $answer ) {
				return null;
			}
			$body = wp_json_encode( $answer );
		}
		return array( 'status' => $status, 'body' => $body );
	}
}

/**
 * The site's public content: posts, pages, and products, plus what the owner wrote about the business.
 * Skips placeholder and empty pages, the pages the owner listed, and, when asked, pages outside the menus.
 */
final class WpKnowledge implements Knowledge {

	private const STOPWORDS = array( 'the', 'and', 'for', 'are', 'with', 'you', 'your', 'that', 'this', 'what', 'when', 'where', 'which', 'how', 'can', 'does', 'have', 'has', 'from', 'about', 'user', 'users', 'wants', 'want', 'would', 'like', 'please', 'personal', 'agent', 'words', 'own', 'their', 'they', 'them', 'there', 'who', 'why', 'will', 'was', 'were', 'not', 'but', 'any', 'all', 'les', 'des', 'une', 'est', 'pour', 'que', 'qui', 'dans', 'avec', 'sur', 'vous', 'votre' );

	/** Pages listed in the overview. */
	private const LISTED_PAGES = 30;

	/** @var array{ids:array<int,int>,paths:array<int,string>}|null */
	private ?array $skip = null;

	/** @var array<int,bool>|null Page ids in the site's menus. */
	private ?array $menuPages = null;

	/**
	 * @param array<string,mixed> $settings `business` (the owner's facts), `pages_scope` (`all` or `menus`),
	 *                                    `skip_pages` (one page per line).
	 */
	public function __construct( private array $settings = array(), private bool $preview = false ) {}

	public function overview(): string {
		$cached = $this->preview ? false : get_transient( 'dai_overview' );
		if ( is_string( $cached ) ) {
			return $cached;
		}
		$lines = array(
			'Name: ' . wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
			'Tagline: ' . wp_specialchars_decode( get_bloginfo( 'description' ), ENT_QUOTES ),
			'Address: ' . home_url( '/' ),
			'Language: ' . get_bloginfo( 'language' ),
		);
		$facts = KnowledgeRules::factsBlock( (string) ( $this->settings['business'] ?? '' ) );
		if ( '' !== $facts ) {
			$lines[] = $facts;
		}
		$front = (int) get_option( 'page_on_front' );
		$home  = $front ? get_post( $front ) : null;
		// The skip list and the demo-page check apply to the home page too.
		if ( $home && $this->readable( $home ) ) {
			$excerpt = self::excerpt( $home, 1200 );
			if ( '' !== $excerpt ) {
				$lines[] = 'Home page: ' . $excerpt;
			}
		}
		$pages = get_pages(
			array(
				'post_status' => 'publish',
				'sort_column' => 'menu_order,post_title',
				'number'      => 300,
			)
		);
		$listed = array();
		foreach ( $pages ?: array() as $page ) {
			if ( count( $listed ) >= self::LISTED_PAGES ) {
				break;
			}
			// An empty page, such as a contact page whose form never got added, is no place to send anyone.
			if ( '' !== $page->post_password || ! $this->readable( $page ) || ( (int) $page->ID !== $front && '' === trim( (string) $page->post_content ) ) ) {
				continue;
			}
			$listed[] = '- ' . get_the_title( $page ) . ': ' . get_permalink( $page );
		}
		if ( $listed ) {
			$lines[] = 'Pages:';
			$lines   = array_merge( $lines, $listed );
		}
		$overview = implode( "\n", $lines );
		if ( ! $this->preview ) {
			set_transient( 'dai_overview', $overview, 10 * MINUTE_IN_SECONDS );
		}
		return $overview;
	}

	public function search( string $query, int $limit = 4 ): array {
		$words = array();
		foreach ( preg_split( '/[^\p{L}\p{N}]+/u', mb_strtolower( $query ) ) ?: array() as $word ) {
			if ( mb_strlen( $word ) >= 3 && ! in_array( $word, self::STOPWORDS, true ) ) {
				$words[ $word ] = mb_strlen( $word );
			}
		}
		arsort( $words );
		$types = array_values( array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) ) );
		$score = array();
		// WordPress search needs every word to match, so search the strongest words one at a time and rank by hits.
		foreach ( array_slice( array_keys( $words ), 0, 5 ) as $word ) {
			$found = get_posts(
				array(
					's'                => $word,
					'post_type'        => $types,
					'post_status'      => 'publish',
					'has_password'     => false,
					'posts_per_page'   => 10,
					'post__not_in'     => $this->skip()['ids'],
					'fields'           => 'ids',
					'suppress_filters' => false,
				)
			);
			foreach ( $found as $rank => $post_id ) {
				$score[ $post_id ] = ( $score[ $post_id ] ?? 0 ) + 10 - $rank;
			}
		}
		arsort( $score );
		$pages = array();
		foreach ( array_keys( $score ) as $post_id ) {
			if ( count( $pages ) >= $limit ) {
				break;
			}
			$post = get_post( $post_id );
			if ( ! $post || ! $this->readable( $post ) ) {
				continue;
			}
			$excerpt = self::excerpt( $post, 1500 );
			if ( 'product' === $post->post_type && function_exists( 'wc_get_product' ) ) {
				$product = wc_get_product( $post_id );
				if ( $product && '' !== (string) $product->get_price() ) {
					$excerpt = 'Price: ' . $product->get_price() . ' ' . get_woocommerce_currency() . '. ' . ( $product->is_in_stock() ? 'In stock. ' : 'Out of stock. ' ) . $excerpt;
				}
			}
			if ( '' === $excerpt ) {
				continue;
			}
			$pages[] = array(
				'title'   => wp_specialchars_decode( get_the_title( $post ), ENT_QUOTES ),
				'url'     => (string) get_permalink( $post ),
				'excerpt' => $excerpt,
			);
		}
		return $pages;
	}

	/** Whether the assistant may read and link to this post or page. */
	private function readable( \WP_Post $post ): bool {
		$id   = (int) $post->ID;
		$skip = $this->skip();
		if ( in_array( $id, $skip['ids'], true ) ) {
			return false;
		}
		if ( $skip['paths'] && in_array( KnowledgeRules::path( (string) get_permalink( $post ) ), $skip['paths'], true ) ) {
			return false;
		}
		if ( KnowledgeRules::placeholder( $post->post_title . "\n" . wp_strip_all_tags( strip_shortcodes( $post->post_content ) ) ) ) {
			return false;
		}
		if ( 'page' !== $post->post_type || 'menus' !== KnowledgeRules::scope( (string) ( $this->settings['pages_scope'] ?? 'all' ) ) ) {
			return true;
		}
		if ( $id === (int) get_option( 'page_on_front' ) || $id === (int) get_option( 'page_for_posts' ) ) {
			return true;
		}
		$menu = $this->menuPages();
		// A site with no menus would otherwise have no pages at all.
		return ! $menu || isset( $menu[ $id ] );
	}

	/** @return array{ids:array<int,int>,paths:array<int,string>} */
	private function skip(): array {
		return $this->skip ??= KnowledgeRules::skipList( (string) ( $this->settings['skip_pages'] ?? '' ) );
	}

	/**
	 * Page ids linked from the site's menus: classic menus, and the Navigation blocks of block themes.
	 *
	 * @return array<int,bool>
	 */
	private function menuPages(): array {
		if ( null !== $this->menuPages ) {
			return $this->menuPages;
		}
		$ids = array();
		foreach ( wp_get_nav_menus() ?: array() as $menu ) {
			foreach ( wp_get_nav_menu_items( $menu->term_id ) ?: array() as $item ) {
				if ( 'page' === ( $item->object ?? '' ) && (int) $item->object_id > 0 ) {
					$ids[ (int) $item->object_id ] = true;
				}
			}
		}
		$navigations = get_posts(
			array(
				'post_type'      => 'wp_navigation',
				'post_status'    => 'publish',
				'posts_per_page' => 20,
			)
		);
		$seen = array();
		foreach ( $navigations as $navigation ) {
			$seen[ (int) $navigation->ID ] = true;
			self::navigationPages( parse_blocks( (string) $navigation->post_content ), $ids, $seen );
		}
		return $this->menuPages = $ids;
	}

	/**
	 * @param array<int,array<string,mixed>> $blocks
	 * @param array<int,bool>                $ids
	 * @param array<int,bool>                $seen Navigation posts already read, so a menu that points back to itself stops.
	 */
	private static function navigationPages( array $blocks, array &$ids, array &$seen ): void {
		foreach ( $blocks as $block ) {
			$attrs = is_array( $block['attrs'] ?? null ) ? $block['attrs'] : array();
			if ( 'page' === ( $attrs['type'] ?? '' ) && (int) ( $attrs['id'] ?? 0 ) > 0 ) {
				$ids[ (int) $attrs['id'] ] = true;
			}
			// A Navigation block can point to another menu by id instead of holding the links itself.
			$ref = (int) ( $attrs['ref'] ?? 0 );
			if ( $ref > 0 && ! isset( $seen[ $ref ] ) && count( $seen ) < 40 ) {
				$seen[ $ref ] = true;
				$menu         = get_post( $ref );
				if ( $menu && 'wp_navigation' === $menu->post_type && 'publish' === $menu->post_status ) {
					self::navigationPages( parse_blocks( (string) $menu->post_content ), $ids, $seen );
				}
			}
			if ( is_array( $block['innerBlocks'] ?? null ) ) {
				self::navigationPages( $block['innerBlocks'], $ids, $seen );
			}
		}
	}

	private static function excerpt( ?\WP_Post $post, int $length ): string {
		if ( ! $post || '' !== $post->post_password ) {
			return '';
		}
		$text = wp_strip_all_tags( strip_shortcodes( $post->post_excerpt . "\n" . $post->post_content ) );
		// A real page can still carry a demo section; its placeholder sentences say nothing about the business.
		$text = KnowledgeRules::withoutPlaceholder( $text );
		return mb_strlen( $text ) > $length ? mb_substr( $text, 0, $length ) . '…' : $text;
	}
}

/** Stops the brain after a daily number of replies, so an open endpoint can't run up the owner's bill. */
final class BudgetedBrain implements Brain {

	public function __construct( private Brain $inner, private Limits $limits, private int $daily ) {}

	public function reply( array $messages, array $context ): string {
		$bucket = 'replies_' . gmdate( 'Ymd' );
		if ( ! $this->limits->allow( $bucket, $this->daily, DAY_IN_SECONDS ) ) {
			return __( 'The assistant has answered as many questions as it can today. Please try again tomorrow, or use the contact page.', 'doorman-ai' );
		}
		try {
			return $this->inner->reply( $messages, $context );
		} catch ( \DoormanAi\Core\ProviderError $e ) {
			// No reply was written, so it doesn't count toward today's limit.
			$this->limits->giveBack( $bucket, DAY_IN_SECONDS );
			throw $e;
		}
	}
}

/** Simple counters with expiry. They are approximate under heavy concurrency, which is fine for abuse limits. */
final class Limits {

	public function __construct( private Cache $cache ) {}

	public function allow( string $bucket, int $limit, int $window ): bool {
		if ( $limit <= 0 ) {
			return false;
		}
		$count = (int) $this->cache->get( 'lim_' . $bucket );
		if ( $count >= $limit ) {
			return false;
		}
		$this->cache->set( 'lim_' . $bucket, $count + 1, $window );
		return true;
	}

	/** Undoes one allow() in the bucket, such as for work that failed before it cost anything. */
	public function giveBack( string $bucket, int $window ): void {
		$count = (int) $this->cache->get( 'lim_' . $bucket );
		if ( $count > 0 ) {
			$this->cache->set( 'lim_' . $bucket, $count - 1, $window );
		}
	}

	public function used( string $bucket ): int {
		return (int) $this->cache->get( 'lim_' . $bucket );
	}

	/** A bucket name for the visitor, without storing their IP address. */
	public static function visitor(): string {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return substr( hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) ), 0, 24 );
	}
}
