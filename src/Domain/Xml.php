<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Domain;

defined( 'ABSPATH' ) || exit;

final class Xml {

	/**
	 * Drop characters forbidden by XML 1.0 after scrubbing broken UTF-8.
	 */
	public static function clean( string $value ): string {
		$value = Text::utf8( $value );

		return preg_replace( '/[^\x{9}\x{A}\x{D}\x{20}-\x{7E}\x{85}\x{A0}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $value ) ?? '';
	}

	/**
	 * Escape text for XML 1.0 and drop characters the format forbids.
	 */
	public static function escape( string $value ): string {
		return htmlspecialchars( self::clean( $value ), ENT_QUOTES | ENT_XML1, 'UTF-8' );
	}

	/**
	 * One element, or '' when the value is empty.
	 */
	public static function element( string $name, ?string $value ): string {
		return null === $value || '' === $value ? '' : "<{$name}>" . self::escape( $value ) . "</{$name}>\n";
	}
}
