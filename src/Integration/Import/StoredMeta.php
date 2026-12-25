<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Integration\Import;

defined( 'ABSPATH' ) || exit;

// Other plugins' stored data: values are prepared, table names come from $wpdb.
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders

/**
 * The stored data reads and the redirect target rule that every source uses.
 */
final class StoredMeta {

	/**
	 * Is any of these keys stored for a post or a term?
	 *
	 * @param string[] $keys Meta keys.
	 */
	public static function has_meta( array $keys ): bool {
		global $wpdb;
		$in = self::placeholders( $keys, '%s' );

		return null !== $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key IN ( {$in} ) LIMIT 1", $keys ) )
			|| null !== $wpdb->get_var( $wpdb->prepare( "SELECT 1 FROM {$wpdb->termmeta} WHERE meta_key IN ( {$in} ) LIMIT 1", $keys ) );
	}

	/**
	 * @param string[] $keys Meta keys.
	 * @return array<int,array<string,mixed>> Keyed by post ID, ascending.
	 */
	public static function post_meta( array $keys, int $after_id, int $limit ): array {
		global $wpdb;
		$in  = self::placeholders( $keys, '%s' );
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT m.post_id FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id
				WHERE m.post_id > %d AND p.post_type <> 'revision' AND m.meta_key IN ( {$in} )
				ORDER BY m.post_id LIMIT %d",
				array_merge( array( $after_id ), $keys, array( $limit ) )
			)
		);
		if ( ! $ids ) {
			return array();
		}
		$id_in = self::placeholders( $ids, '%d' );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT post_id AS id, meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id IN ( {$id_in} ) AND meta_key IN ( {$in} ) ORDER BY meta_id", array_merge( $ids, $keys ) ) );

		return self::group( $rows, array_fill_keys( array_map( 'intval', $ids ), array() ) );
	}

	/**
	 * @param string[] $keys Meta keys.
	 * @return array<int,array<string,mixed>> Keyed by term ID.
	 */
	public static function term_meta( array $keys ): array {
		global $wpdb;
		$in = self::placeholders( $keys, '%s' );

		return self::group(
			$wpdb->get_results(
				$wpdb->prepare(
					"SELECT m.term_id AS id, m.meta_key, m.meta_value FROM {$wpdb->termmeta} m
					INNER JOIN {$wpdb->terms} t ON t.term_id = m.term_id
					WHERE m.meta_key IN ( {$in} ) ORDER BY m.meta_id",
					$keys
				)
			),
			array()
		);
	}

	/**
	 * Unserialize data from other plugins without instantiating arbitrary PHP classes.
	 */
	public static function safe_unserialize( mixed $value ): mixed {
		if ( ! is_string( $value ) || ! is_serialized( $value ) ) {
			return $value;
		}

		return @unserialize( trim( $value ), array( 'allowed_classes' => false ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize, WordPress.PHP.NoSilencedErrors.Discouraged
	}

	/**
	 * @param string[] $names Option names.
	 * @return array<string,mixed> The options that exist and are not empty, keyed by name.
	 */
	public static function options( array $names ): array {
		return array_filter( array_combine( $names, array_map( 'get_option', $names ) ) );
	}

	/**
	 * Redirect targets saved without a leading slash are paths below the home URL.
	 */
	public static function target( string $url ): string {
		$url = trim( $url );

		return '' === $url || preg_match( '#^([a-z][a-z0-9+.\-]*:|/|\$)#i', $url ) ? $url : '/' . $url;
	}

	/**
	 * @param object[]                       $rows  Meta rows with id, meta_key and meta_value.
	 * @param array<int,array<string,mixed>> $items Items to fill, fixing their order.
	 * @return array<int,array<string,mixed>>
	 */
	private static function group( array $rows, array $items ): array {
		foreach ( $rows as $row ) {
			// The first row wins, as it does for get_post_meta().
			$items[ (int) $row->id ][ $row->meta_key ] ??= self::safe_unserialize( $row->meta_value );
		}

		return $items;
	}

	/**
	 * @param array<int,mixed> $values Values to be prepared.
	 */
	private static function placeholders( array $values, string $type ): string {
		return implode( ',', array_fill( 0, count( $values ), $type ) );
	}
}
