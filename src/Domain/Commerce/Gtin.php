<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Domain\Commerce;

defined( 'ABSPATH' ) || exit;

/**
 * GTIN-8/12/13/14 validation with the GS1 check digit. Restricted-circulation
 * and coupon prefixes are rejected because they are not globally unique.
 */
final class Gtin {

	public static function is_valid( string $value ): bool {
		if ( ! preg_match( '/^(?:\d{8}|\d{12,14})$/', $value ) || 0 === (int) substr( $value, 0, -1 ) ) {
			return false;
		}
		$sum = 0;
		foreach ( array_reverse( str_split( substr( $value, 0, -1 ) ) ) as $index => $digit ) {
			$sum += (int) $digit * ( 0 === $index % 2 ? 3 : 1 );
		}
		if ( ( 10 - $sum % 10 ) % 10 !== (int) substr( $value, -1 ) ) {
			return false;
		}
		if ( 8 === strlen( $value ) ) {
			return ! str_starts_with( $value, '0' ) && ! str_starts_with( $value, '2' );
		}
		$prefix = (int) substr( str_pad( $value, 14, '0', STR_PAD_LEFT ), 1, 3 );

		return ! ( ( $prefix >= 20 && $prefix <= 29 ) || ( $prefix >= 40 && $prefix <= 59 ) || ( $prefix >= 200 && $prefix <= 299 ) || $prefix >= 980 );
	}
}
