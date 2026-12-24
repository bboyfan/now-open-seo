<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Domain\Redirect;

use NowOpenSeo\Domain\Text;

defined( 'ABSPATH' ) || exit;

/**
 * One redirect. Sources are site paths; targets are site paths or absolute URLs.
 */
final class RedirectRule {

	public const MATCHES  = array( 'exact', 'prefix', 'regex' );
	public const STATUSES = array( 301, 302, 307, 308, 410, 451 );

	public function __construct(
		public readonly string $source,
		public readonly string $target,
		public readonly int $status = 301,
		public readonly string $match = 'exact',
		public readonly int $id = 0,
		public readonly bool $enabled = true,
	) {}

	/**
	 * Canonical form of a path for storage and comparison: decoded, lower case,
	 * one leading slash, no trailing slash. A query string is kept.
	 */
	public static function normalize_path( string $path ): string {
		list( $path, $query ) = array_pad( explode( '?', trim( $path ), 2 ), 2, '' );
		$path                 = '/' . trim( Text::lower( rawurldecode( $path ) ), '/' );

		return '' === $query ? $path : $path . '?' . $query;
	}

	/**
	 * Is this rule usable? Returns an error code or null.
	 */
	public function error(): ?string {
		if ( ! in_array( $this->match, self::MATCHES, true ) || ! in_array( $this->status, self::STATUSES, true ) ) {
			return 'invalid';
		}
		if ( '' === trim( $this->source ) || ( 'exact' !== $this->match && in_array( trim( $this->source ), array( '/', '.*', '^' ), true ) ) ) {
			return 'source_invalid';
		}
		if ( 'regex' === $this->match && false === @preg_match( self::pattern( $this->source ), '' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Validates a pattern typed by the administrator.
			return 'regex_invalid';
		}
		if ( $this->status < 400 ) {
			if ( '' === trim( $this->target ) ) {
				return 'target_missing';
			}
			$source = self::normalize_path( $this->source );
			$target = self::normalize_path( $this->target );
			// A prefix rule would also catch its own target below the source.
			if ( ( 'regex' !== $this->match && $source === $target ) || ( 'prefix' === $this->match && str_starts_with( $target, $source . '/' ) ) ) {
				return 'loop';
			}
		}

		return null;
	}

	/**
	 * Target for a request, or null when the rule does not apply.
	 *
	 * @param string $path  Request path, starting with a slash.
	 * @param string $query Request query string.
	 */
	public function resolve( string $path, string $query = '' ): ?string {
		$request    = self::normalize_path( $path );
		$source     = self::normalize_path( $this->source );
		$with_query = str_contains( $this->source, '?' );
		$target     = $this->target;

		if ( 'regex' === $this->match ) {
			$decoded = rawurldecode( $path );
			if ( 1 !== @preg_match( self::pattern( $this->source ), $decoded, $groups ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				return null;
			}
			$target = preg_replace_callback( '/\$(\d)/', static fn( array $part ): string => str_replace( '%2F', '/', rawurlencode( $groups[ (int) $part[1] ] ?? '' ) ), $target ) ?? $target;
		} elseif ( 'prefix' === $this->match ) {
			if ( $request !== $source && ! str_starts_with( $request, $source . '/' ) ) {
				return null;
			}
			$segments = explode( '/', trim( $path, '/' ) );
			$rest     = array_slice( $segments, count( explode( '/', trim( $source, '/' ) ) ) );
			if ( array() !== $rest ) {
				$target = rtrim( $target, '/' ) . '/' . implode( '/', $rest ) . ( str_ends_with( $path, '/' ) ? '/' : '' );
			}
		} elseif ( $with_query ? self::normalize_path( $path . '?' . $query ) !== $source : $request !== $source ) {
			return null;
		}

		// Campaign parameters survive the redirect unless the rule already used the query.
		if ( '' !== $query && ! $with_query && ! str_contains( $target, '?' ) ) {
			list( $base, $fragment ) = array_pad( explode( '#', $target, 2 ), 2, null );
			$target                  = $base . '?' . $query . ( null === $fragment ? '' : '#' . $fragment );
		}

		return $target;
	}

	private static function pattern( string $source ): string {
		return '~' . str_replace( '~', '\~', $source ) . '~iu';
	}
}
