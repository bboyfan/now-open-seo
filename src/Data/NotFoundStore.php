<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Data;

use NowOpenSeo\Domain\Redirect\RedirectRule;
use NowOpenSeo\Domain\Text;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * Missing URLs, one row per path. No visitor data is stored.
 */
final class NotFoundStore {

	private const MAX_ROWS = 2000;

	public static function record( string $path, string $referrer ): void {
		global $wpdb;
		$table = Database::not_found();
		$path  = self::cut( RedirectRule::normalize_path( $path ), 2000 );
		// Strip query string from referrer so tokens or PII are never stored.
		$referrer = self::cut( explode( '?', Text::utf8( $referrer ), 2 )[0], 2000 );
		$now      = current_time( 'mysql', true );
		$wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$table} ( path, path_hash, referrer, hits, first_seen, last_seen ) VALUES ( %s, %s, %s, 1, %s, %s )
				ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = VALUES( last_seen ), referrer = IF( VALUES( referrer ) = '', referrer, VALUES( referrer ) )",
				$path,
				md5( $path ),
				$referrer,
				$now,
				$now
			)
		);
	}

	/**
	 * @return array{rows:object[],total:int}
	 */
	public static function page( string $search, int $limit, int $offset ): array {
		global $wpdb;
		$table = Database::not_found();
		if ( '' === trim( $search ) ) {
			return array(
				'rows'  => $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} ORDER BY hits DESC, last_seen DESC LIMIT %d OFFSET %d", $limit, $offset ) ),
				'total' => (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ),
			);
		}
		$like = '%' . $wpdb->esc_like( $search ) . '%';

		return array(
			'rows'  => $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$table} WHERE path LIKE %s ORDER BY hits DESC, last_seen DESC LIMIT %d OFFSET %d", $like, $limit, $offset ) ),
			'total' => (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$table} WHERE path LIKE %s", $like ) ),
		);
	}

	public static function forget( string $path ): void {
		global $wpdb;
		$normalized = self::cut( RedirectRule::normalize_path( $path ), 2000 );
		$wpdb->delete( Database::not_found(), array( 'path_hash' => md5( $normalized ) ) );
	}

	public static function clear(): void {
		global $wpdb;
		$wpdb->query( 'DELETE FROM ' . Database::not_found() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	/**
	 * Drop old entries and keep the table bounded when bots probe random URLs.
	 */
	public static function prune( int $days ): void {
		global $wpdb;
		$table = Database::not_found();
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE last_seen < %s", gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ) ) );
		$excess = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$table}" ) - self::MAX_ROWS;
		if ( $excess > 0 ) {
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} ORDER BY hits, last_seen LIMIT %d", $excess ) );
		}
	}

	private static function cut( string $value, int $bytes ): string {
		$value = Text::utf8( $value );

		return function_exists( 'mb_strcut' ) ? mb_strcut( $value, 0, $bytes, 'UTF-8' ) : substr( $value, 0, $bytes );
	}
}
