<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Data;

defined( 'ABSPATH' ) || exit;

/**
 * Counts calls of the current user in fixed time windows.
 */
final class RateLimit {

	/**
	 * @return bool Whether this call is still within the limit.
	 */
	public static function allow( string $bucket, int $limit, int $seconds ): bool {
		$window = intdiv( time(), $seconds );
		$uid    = get_current_user_id();
		if ( wp_using_ext_object_cache() ) {
			$cache_key = "now_open_seo_rate_{$bucket}_{$uid}_{$window}";
			wp_cache_add( $cache_key, 0, 'now_open_seo', $seconds );
			$hits = wp_cache_incr( $cache_key, 1, 'now_open_seo' );

			return false === $hits ? true : (int) $hits <= $limit;
		}

		// Keep one transient per user and bucket so expired windows do not pile up in wp_options.
		$key   = "now_open_seo_rate_{$bucket}_{$uid}";
		$state = get_transient( $key );
		$hits  = is_array( $state ) && (int) ( $state['window'] ?? -1 ) === $window ? (int) ( $state['hits'] ?? 0 ) : 0;
		if ( $hits >= $limit ) {
			return false;
		}
		set_transient(
			$key,
			array(
				'window' => $window,
				'hits'   => $hits + 1,
			),
			$seconds
		);

		return true;
	}
}
