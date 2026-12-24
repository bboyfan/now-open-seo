<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Rules for URLs that are published to search engines and social networks.
 */
final class Url {

	private const SIGNED_QUERY_KEY = '/^(?:x-amz-.+|x-goog-.+|signature|token|expires|policy|key-pair-id|googleaccessid)$/i';

	/**
	 * Return the value when it is an absolute http(s) URL without credentials.
	 */
	public static function http( mixed $value ): ?string {
		$url = Text::clean( $value );
		if ( null === $url || preg_match( '/[\x00-\x20\x7f\\\\]/', $url ) ) {
			return null;
		}
		$parts = parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Domain code runs without WordPress.
		if ( ! is_array( $parts ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return null;
		}

		return in_array( strtolower( $parts['scheme'] ?? '' ), array( 'http', 'https' ), true ) ? $url : null;
	}

	public static function origin( string $url ): ?string {
		if ( null === self::http( $url ) ) {
			return null;
		}
		$parts = parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url

		return strtolower( $parts['scheme'] . '://' . $parts['host'] ) . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
	}

	/**
	 * Social images must be stable public URLs: site-relative paths resolve
	 * against the site origin, and expiring signed URLs are dropped. A site on
	 * HTTPS never publishes an HTTP image.
	 */
	public static function public_image( mixed $value, string $origin ): ?string {
		$raw  = Text::clean( $value );
		$base = self::origin( $origin );
		if ( null === $raw || null === $base || str_starts_with( $raw, '//' ) ) {
			return null;
		}
		$url = self::http( str_starts_with( $raw, '/' ) ? $base . $raw : $raw );
		if ( null === $url || ( str_starts_with( $base, 'https:' ) && 0 !== stripos( $url, 'https:' ) ) ) {
			return null;
		}
		$url = explode( '#', $url, 2 )[0];
		parse_str( (string) parse_url( $url, PHP_URL_QUERY ), $query ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		foreach ( array_keys( $query ) as $key ) {
			if ( preg_match( self::SIGNED_QUERY_KEY, (string) $key ) ) {
				return null;
			}
		}

		return $url;
	}
}
