<?php
/**
 * Runs the core unit tests with no WordPress and no PHPUnit: php tests/run.php
 */

declare(strict_types=1);

// The plugin files refuse to load unless WordPress defined this. The unit tests have no WordPress.
if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}

// Core uses a few WordPress helpers that behave like PHP's own on PHP 8.1 and later.
if ( ! function_exists( 'wp_parse_url' ) ) {
	function wp_parse_url( string $url, int $component = -1 ) {
		return parse_url( $url, $component ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
	}
}
if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( string $text, bool $remove_breaks = false ): string {
		$text = (string) preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', $text );
		$text = strip_tags( $text ); // phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags
		return trim( $remove_breaks ? (string) preg_replace( '/[\r\n\t ]+/', ' ', $text ) : $text );
	}
}

require dirname( __DIR__ ) . '/src/autoload.php';

$failures = 0;
$count    = 0;

function check( bool $ok, string $name ): void {
	global $failures, $count;
	++$count;
	if ( ! $ok ) {
		++$failures;
		fwrite( STDERR, "FAIL: {$name}\n" );
	}
}

foreach ( glob( __DIR__ . '/*Test.php' ) as $file ) {
	require $file;
}

echo "{$count} checks, {$failures} failed\n";
exit( $failures ? 1 : 0 );
