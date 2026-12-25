<?php
/**
 * @package NowOpenSeo
 */

namespace NowOpenSeo\Integration\Import;

use NowOpenSeo\Domain\Import\FieldMap;
use NowOpenSeo\Domain\Redirect\RedirectRule;
use NowOpenSeo\Feature\Request;

defined( 'ABSPATH' ) || exit;

// Another plugin's stored data; table names come from $wpdb.
// phpcs:disable WordPress.DB.DirectDatabaseQuery

/**
 * SEOPress keeps global redirects in `seopress_404` posts and per-item
 * redirects in postmeta / termmeta.
 */
final class SeoPress implements Source {

	private const REDIRECT_META = array(
		'_seopress_redirections_value',
		'_seopress_redirections_type',
		'_seopress_redirections_enabled_regex',
		'_seopress_redirections_logged_status',
	);

	private const PRODUCT_KEYS = array(
		'sp_wc_barcode_type_field',
		'sp_wc_barcode_field',
		'seopress_global_ids',
		'seopress_barcode',
	);

	public function id(): string {
		return 'seopress';
	}

	public function label(): string {
		return 'SEOPress';
	}

	public function has_data(): bool {
		// Redirects are stored in postmeta / termmeta as well as options.
		return array() !== $this->options() || StoredMeta::has_meta( array_merge( FieldMap::keys( 'seopress' ), array( '_seopress_redirections_enabled' ) ) );
	}

	public function options(): array {
		return StoredMeta::options(
			array(
				'seopress_titles_option_name',
				'seopress_social_option_name',
				'seopress_advanced_option_name',
				'seopress_pro_option_name',
				'seopress_xml_sitemap_option_name',
				'seopress_toggle',
				'seopress_instant_indexing_option_name',
			)
		);
	}

	public function posts( int $after_id, int $limit ): array {
		return StoredMeta::post_meta( array_merge( FieldMap::keys( 'seopress' ), self::PRODUCT_KEYS ), $after_id, $limit );
	}

	public function terms(): array {
		return StoredMeta::term_meta( FieldMap::keys( 'seopress' ) );
	}

	/**
	 * Enabled redirects from `seopress_404` CPT, per-post meta and per-term meta.
	 */
	public function redirects(): array {
		global $wpdb;
		$rules = array();

		// 1. Global redirects stored as `seopress_404` posts.
		$rows  = $wpdb->get_results(
			"SELECT p.ID, p.post_title, m.meta_key, m.meta_value FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} e ON e.post_id = p.ID AND e.meta_key = '_seopress_redirections_enabled' AND e.meta_value = 'yes'
			LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key IN ( '_seopress_redirections_value', '_seopress_redirections_type', '_seopress_redirections_enabled_regex', '_seopress_redirections_logged_status' )
			WHERE p.post_type = 'seopress_404' AND p.post_status = 'publish'
			ORDER BY p.ID, m.meta_id"
		);
		$found = array();
		foreach ( $rows as $row ) {
			$found[ $row->ID ]['source'] = html_entity_decode( (string) $row->post_title, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
			if ( null !== $row->meta_key ) {
				$found[ $row->ID ][ $row->meta_key ] ??= $row->meta_value;
			}
		}
		foreach ( $found as $item ) {
			$rules[] = self::rule( $item );
		}

		// 2. Per-post redirects stored on regular published posts/pages/products.
		$post_rows  = $wpdb->get_results(
			"SELECT p.ID, m.meta_key, m.meta_value FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} e ON e.post_id = p.ID AND e.meta_key = '_seopress_redirections_enabled' AND e.meta_value = 'yes'
			LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key IN ( '_seopress_redirections_value', '_seopress_redirections_type', '_seopress_redirections_logged_status' )
			WHERE p.post_type <> 'seopress_404' AND p.post_type <> 'revision' AND p.post_status = 'publish'
			ORDER BY p.ID, m.meta_id"
		);
		$post_items = array();
		foreach ( $post_rows as $row ) {
			$post_items[ $row->ID ] ??= array();
			if ( null !== $row->meta_key ) {
				$post_items[ $row->ID ][ $row->meta_key ] ??= $row->meta_value;
			}
		}
		foreach ( $post_items as $post_id => $item ) {
			$link = get_permalink( (int) $post_id );
			if ( is_string( $link ) && '' !== $link ) {
				$item['source'] = Request::relative( $link );
				$rules[]        = self::rule( $item );
			}
		}

		// 3. Per-term redirects stored in termmeta.
		$term_rows  = $wpdb->get_results(
			"SELECT t.term_id, tt.taxonomy, m.meta_key, m.meta_value FROM {$wpdb->terms} t
			INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_id = t.term_id
			INNER JOIN {$wpdb->termmeta} e ON e.term_id = t.term_id AND e.meta_key = '_seopress_redirections_enabled' AND e.meta_value = 'yes'
			LEFT JOIN {$wpdb->termmeta} m ON m.term_id = t.term_id AND m.meta_key IN ( '_seopress_redirections_value', '_seopress_redirections_type', '_seopress_redirections_logged_status' )
			ORDER BY t.term_id, m.meta_id"
		);
		$term_items = array();
		foreach ( $term_rows as $row ) {
			$term_key                 = $row->term_id . ':' . $row->taxonomy;
			$term_items[ $term_key ] ??= array(
				'_term_id'  => (int) $row->term_id,
				'_taxonomy' => (string) $row->taxonomy,
			);
			if ( null !== $row->meta_key ) {
				$term_items[ $term_key ][ $row->meta_key ] ??= $row->meta_value;
			}
		}
		foreach ( $term_items as $item ) {
			$link = get_term_link( $item['_term_id'], $item['_taxonomy'] );
			if ( is_string( $link ) && '' !== $link ) {
				$item['source'] = Request::relative( $link );
				$rules[]        = self::rule( $item );
			}
		}

		return array_values( $rules );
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
		$is_regex = 'yes' === ( $item['_seopress_redirections_enabled_regex'] ?? '' );
		$source   = (string) ( $item['source'] ?? '' );
		if ( $is_regex ) {
			// SEOPress regexes match paths without the leading slash our engine passes.
			$source = (string) preg_replace( '#^\^(?!/)#', '^/', $source );
		}

		return new RedirectRule(
			$source,
			StoredMeta::target( html_entity_decode( $item['_seopress_redirections_value'] ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ),
			(int) ( $item['_seopress_redirections_type'] ?? 0 ),
			$is_regex ? 'regex' : 'exact'
		);
	}
}
