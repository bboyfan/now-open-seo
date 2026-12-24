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

	/**
	 * Strip markup, script bodies and repeated whitespace.
	 */
	public static function plain( string $html ): string {
		$text = preg_replace( '#<(script|style)\b[^>]*>.*?</\1>#is', ' ', $html ) ?? '';
		$text = preg_replace( '#<[^>]*>#', ' ', $text ) ?? '';
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );

		return trim( preg_replace( '/[\s\x{00A0}]+/u', ' ', $text ) ?? '' );
	}

	/**
	 * Display width in columns: CJK and full-width characters take two.
	 */
	public static function width( string $text ): int {
		$wide = preg_match_all( '/[' . self::CJK . '\x{3000}-\x{303F}\x{FF00}-\x{FF60}]/u', $text );

		return self::length( $text ) + (int) $wide;
	}

	public static function length( string $text ): int {
		return (int) preg_match_all( '/./us', $text );
	}

	public static function word_count( string $text ): int {
		$cjk   = (int) preg_match_all( '/[' . self::CJK . ']/u', $text );
		$other = preg_replace( '/[' . self::CJK . ']/u', ' ', $text ) ?? '';

		return $cjk + (int) preg_match_all( "/[\p{L}\p{N}]+(?:['’\-][\p{L}\p{N}]+)*/u", $other );
	}

	/**
	 * Cut at a display width without splitting a character or a Latin word.
	 */
	public static function truncate( string $text, int $width ): string {
		if ( self::width( $text ) <= $width ) {
			return $text;
		}
		$out  = '';
		$used = 0;
		foreach ( preg_split( '//u', $text, -1, PREG_SPLIT_NO_EMPTY ) as $char ) {
			$used += self::width( $char );
			if ( $used > $width - 1 ) {
				break;
			}
			$out .= $char;
		}
		$whole = preg_replace( '/\s+[^\s' . self::CJK . ']*$/u', '', $out ) ?? $out;

		return rtrim( '' === $whole ? $out : $whole, " \t\n\r,.;:、，。；：" ) . '…';
	}

	public static function lower( string $text ): string {
		return function_exists( 'mb_strtolower' ) ? mb_strtolower( $text, 'UTF-8' ) : strtolower( $text );
	}
}
