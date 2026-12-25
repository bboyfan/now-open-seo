<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Domain\Crawl;

defined( 'ABSPATH' ) || exit;

/**
 * Lightweight pure-PHP HTML to Markdown converter for agent content negotiation.
 */
final class Markdown {

	public static function from_html( string $html ): string {
		$text = (string) preg_replace( '#<(script|style)\b[^>]*>.*?</\1>#is', '', $html );
		$text = (string) preg_replace_callback(
			'#<h([1-6])\b[^>]*>(.*?)</h\1>#is',
			static fn( array $m ): string => "\n\n" . str_repeat( '#', (int) $m[1] ) . ' ' . trim( self::strip_tags( $m[2] ) ) . "\n\n",
			$text
		);
		$text = (string) preg_replace( '#<(strong|b)\b[^>]*>(.*?)</\1>#is', '**$2**', $text );
		$text = (string) preg_replace( '#<(em|i)\b[^>]*>(.*?)</\1>#is', '*$2*', $text );
		$text = (string) preg_replace( '#<pre\b[^>]*><code\b[^>]*>(.*?)</code></pre>#is', "\n\n```\n$1\n```\n\n", $text );
		$text = (string) preg_replace( '#<code\b[^>]*>(.*?)</code>#is', '`$1`', $text );
		$text = (string) preg_replace_callback(
			'#<a\b[^>]*href=["\']([^"\']+)["\'][^>]*>(.*?)</a>#is',
			static function ( array $m ): string {
				$url   = trim( $m[1] );
				$label = trim( self::strip_tags( $m[2] ) );
				if ( '' === $label ) {
					return '';
				}
				return 1 === preg_match( '/^(?:https?|mailto):/i', $url ) ? "[{$label}]({$url})" : $label;
			},
			$text
		);
		$text = (string) preg_replace( '#<hr\b[^>]*/?>#i', "\n\n---\n\n", $text );
		$text = (string) preg_replace( '#<br\b[^>]*/?>#i', "\n", $text );
		$text = (string) preg_replace( '#<li\b[^>]*>(.*?)</li>#is', "- $1\n", $text );
		$text = (string) preg_replace( '#</?(?:ul|ol|p|div|blockquote|section|article)\b[^>]*>#i', "\n\n", $text );
		$text = self::strip_tags( $text );
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$text = (string) preg_replace( "/\r\n?/", "\n", $text );
		$text = (string) preg_replace( "/\n{3,}/", "\n\n", $text );

		return trim( $text );
	}

	private static function strip_tags( string $input ): string {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Domain layer is pure PHP.
		return strip_tags( $input );
	}
}
