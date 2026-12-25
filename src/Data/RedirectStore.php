<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Data;

use NowOpenSeo\Domain\Redirect\RedirectRule;
use NowOpenSeo\Domain\Url;

defined( 'ABSPATH' ) || exit;

// Custom tables, read on each request they guard.
// phpcs:disable WordPress.DB.DirectDatabaseQuery

final class RedirectStore {

	/**
	 * Enabled rules that may match a request, exact rules first. Exact rules
	 * use the index; prefix and regex rules are few and always returned.
	 *
	 * @return RedirectRule[]
	 */
	public static function candidates( string $path, string $query, string $matched ): array {
		global $wpdb;
		$table = Database::redirects();
		$rows  = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE enabled = 1 AND ( ( match_type = 'exact' AND source_hash IN ( %s, %s, %s ) ) OR match_type <> 'exact' )
				ORDER BY FIELD( match_type, 'exact', 'prefix', 'regex' ), CHAR_LENGTH( source ) DESC, id",
				$table,
				self::hash( $path . '?' . $query ),
				self::hash( $path . '?' . $matched ),
				self::hash( $path )
			)
		);

		return array_map( self::rule( ... ), $rows );
	}

	/**
	 * Create a rule, replace the one with the same source and match type, or
	 * change the one whose ID the rule carries.
	 * Full addresses of this site are accepted and stored as paths.
	 *
	 * @return ?string Error code, or null when saved.
	 */
	public static function save( RedirectRule $rule ): ?string {
		global $wpdb;
		$is_regex = 'regex' === $rule->match;
		$source   = $is_regex ? trim( $rule->source ) : self::site_path( $rule->source );
		$target   = self::site_path( $rule->target );
		if ( '' !== $target && ! str_starts_with( $target, '/' ) && ! preg_match( '#^https?://#i', $target ) ) {
			$target = '/' . $target;
		}
		$error = ( new RedirectRule( $source, $target, $rule->status, $rule->match ) )->error();
		if ( null !== $error ) {
			return $error;
		}
		$source = $is_regex ? $source : RedirectRule::normalize_path( $source );
		$hash   = $is_regex ? md5( $source ) : self::hash( $source );
		$table  = Database::redirects();

		if ( $rule->id > 0 && self::find( $rule->id ) ) {
			// The edited rule replaces another one with the same source and keeps its own count.
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id <> %d AND source_hash = %s AND match_type = %s', $table, $rule->id, $hash, $rule->match ) );
			$saved = $wpdb->update(
				$table,
				array(
					'source'      => $source,
					'source_hash' => $hash,
					'match_type'  => $rule->match,
					'target'      => $target,
					'status'      => $rule->status,
					'enabled'     => (int) $rule->enabled,
				),
				array( 'id' => $rule->id )
			);

			if ( false === $saved ) {
				return 'database';
			}
			if ( ! $is_regex ) {
				NotFoundStore::forget( $source );
			}

			return null;
		}

		$saved = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO %i ( source, source_hash, match_type, target, status, enabled, created_at ) VALUES ( %s, %s, %s, %s, %d, %d, %s )
				ON DUPLICATE KEY UPDATE target = VALUES( target ), status = VALUES( status ), enabled = VALUES( enabled )",
				$table,
				$source,
				$hash,
				$rule->match,
				$target,
				$rule->status,
				(int) $rule->enabled,
				current_time( 'mysql', true )
			)
		);
		if ( false === $saved ) {
			return 'database';
		}
		if ( ! $is_regex ) {
			NotFoundStore::forget( $source );
		}

		return null;
	}

	public static function record_hit( int $id ): void {
		global $wpdb;
		$table = Database::redirects();
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET hits = hits + 1, last_hit = %s WHERE id = %d', $table, current_time( 'mysql', true ), $id ) );
	}

	/**
	 * Public content now lives at this path, so no rule may hide it.
	 */
	public static function release( string $path ): void {
		global $wpdb;
		$table = Database::redirects();
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE source_hash = %s AND match_type <> 'regex'", $table, self::hash( $path ) ) );
	}

	/**
	 * Point rules that led to a moved page straight at its new address, skipping
	 * any rule that would loop onto itself.
	 */
	public static function retarget( string $old, string $new ): void {
		global $wpdb;
		$table      = Database::redirects();
		$variants   = array_values( array_unique( array( $old, rtrim( $old, '/' ) ?: '/', rtrim( $old, '/' ) . '/' ) ) );
		$placeholders = implode( ',', array_fill( 0, count( $variants ), '%s' ) );
		$rows         = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE target IN ( {$placeholders} )", array_merge( array( $table ), $variants ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Only placeholders are interpolated.
		foreach ( $rows as $row ) {
			$updated = new RedirectRule( $row->source, $new, (int) $row->status, $row->match_type );
			if ( null !== $updated->error() ) {
				continue;
			}
			if ( 'regex' === $row->match_type && null !== $updated->resolve( $new ) ) {
				continue;
			}
			$wpdb->update( $table, array( 'target' => $new ), array( 'id' => (int) $row->id ) );
		}
	}

	/**
	 * @param int[] $ids Rule IDs.
	 */
	public static function delete( array $ids ): void {
		global $wpdb;
		$ids = array_filter( array_map( 'absint', $ids ) );
		if ( ! $ids ) {
			return;
		}
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$wpdb->query( $wpdb->prepare( "DELETE FROM %i WHERE id IN ( {$placeholders} )", array_merge( array( Database::redirects() ), $ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Only placeholders are interpolated.
	}

	/**
	 * @param int[] $ids Rule IDs.
	 */
	public static function set_enabled( array $ids, bool $enabled ): void {
		global $wpdb;
		$ids = array_filter( array_map( 'absint', $ids ) );
		if ( ! $ids ) {
			return;
		}
		$placeholders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$wpdb->query( $wpdb->prepare( "UPDATE %i SET enabled = %d WHERE id IN ( {$placeholders} )", array_merge( array( Database::redirects(), (int) $enabled ), $ids ) ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Only placeholders are interpolated.
	}

	/**
	 * @return array{rows:object[],total:int}
	 */
	public static function page( string $search, int $limit, int $offset ): array {
		global $wpdb;
		$table = Database::redirects();
		if ( '' === trim( $search ) ) {
			return array(
				'rows'  => $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d OFFSET %d', $table, $limit, $offset ) ),
				'total' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $table ) ),
			);
		}
		$like = '%' . $wpdb->esc_like( $search ) . '%';

		return array(
			'rows'  => $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE source LIKE %s OR target LIKE %s ORDER BY id DESC LIMIT %d OFFSET %d', $table, $like, $like, $limit, $offset ) ),
			'total' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE source LIKE %s OR target LIKE %s', $table, $like, $like ) ),
		);
	}

	public static function find( int $id ): ?RedirectRule {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', Database::redirects(), $id ) );

		return $row ? self::rule( $row ) : null;
	}

	/**
	 * Every rule, for export.
	 *
	 * @return RedirectRule[]
	 */
	public static function all(): array {
		global $wpdb;

		return array_map( self::rule( ... ), $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id', Database::redirects() ) ) );
	}

	private static function rule( object $row ): RedirectRule {
		return new RedirectRule( $row->source, $row->target, (int) $row->status, $row->match_type, (int) $row->id, (bool) $row->enabled );
	}

	/**
	 * Path of an address on this site; other values are returned trimmed.
	 */
	private static function site_path( string $address ): string {
		$address = trim( $address );

		return Url::relative( $address, home_url( '/' ) ) ?? $address;
	}

	private static function hash( string $path ): string {
		return md5( RedirectRule::normalize_path( $path ) );
	}
}
