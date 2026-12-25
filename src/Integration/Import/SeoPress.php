<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Integration\Import;

use NowOpenSeo\Domain\Import\FieldMap;
use NowOpenSeo\Domain\Redirect\RedirectRule;

defined( 'ABSPATH' ) || exit;

// Another plugin's stored data; table names come from $wpdb.
// phpcs:disable WordPress.DB.DirectDatabaseQuery

/**
 * SEOPress keeps redirects as posts.
 */
final class SeoPress implements Source {

	public function id(): string {
		return 'seopress';
	}

	public function label(): string {
		return 'SEOPress';
	}

	public function has_data(): bool {
		// Redirects are posts, so their meta key stands for them.
		return array() !== $this->options() || StoredMeta::has_meta( array_merge( FieldMap::keys( 'seopress' ), array( '_seopress_redirections_enabled' ) ) );
	}

	public function options(): array {
		return StoredMeta::options( array( 'seopress_titles_option_name', 'seopress_social_option_name', 'seopress_advanced_option_name' ) );
	}

	public function posts( int $after_id, int $limit ): array {
		return StoredMeta::post_meta( FieldMap::keys( 'seopress' ), $after_id, $limit );
	}

	public function terms(): array {
		return StoredMeta::term_meta( FieldMap::keys( 'seopress' ) );
	}

	/**
	 * Enabled redirects only. The same post type also logs 404 errors.
	 */
	public function redirects(): array {
		global $wpdb;
		$rows  = $wpdb->get_results(
			"SELECT p.ID, p.post_title, m.meta_key, m.meta_value FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} e ON e.post_id = p.ID AND e.meta_key = '_seopress_redirections_enabled' AND e.meta_value = 'yes'
			LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key IN ( '_seopress_redirections_value', '_seopress_redirections_type', '_seopress_redirections_enabled_regex', '_seopress_redirections_logged_status' )
			WHERE p.post_type = 'seopress_404' AND p.post_status = 'publish'
			ORDER BY p.ID, m.meta_id"
		);
		$found = array();
		foreach ( $rows as $row ) {
			$found[ $row->ID ]['source'] = $row->post_title;
			if ( null !== $row->meta_key ) {
				$found[ $row->ID ][ $row->meta_key ] ??= $row->meta_value;
			}
		}

		return array_values( array_map( self::rule( ... ), $found ) );
	}

	/**
	 * Null for a rule limited to logged-in or logged-out visitors: applying it
	 * to everyone would change who gets redirected.
	 *
	 * @param array<string,string> $item Source path and redirect meta.
	 */
	private static function rule( array $item ): ?RedirectRule {
		if ( ! in_array( $item['_seopress_redirections_logged_status'] ?? '', array( '', 'both' ), true ) ) {
			return null;
		}

		return new RedirectRule(
			$item['source'],
			StoredMeta::target( html_entity_decode( $item['_seopress_redirections_value'] ?? '' ) ),
			(int) ( $item['_seopress_redirections_type'] ?? 0 ),
			'yes' === ( $item['_seopress_redirections_enabled_regex'] ?? '' ) ? 'regex' : 'exact'
		);
	}
}
