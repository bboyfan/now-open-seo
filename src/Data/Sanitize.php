<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Data;

use NowOpenSeo\Domain\Url;

defined( 'ABSPATH' ) || exit;

/**
 * sanitize_text_field() deletes percent-encoded pairs, which would corrupt
 * template variables such as %%date%% and non-Latin URLs. These do not.
 */
final class Sanitize {

	public static function line( mixed $value ): string {
		return trim( (string) preg_replace( '/[\r\n\t ]+/', ' ', self::lines( $value ) ) );
	}

	public static function lines( mixed $value ): string {
		if ( ! is_scalar( $value ) || is_bool( $value ) ) {
			return '';
		}
		$text = wp_strip_all_tags( wp_check_invalid_utf8( (string) $value ) );
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );

		return trim( (string) preg_replace( '/[^\P{C}\n\t]/u', '', $text ) );
	}

	/**
	 * Only accept genuine absolute http(s) URLs without credentials; never
	 * prepend "http://" to plain text like esc_url_raw() does on its own.
	 */
	public static function url( mixed $value ): string {
		$valid = Url::http( $value );

		return null === $valid ? '' : esc_url_raw( $valid, array( 'http', 'https' ) );
	}
}
