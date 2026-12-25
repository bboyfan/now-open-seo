<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Integration\Import;

use NowOpenSeo\Domain\Import\FieldMap;
use NowOpenSeo\Domain\Redirect\RedirectRule;

defined( 'ABSPATH' ) || exit;

// Another plugin's table: its name comes from $wpdb and a constant suffix.
// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

/**
 * Rank Math keeps redirects in its own table.
 */
final class RankMath implements Source {

	public function id(): string {
		return 'rankmath';
	}

	public function label(): string {
		return 'Rank Math';
	}

	public function has_data(): bool {
		return array() !== $this->options() || StoredMeta::has_meta( FieldMap::keys( 'rankmath' ) ) || $this->has_redirects();
	}

	private function has_redirects(): bool {
		global $wpdb;
		$table = $wpdb->prefix . 'rank_math_redirections';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
			return false;
		}

		return null !== $wpdb->get_var( "SELECT 1 FROM {$table} WHERE status = 'active' LIMIT 1" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
	}

	public function options(): array {
		return StoredMeta::options( array( 'rank-math-options-titles', 'rank-math-options-general' ) );
	}

	public function posts( int $after_id, int $limit ): array {
		return StoredMeta::post_meta( FieldMap::keys( 'rankmath' ), $after_id, $limit );
	}

	public function terms(): array {
		return StoredMeta::term_meta( FieldMap::keys( 'rankmath' ) );
	}

	/**
	 * One rule per source; a Rank Math redirection may list several.
	 */
	public function redirects(): array {
		global $wpdb;
		$table = $wpdb->prefix . 'rank_math_redirections';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
			return array();
		}
		$rules = array();
		foreach ( $wpdb->get_results( "SELECT sources, url_to, header_code FROM {$table} WHERE status = 'active' ORDER BY id" ) as $row ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			foreach ( (array) StoredMeta::safe_unserialize( (string) $row->sources ) as $source ) {
				if ( ! is_array( $source ) ) {
					continue;
				}
				list( $path, $match ) = self::source( (string) ( $source['pattern'] ?? '' ), (string) ( $source['comparison'] ?? 'exact' ) );
				$rules[]              = new RedirectRule( $path, StoredMeta::target( (string) $row->url_to ), (int) $row->header_code, $match );
			}
		}

		return $rules;
	}

	/**
	 * Rank Math compares against a path without the leading slash that our
	 * regular expressions see. An empty source stays empty and is rejected.
	 *
	 * @return array{string,string} Source and match type.
	 */
	private static function source( string $pattern, string $comparison ): array {
		return match ( $comparison ) {
			'start'    => array( '' === ltrim( $pattern, '/' ) ? '' : '^/' . preg_quote( rawurldecode( ltrim( $pattern, '/' ) ) ), 'regex' ),
			'contains' => array( preg_quote( rawurldecode( $pattern ) ), 'regex' ),
			'end'      => array( '' === rtrim( $pattern, '/' ) ? '' : preg_quote( rawurldecode( rtrim( $pattern, '/' ) ) ) . '/?$', 'regex' ),
			'regex'    => array( (string) preg_replace( '#^\^(?!/)#', '^/', $pattern ), 'regex' ),
			default    => array( $pattern, 'exact' ),
		};
	}
}
