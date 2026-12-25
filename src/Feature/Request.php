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
		// Compared and escaped by callers; sanitizing here would alter encoded paths.
		return isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
	}
}
