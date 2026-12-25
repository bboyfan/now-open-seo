<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Language-neutral text helpers. CJK characters count as one word and two
 * columns, so length checks hold for Chinese, Japanese and Korean copy.
 */
final class Text {

	private const CJK = '\p{Han}\p{Hiragana}\p{Katakana}\p{Hangul}';

	public static function clean( mixed $value ): ?string {
		if ( ! is_scalar( $value ) || is_bool( $value ) ) {
			return null;
		}
		$text = trim( (string) $value );

		return '' === $text ? null : $text;
	}

	public static function utf8( string $text ): string {
		if ( '' === $text || 1 === preg_match( '//u', $text ) ) {
			return $text;
		}
		if ( function_exists( 'mb_scrub' ) ) {
			return mb_scrub( $text, 'UTF-8' );
		}

		return iconv( 'UTF-8', 'UTF-8//IGNORE', $text ) ?: '';
	}

	/**
	 * Strip markup, script bodies and repeated whitespace.
	 */
	public static function plain( string $html ): string {
		$html = self::utf8( $html );
		$text = preg_replace( '#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $html ) ?? '';
		$text = preg_replace( '#<[^>]*>#', ' ', $text ) ?? '';
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		return trim( preg_replace( '/[\s\x{00A0}]+/u', ' ', self::utf8( $text ) ) ?? '' );
	}

	/**
	 * Display width in columns: CJK and full-width characters take two.
	 */
	public static function width( string $text ): int {
		$text = self::utf8( $text );
		$wide = preg_match_all( '/[' . self::CJK . '\x{3000}-\x{303F}\x{30FC}\x{FF00}-\x{FF60}\x{FFE0}-\x{FFE6}]/u', $text );

		return self::length( $text ) + (int) $wide;
	}

	public static function length( string $text ): int {
		return (int) preg_match_all( '/./us', self::utf8( $text ) );
	}

	public static function word_count( string $text ): int {
		$text  = self::utf8( $text );
		$cjk   = (int) preg_match_all( '/[' . self::CJK . ']/u', $text );
		$other = preg_replace( '/[' . self::CJK . ']/u', ' ', $text ) ?? '';

		return $cjk + (int) preg_match_all( "/[\p{L}\p{N}]+(?:['’\-][\p{L}\p{N}]+)*/u", $other );
	}

	/**
	 * Cut at a display width without splitting a character or a Latin word.
	 */
	public static function truncate( string $text, int $width ): string {
		$text = self::utf8( $text );
		if ( self::width( $text ) <= $width ) {
			return $text;
		}
		$out   = '';
		$used  = 0;
		$chars = preg_split( '//u', $text, -1, PREG_SPLIT_NO_EMPTY ) ?: array();
		$next  = '';
		foreach ( $chars as $char ) {
			$used += self::width( $char );
			if ( $used > $width - 1 ) {
				$next = $char;
				break;
			}
			$out .= $char;
		}
		$whole = $out;
		// Only trim the trailing Latin word when the cut landed inside it.
		if ( '' !== $next && 1 === preg_match( '/[\p{Latin}\p{N}]/u', $next ) ) {
			$whole = preg_replace( '/\s+[^\s' . self::CJK . ']*$/u', '', $out ) ?? $out;
		}

		return rtrim( '' === $whole ? $out : $whole, " \t\n\r,.;:、，。；：" ) . '…';
	}

	public static function lower( string $text ): string {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}
}
