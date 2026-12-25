<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Domain;

defined( 'ABSPATH' ) || exit;

/**
 * Rules for URLs. Any host the site uses is valid; only images, which search
 * engines and social networks fetch, need a public one.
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
		$parts  = parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		$scheme = strtolower( $parts['scheme'] );
		$port   = $parts['port'] ?? null;
		if ( ( 'http' === $scheme && 80 === $port ) || ( 'https' === $scheme && 443 === $port ) ) {
			$port = null;
		}

		return $scheme . '://' . strtolower( $parts['host'] ) . ( null !== $port ? ':' . $port : '' );
	}

	/**
	 * Convert a URL belonging to the site into its site-relative path (with
	 * query and fragment), or null when it points to another host.
	 */
	public static function relative( string $url, string $home ): ?string {
		$url  = Text::clean( $url );
		$home = self::http( $home );
		if ( null === $url || null === $home ) {
			return null;
		}
		$target = parse_url( $url ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		$base   = parse_url( $home ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url
		if ( ! is_array( $target ) || ! is_array( $base ) || empty( $target['host'] ) || empty( $base['host'] ) ) {
			return null;
		}
		if ( strtolower( $target['host'] ) !== strtolower( $base['host'] ) ) {
			return null;
		}
		$target_port = $target['port'] ?? ( 'https' === strtolower( $target['scheme'] ?? '' ) ? 443 : 80 );
		$base_port   = $base['port'] ?? ( 'https' === strtolower( $base['scheme'] ?? '' ) ? 443 : 80 );
		if ( $target_port !== $base_port && ( isset( $target['port'] ) || isset( $base['port'] ) ) ) {
			return null;
		}
		$base_path   = rtrim( $base['path'] ?? '', '/' );
		$target_path = $target['path'] ?? '/';
		if ( '' !== $base_path ) {
			if ( $target_path !== $base_path && ! str_starts_with( $target_path, $base_path . '/' ) ) {
				return null;
			}
			$target_path = substr( $target_path, strlen( $base_path ) ) ?: '/';
		}
		if ( ! str_starts_with( $target_path, '/' ) ) {
			$target_path = '/' . $target_path;
		}
		$query    = isset( $target['query'] ) && '' !== $target['query'] ? '?' . $target['query'] : '';
		$fragment = isset( $target['fragment'] ) && '' !== $target['fragment'] ? '#' . $target['fragment'] : '';

		return $target_path . $query . $fragment;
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
		if ( null === $url || ( str_starts_with( $base, 'https:' ) && 0 !== stripos( $url, 'https:' ) ) || ! self::is_public_host( $url ) ) {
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

	/**
	 * A dotted name, an IP address or localhost, unlike an intranet name.
	 */
	private static function is_public_host( string $url ): bool {
		$host = strtolower( (string) parse_url( $url, PHP_URL_HOST ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url

		return 'localhost' === $host
			|| false !== filter_var( trim( $host, '[]' ), FILTER_VALIDATE_IP )
			|| ( str_contains( $host, '.' ) && ! str_starts_with( $host, '.' ) && ! str_ends_with( $host, '.' ) );
	}
}
