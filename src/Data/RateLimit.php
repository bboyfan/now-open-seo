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
		$key  = 'now_open_seo_rate_' . $bucket . '_' . get_current_user_id() . '_' . intdiv( time(), $seconds );
		$hits = (int) get_transient( $key );
		if ( $hits >= $limit ) {
			return false;
		}
		set_transient( $key, $hits + 1, $seconds );

		return true;
	}
}
