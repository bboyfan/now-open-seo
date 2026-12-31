<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Feature;

use NowOpenSeo\Domain\Url;

defined( 'ABSPATH' ) || exit;

final class Request {

	/**
	 * Path of the current request relative to the home URL, starting with "/".
	 */
	public static function path(): string {
		$path = explode( '?', self::uri(), 2 )[0];
		$home = rtrim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
		if ( '' !== $home && ( $path === $home || str_starts_with( $path, $home . '/' ) ) ) {
			$path = substr( $path, strlen( $home ) );
		}

		return '/' . ltrim( $path, '/' );
	}

	public static function query(): string {
		return explode( '?', self::uri(), 2 )[1] ?? '';
	}

	/**
	 * The path and query of a URL on this site, relative to the home URL.
	 */
	public static function relative( string $url ): string {
		$relative = Url::relative( $url, home_url( '/' ) );
		if ( null !== $relative ) {
			return explode( '#', $relative, 2 )[0];
		}

		return '/' . ltrim( explode( '#', $url, 2 )[0], '/' );
	}

	private static function uri(): string {
		if ( ! isset( $_SERVER['REQUEST_URI'] ) || ! is_string( $_SERVER['REQUEST_URI'] ) ) {
			return '/';
		}
		// Validate the request target without stripping percent escapes or changing query separators.
		$uri = wp_check_invalid_utf8( wp_unslash( $_SERVER['REQUEST_URI'] ) ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated below.

		return 1 === preg_match( '~^/[^\x00-\x20\x7F<>"#\x5C]*\z~', $uri ) ? $uri : '/';
	}
}
