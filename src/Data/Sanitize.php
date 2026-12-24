<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Data;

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
		if ( ! is_scalar( $value ) ) {
			return '';
		}
		$text = wp_strip_all_tags( wp_check_invalid_utf8( (string) $value ) );

		return trim( (string) preg_replace( '/[^\P{C}\n\t]/u', '', str_replace( "\r\n", "\n", $text ) ) );
	}

	public static function url( mixed $value ): string {
		return is_scalar( $value ) ? esc_url_raw( trim( (string) $value ), array( 'http', 'https' ) ) : '';
	}
}
