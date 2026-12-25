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
	 * one leading slash, no trailing slash. A query string is kept; fragments are dropped.
	 */
	public static function normalize_path( string $path ): string {
		$path                 = explode( '#', trim( $path ), 2 )[0];
		list( $path, $query ) = array_pad( explode( '?', $path, 2 ), 2, '' );
		$path                 = '/' . trim( Text::lower( Text::utf8( rawurldecode( $path ) ) ), '/' );

		return '' === $query ? $path : $path . '?' . $query;
	}

	/**
	 * Is this rule usable? Returns an error code or null.
	 */
	public function error(): ?string {
		if ( ! in_array( $this->match, self::MATCHES, true ) || ! in_array( $this->status, self::STATUSES, true ) ) {
			return 'invalid';
		}
		$raw_source = trim( $this->source );
		if ( '' === $raw_source || preg_match( '/[\x00-\x1f\x7f]/', $raw_source ) ) {
			return 'source_invalid';
		}
		if ( 'exact' !== $this->match && in_array( $raw_source, array( '/', '.*', '^', '^/', '^.*', '.+', '^.+', '.*$', '^/.*' ), true ) ) {
			return 'source_invalid';
		}
		if ( 'prefix' === $this->match && str_contains( $raw_source, '?' ) ) {
			return 'source_invalid';
		}
		if ( 'regex' === $this->match && false === @preg_match( self::pattern( $raw_source ), '' ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Validates a pattern typed by the administrator.
			return 'regex_invalid';
		}
		if ( $this->status < 400 ) {
			$raw_target = trim( $this->target );
			if ( '' === $raw_target ) {
				return 'target_missing';
			}
			// A regular expression may take the start of the target from a captured group.
			$starts = 'regex' === $this->match ? '#^(?:/|\$|https?://)#i' : '#^(?:/|https?://)#i';
			if ( preg_match( '/[\x00-\x20\x7f]/', $raw_target ) || str_starts_with( $raw_target, '//' ) || ! preg_match( $starts, $raw_target ) ) {
				return 'invalid';
			}
			$source = self::normalize_path( $raw_source );
			$target = self::normalize_path( $raw_target );
			// A prefix rule would also catch its own target below the source.
			if ( ( 'regex' !== $this->match && $source === $target ) || ( 'prefix' === $this->match && str_starts_with( $target, $source . '/' ) ) ) {
				return 'loop';
			}
		}

		return null;
	}

	/**
	 * Separate the parameters that take part in matching from the ignored ones.
	 * Both keep the original order and encoding.
	 *
	 * @param string   $query   Request query string.
	 * @param string[] $ignored Parameter names; a trailing `*` matches any ending.
	 * @return array{0:string,1:string} Query that matters, ignored query.
	 */
	public static function split_query( string $query, array $ignored ): array {
		$parts = array( array(), array() );
		foreach ( explode( '&', $query ) as $pair ) {
			if ( '' === $pair ) {
				continue;
			}
			$name = Text::lower( urldecode( explode( '=', $pair, 2 )[0] ) );
			$skip = 0;
			foreach ( $ignored as $pattern ) {
				$pattern = Text::lower( $pattern );
				if ( str_ends_with( $pattern, '*' ) ? str_starts_with( $name, substr( $pattern, 0, -1 ) ) : $name === $pattern ) {
					$skip = 1;
					break;
				}
			}
			$parts[ $skip ][] = $pair;
		}

		return array( implode( '&', $parts[0] ), implode( '&', $parts[1] ) );
	}

	/**
	 * Target for a request, or null when the rule does not apply.
	 *
	 * @param string $path    Request path, starting with a slash.
	 * @param string $query   Request query string that takes part in matching.
	 * @param string $ignored Request parameters that never affect matching.
	 */
	public function resolve( string $path, string $query = '', string $ignored = '' ): ?string {
		$request    = self::normalize_path( $path );
		$source     = self::normalize_path( $this->source );
		// In a regular expression `?` is a quantifier, and it never sees the query.
		$with_query = 'regex' !== $this->match && str_contains( $this->source, '?' );
		$target     = $this->target;

		if ( 'regex' === $this->match ) {
			$decoded = Text::utf8( rawurldecode( $path ) );
			if ( 1 !== @preg_match( self::pattern( $this->source ), $decoded, $groups, PREG_UNMATCHED_AS_NULL ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
				return null;
			}
			$target = preg_replace_callback(
				'/\$(\d+)/',
				static function ( array $part ) use ( $groups ): string {
					$index = (int) $part[1];
					if ( ! array_key_exists( $index, $groups ) ) {
						return $part[0];
					}

					return str_replace( '%2F', '/', rawurlencode( (string) $groups[ $index ] ) );
				},
				$target
			) ?? $target;
		} elseif ( 'prefix' === $this->match ) {
			if ( $request !== $source && ! str_starts_with( $request, $source . '/' ) ) {
				return null;
			}
			$decoded_path = '/' . trim( Text::utf8( rawurldecode( $path ) ), '/' );
			$segments     = '' === trim( $decoded_path, '/' ) ? array() : explode( '/', trim( $decoded_path, '/' ) );
			$prefix_count = '' === trim( $source, '/' ) ? 0 : count( explode( '/', trim( $source, '/' ) ) );
			$rest         = array_slice( $segments, $prefix_count );
			if ( array() !== $rest ) {
				$suffix                  = '/' . implode( '/', array_map( 'rawurlencode', $rest ) ) . ( str_ends_with( $path, '/' ) ? '/' : '' );
				list( $before, $frag )   = array_pad( explode( '#', $target, 2 ), 2, null );
				list( $base, $t_query )  = array_pad( explode( '?', $before, 2 ), 2, null );
				$target                  = rtrim( $base, '/' ) . $suffix . ( null === $t_query ? '' : '?' . $t_query ) . ( null === $frag ? '' : '#' . $frag );
			}
		} elseif ( $with_query ? self::normalize_path( $path . '?' . $query ) !== $source : $request !== $source ) {
			return null;
		}

		// Parameters survive the redirect unless the rule already used them.
		$passed = $with_query ? $ignored : trim( $query . '&' . $ignored, '&' );
		if ( '' !== $passed && ! str_contains( $target, '?' ) ) {
			list( $base, $fragment ) = array_pad( explode( '#', $target, 2 ), 2, null );
			$target                  = $base . '?' . $passed . ( null === $fragment ? '' : '#' . $fragment );
		}

		return $target;
	}

	private static function pattern( string $source ): string {
		$escaped = preg_replace( '/(?<!\\\\)((?:\\\\\\\\)*)~/', '$1\\~', $source ) ?? $source;
		// A trailing odd backslash would escape the closing delimiter.
		if ( preg_match( '/(\\\\+)$/', $escaped, $tail ) && 1 === strlen( $tail[1] ) % 2 ) {
			$escaped .= '\\';
		}

		return '~' . $escaped . '~iu';
	}
}
